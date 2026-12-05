<?php

declare(strict_types=1);

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

/*
 * AC Fase 2: jurnal tidak seimbang ditolak; jurnal di periode tertutup ditolak; jurnal posted tidak bisa diedit.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
    $this->journals = app(JournalService::class);
});

function closePeriodOf(string $date): void
{
    Period::query()
        ->where('starts_on', '<=', $date)
        ->where('ends_on', '>=', $date)
        ->update(['status' => PeriodStatus::Closed->value]);
}

describe('jurnal tidak seimbang', function () {
    it('ditolak saat posting', function () {
        $this->postJournal('2026-12-05', [
            ['1-1101', '1000000', '0'],
            ['3-1000', '0', '900000'],
        ]);
    })->throws(AccountingException::class, 'Jurnal tidak seimbang: total debit Rp 1.000.000,00, total kredit Rp 900.000,00.');

    it('boleh disimpan sebagai draft tetapi tidak bisa diposting', function () {
        $draft = $this->journals->createDraft($this->journalEntry('2026-12-05', [
            ['1-1101', '1000000', '0'],
            ['3-1000', '0', '900000'],
        ]));

        expect($draft->status)->toBe(JournalStatus::Draft)
            ->and($draft->number)->toBeNull();

        expect(fn () => $this->journals->post($draft))->toThrow(AccountingException::class);
        expect($draft->fresh()->status)->toBe(JournalStatus::Draft);
    });

    it('menolak jurnal satu baris', function () {
        $this->postJournal('2026-12-05', [['1-1101', '1000', '0']]);
    })->throws(AccountingException::class, 'Jurnal minimal memiliki 2 baris.');

    it('menolak baris yang mengisi debit dan kredit sekaligus', function () {
        $this->postJournal('2026-12-05', [
            ['1-1101', '1000', '1000'],
            ['3-1000', '0', '0'],
        ]);
    })->throws(AccountingException::class, 'Baris 1: isi debit atau kredit saja');

    it('menghitung tanpa float sehingga selisih satu sen tetap terdeteksi', function () {
        $this->postJournal('2026-12-05', [
            ['1-1101', '0.10', '0'],
            ['1-1102', '0.20', '0'],
            ['3-1000', '0', '0.31'],
        ]);
    })->throws(AccountingException::class, 'tidak seimbang');
});

describe('akun pada jurnal', function () {
    it('menolak akun header', function () {
        $this->postJournal('2026-12-05', [
            ['1-1100', '1000', '0'],
            ['3-1000', '0', '1000'],
        ]);
    })->throws(AccountingException::class, 'adalah akun header');

    it('menolak akun nonaktif', function () {
        Account::query()->where('code', '6-9000')->update(['is_active' => false]);

        $this->postJournal('2026-12-05', [
            ['6-9000', '1000', '0'],
            ['1-1101', '0', '1000'],
        ]);
    })->throws(AccountingException::class, 'sudah nonaktif');

    it('menolak akun Laba Tahun Berjalan di jurnal manual', function () {
        $this->postJournal('2026-12-05', [
            ['3-4000', '1000', '0'],
            ['1-1101', '0', '1000'],
        ]);
    })->throws(AccountingException::class, 'dihitung otomatis');

    it('menolak akun milik perusahaan lain', function () {
        $other = $this->createCompany();
        $foreignAccountId = Account::withoutCompanyScope()->where('company_id', $other->id)->where('code', '1-1101')->value('id');
        $this->inCompany($this->company);

        $entry = $this->journalEntry('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);
        $lines = $entry->lines;
        $lines[0] = new JournalLineData($foreignAccountId, $lines[0]->debit, $lines[0]->credit);

        $this->journals->record(new JournalEntry($entry->date, $entry->branchId, 'Uji', JournalOrigin::Manual, $lines));
    })->throws(AccountingException::class, 'Baris 1: akun tidak ditemukan.');
});

describe('periode', function () {
    it('menolak posting di periode tertutup', function () {
        closePeriodOf('2026-11-10');

        $this->postJournal('2026-11-10', [
            ['1-1101', '1000', '0'],
            ['3-1000', '0', '1000'],
        ]);
    })->throws(AccountingException::class, 'Periode November 2026 sudah ditutup.');

    it('menolak posting di tanggal yang belum punya periode', function () {
        $this->postJournal('2027-01-02', [
            ['1-1101', '1000', '0'],
            ['3-1000', '0', '1000'],
        ]);
    })->throws(AccountingException::class, 'Belum ada periode akuntansi untuk tanggal 02/01/2027.');

    it('tetap mengizinkan posting di periode lain yang masih terbuka', function () {
        closePeriodOf('2026-11-10');

        $journal = $this->postJournal('2026-12-01', [
            ['1-1101', '1000', '0'],
            ['3-1000', '0', '1000'],
        ]);

        expect($journal->status)->toBe(JournalStatus::Posted)
            ->and($journal->period->starts_on->toDateString())->toBe('2026-12-01');
    });

    it('menolak void jurnal yang periodenya sudah ditutup', function () {
        $journal = $this->postJournal('2026-11-10', [
            ['1-1101', '1000', '0'],
            ['3-1000', '0', '1000'],
        ]);
        closePeriodOf('2026-11-10');

        $this->journals->reverse($journal, 'Salah input');
    })->throws(AccountingException::class, 'sudah ditutup');
});

describe('jurnal posted', function () {
    beforeEach(function () {
        $this->posted = $this->postJournal('2026-12-05', [
            ['1-1101', '1000000', '0'],
            ['3-1000', '0', '1000000'],
        ]);
    });

    it('mendapat nomor, periode, dan waktu posting', function () {
        expect($this->posted->status)->toBe(JournalStatus::Posted)
            ->and($this->posted->number)->toBe('JV/PST/2026/12/00001')
            ->and($this->posted->period_id)->not->toBeNull()
            ->and($this->posted->posted_at)->not->toBeNull()
            ->and($this->posted->total_amount->toDecimalString())->toBe('1000000.00');
    });

    it('tidak bisa diubah lewat service', function () {
        $this->journals->updateDraft($this->posted, $this->journalEntry('2026-12-06', [
            ['1-1101', '5', '0'],
            ['3-1000', '0', '5'],
        ]));
    })->throws(AccountingException::class, 'sudah diposting dan tidak bisa diubah');

    it('tidak bisa diposting ulang', function () {
        $this->journals->post($this->posted);
    })->throws(AccountingException::class, 'sudah diposting');

    it('tidak bisa dihapus lewat service', function () {
        $this->journals->deleteDraft($this->posted);
    })->throws(AccountingException::class, 'sudah diposting');

    it('tidak bisa diubah langsung lewat model (dicegah trigger database)', function () {
        $this->posted->forceFill(['description' => 'Diubah diam-diam'])->save();
    })->throws(QueryException::class, 'tidak boleh diubah');

    it('tidak bisa dihapus langsung lewat model', function () {
        $this->posted->delete();
    })->throws(QueryException::class, 'tidak boleh dihapus');

    it('barisnya tidak bisa diubah langsung', function () {
        $this->posted->lines()->first()->update(['debit' => '1']);
    })->throws(QueryException::class, 'tidak boleh diubah');

    it('tidak bisa ditambah baris baru', function () {
        $this->posted->lines()->create([
            'account_id' => $this->accountId('1-1102'),
            'branch_id' => $this->posted->branch_id,
            'date' => $this->posted->date,
            'line_no' => 3,
            'debit' => '1',
            'credit' => '0',
        ]);
    })->throws(QueryException::class, 'tidak boleh ditambahkan');
});

describe('void dengan jurnal pembalik', function () {
    beforeEach(function () {
        $this->posted = $this->postJournal('2026-12-05', [
            ['6-2000', '2500000', '0'],
            ['1-1101', '0', '2500000'],
        ]);
    });

    it('membuat jurnal pembalik bertanggal sama dan menandai jurnal asli void', function () {
        $reversal = $this->journals->reverse($this->posted, 'Salah akun');
        $original = $this->posted->fresh();

        expect($original->status)->toBe(JournalStatus::Void)
            ->and($original->void_reason)->toBe('Salah akun')
            ->and($original->reversal->is($reversal))->toBeTrue()
            ->and($reversal->status)->toBe(JournalStatus::Posted)
            ->and($reversal->origin)->toBe(JournalOrigin::Reversal)
            ->and($reversal->date->toDateString())->toBe('2026-12-05')
            ->and($reversal->number)->toBe('JV/PST/2026/12/00002')
            ->and($reversal->description)->toBe('Pembalik JV/PST/2026/12/00001: Salah akun');

        $lines = $reversal->lines()->get();
        expect($lines[0]->account_id)->toBe($this->accountId('6-2000'))
            ->and($lines[0]->credit->toDecimalString())->toBe('2500000.00')
            ->and($lines[1]->debit->toDecimalString())->toBe('2500000.00');
    });

    it('menetralkan saldo di neraca saldo', function () {
        $this->journals->reverse($this->posted, 'Salah akun');

        $report = app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'));

        expect($report->rows)->toBe([])
            ->and($report->isBalanced())->toBeTrue();
    });

    it('mewajibkan alasan', function () {
        $this->journals->reverse($this->posted, '   ');
    })->throws(AccountingException::class, 'Alasan void wajib diisi.');

    it('tidak bisa dilakukan dua kali', function () {
        $this->journals->reverse($this->posted, 'Salah akun');
        $this->journals->reverse($this->posted->fresh(), 'Lagi');
    })->throws(AccountingException::class, 'sudah di-void');

    it('tidak berlaku untuk jurnal pembalik', function () {
        $reversal = $this->journals->reverse($this->posted, 'Salah akun');
        $this->journals->reverse($reversal, 'Balik lagi');
    })->throws(AccountingException::class, 'Jurnal pembalik tidak bisa di-void.');

    it('tetap bisa dilakukan walau akunnya sudah dinonaktifkan', function () {
        Account::query()->where('code', '6-2000')->update(['is_active' => false]);

        $reversal = $this->journals->reverse($this->posted, 'Akun tidak dipakai lagi');

        expect($reversal->status)->toBe(JournalStatus::Posted);
    });
});

describe('penomoran', function () {
    it('berurutan per cabang dan per bulan, draft tidak memakai nomor', function () {
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
        $line = [['1-1101', '1000', '0'], ['3-1000', '0', '1000']];

        $this->journals->createDraft($this->journalEntry('2026-12-01', $line));
        $a = $this->postJournal('2026-12-02', $line);
        $b = $this->postJournal('2026-12-03', $line);
        $c = $this->postJournal('2026-12-03', $line, $bandung->id);
        $d = $this->postJournal('2026-11-30', $line);

        expect([$a->number, $b->number, $c->number, $d->number])->toBe([
            'JV/PST/2026/12/00001',
            'JV/PST/2026/12/00002',
            'JV/BDG/2026/12/00001',
            'JV/PST/2026/11/00001',
        ]);
    });

    it('memakai format dari database', function () {
        DocumentNumberFormat::query()
            ->where('doc_type', 'JV')
            ->update(['format' => 'JU-{YY}{MM}-{SEQ:3}']);

        $journal = $this->postJournal('2026-12-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

        expect($journal->number)->toBe('JU-2612-001');
    });
});

it('menolak posting saat langganan berakhir (mode baca-saja)', function () {
    $draft = $this->journals->createDraft($this->journalEntry('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]));

    $this->company->subscriptions()->update([
        'starts_on' => '2026-10-01',
        'ends_on' => '2026-11-30',
    ]);
    $this->inCompany($this->company->fresh());

    $this->journals->post($draft);
})->throws(AccountingException::class, 'mode baca-saja');

it('tidak bisa memposting jurnal perusahaan lain', function () {
    $draft = $this->journals->createDraft($this->journalEntry('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]));

    $this->inCompany($this->createCompany());

    $this->journals->post($draft);
})->throws(ModelNotFoundException::class);

it('menyimpan semua baris jurnal di cabang jurnal', function () {
    $journal = $this->postJournal('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    expect(Journal::query()->count())->toBe(1)
        ->and($journal->lines()->pluck('branch_id')->unique()->all())->toBe([$journal->branch_id])
        ->and($journal->lines()->pluck('date')->map->toDateString()->unique()->all())->toBe(['2026-12-05']);
});
