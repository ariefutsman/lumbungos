<?php

declare(strict_types=1);

use App\Domain\CashBank\Actions\ImportBankStatementAction;
use App\Domain\CashBank\Actions\SaveBankImportProfileAction;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankRule;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/*
 * PRD 10.2: impor mutasi bank dengan profil, deteksi duplikat (skenario 15.10).
 */

beforeEach(function () {
    Storage::fake(config('import.disk'));
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
});

it('membuat preset profil (ditandai perlu verifikasi) dan contoh aturan saat perusahaan dibuat', function () {
    expect(BankImportProfile::query()->orderBy('id')->pluck('name')->all())->toBe(['Format umum LumbungOS', 'BCA (CSV)', 'Mandiri (CSV)', 'BRI (CSV)', 'BNI (CSV)'])
        ->and(BankImportProfile::query()->where('name', 'BCA (CSV)')->value('notes'))->toContain('Perlu diverifikasi')
        ->and(BankRule::query()->with('account')->get()->map(fn ($rule) => $rule->keyword.'→'.$rule->account->code)->all())->toBe(['ADM→6-6000', 'BUNGA→7-1000']);
});

it('mengimpor mutasi, melewati baris judul/saldo, dan mencatat periode', function () {
    $path = $this->bankCsv([
        ['', 'Saldo awal', '', '', '1.000.000,00'],
        ['01/12/2026', 'SETORAN TUNAI', '500.000,00', '', '1.500.000,00'],
        ['02/12/2026', 'BIAYA ADM', '', '15.000,00', '1.485.000,00'],
        ['03/12/2026', 'TRANSFER  KE   VENDOR', '', '250.000,50', '1.234.999,50'],
    ], ['Rekening: 123', 'Periode: Desember 2026']);

    $statement = app(ImportBankStatementAction::class)->execute($this->owner, $this->cashBankId('1-1201'), $this->generalProfileId(), $path, 'mutasi.csv');
    $lines = $statement->lines()->orderBy('row_number')->get();

    expect($statement->lines_count)->toBe(3)
        ->and($statement->duplicates_count)->toBe(0)
        ->and($statement->period_start->toDateString())->toBe('2026-12-01')
        ->and($statement->period_end->toDateString())->toBe('2026-12-03')
        ->and($statement->getAttribute('skipped_rows'))->toBe([2, 3, 4])
        ->and($lines[0]->amount_in->toDecimalString())->toBe('500000.00')
        ->and($lines[2]->amount_out->toDecimalString())->toBe('250000.50')
        ->and($lines[2]->description)->toBe('TRANSFER KE VENDOR')
        ->and($lines[2]->balance->toDecimalString())->toBe('1234999.50');
});

it('menolak impor ulang file yang sama dan hanya menyimpan baris baru (skenario 15.10)', function () {
    $rows = [
        ['01/12/2026', 'SETORAN', '500.000,00', '', '1.500.000,00'],
        ['01/12/2026', 'BIAYA ADM', '', '5.000,00', '1.495.000,00'],
    ];
    $this->importStatement($rows);

    expect(fn () => $this->importStatement($rows))->toThrow(BankException::class, 'sudah pernah diimpor');

    $next = $this->importStatement([...$rows, ['02/12/2026', 'BUNGA', '1.000,00', '', '1.496.000,00']]);

    expect($next->lines_count)->toBe(1)
        ->and($next->duplicates_count)->toBe(2)
        ->and(BankStatementLine::query()->count())->toBe(3);
});

it('dua mutasi identik dalam satu file tetap tersimpan keduanya', function () {
    $statement = $this->importStatement([
        ['05/12/2026', 'BIAYA ADM', '', '5.000,00'],
        ['05/12/2026', 'BIAYA ADM', '', '5.000,00'],
    ]);

    expect($statement->lines_count)->toBe(2);
    expect(fn () => $this->importStatement([['05/12/2026', 'BIAYA ADM', '', '5.000,00'], ['05/12/2026', 'BIAYA ADM', '', '5.000,00']]))
        ->toThrow(BankException::class, 'sudah pernah diimpor');

    expect($this->importStatement([
        ['05/12/2026', 'BIAYA ADM', '', '5.000,00'],
        ['05/12/2026', 'BIAYA ADM', '', '5.000,00'],
        ['05/12/2026', 'BIAYA ADM', '', '5.000,00'],
    ])->lines_count)->toBe(1);
});

it('nominal yang tidak terbaca menggagalkan seluruh file', function () {
    expect(fn () => $this->importStatement([
        ['01/12/2026', 'A', '100,00'],
        ['02/12/2026', 'B', 'seratus'],
    ]))->toThrow(BankException::class, 'baris: 3');

    expect(BankStatementLine::query()->count())->toBe(0)
        ->and(Storage::disk(config('import.disk'))->allFiles('imports/test'))->toBe([]);
});

it('profil dengan satu kolom bertanda DB/CR dan profil nominal bertanda minus', function () {
    $flag = app(SaveBankImportProfileAction::class)->execute(['name' => 'Bank X', 'settings' => [
        'start_row' => 2, 'date_column' => 'A', 'date_format' => 'd/m/Y', 'description_columns' => 'B',
        'amount_mode' => 'flag', 'amount_column' => 'C', 'flag_column' => 'C', 'out_flags' => 'DB', 'decimal_separator' => ',',
    ]]);
    $signed = app(SaveBankImportProfileAction::class)->execute(['name' => 'Bank Y', 'settings' => [
        'date_column' => 'a', 'date_format' => 'Y-m-d', 'description_columns' => ['b'], 'amount_mode' => 'signed', 'amount_column' => 'c',
    ]]);

    $flagged = $this->importStatement([['01/12/2026', 'TRF', '1.000,00 DB'], ['01/12/2026', 'SETOR', '2.000,00 CR']], profileId: $flag->id);
    $minus = $this->importStatement([['2026-12-02', 'TRF', '-300.5'], ['2026-12-02', 'SETOR', '400']], profileId: $signed->id);

    expect($flagged->lines()->orderBy('row_number')->get()->map(fn ($line) => [$line->amount_in->toDecimalString(), $line->amount_out->toDecimalString()])->all())
        ->toBe([['0.00', '1000.00'], ['2000.00', '0.00']])
        ->and($minus->lines()->orderBy('row_number')->get()->map(fn ($line) => $line->amount_out->toDecimalString())->all())->toBe(['300.50', '0.00'])
        ->and(fn () => app(SaveBankImportProfileAction::class)->execute(['name' => 'bank x', 'settings' => $flag->settings]))->toThrow(BankException::class, 'sudah ada')
        ->and(fn () => app(SaveBankImportProfileAction::class)->execute(['name' => 'Z', 'settings' => ['date_column' => 'A', 'description_columns' => 'B', 'amount_mode' => 'split', 'in_column' => 'C']]))->toThrow(BankException::class, 'Lengkapi');
});

it('hanya rekening bank yang bisa menerima mutasi dan kasir tidak bisa mengimpor', function () {
    expect(fn () => $this->importStatement([['01/12/2026', 'A', '1,00']], accountCode: '1-1101'))->toThrow(BankException::class, 'rekening bank');

    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);
    $admin = $this->addMember($this->company, CompanyRole::Admin, [$this->branchId()]);

    expect(fn () => $this->importStatement([['01/12/2026', 'A', '1,00']], user: $cashier))->toThrow(BankException::class, 'tidak berwenang')
        ->and($this->importStatement([['01/12/2026', 'A', '1,00']], user: $admin)->lines_count)->toBe(1);
});

it('mutasi perusahaan lain tidak terlihat', function () {
    $this->importStatement([['01/12/2026', 'A', '1,00']]);
    $other = $this->createCompany();
    $this->inCompany($other);

    expect(BankStatementLine::query()->count())->toBe(0)
        ->and(BankImportProfile::query()->count())->toBe(5);
});
