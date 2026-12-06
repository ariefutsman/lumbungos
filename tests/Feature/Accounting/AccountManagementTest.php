<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Actions\UpdateAccountMappingsAction;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use Carbon\CarbonImmutable;

/*
 * PRD 6.2 & 6.3: aturan bagan akun dan akun default.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
    $this->save = app(SaveAccountAction::class);
});

function account(string $code): Account
{
    return Account::query()->where('code', $code)->firstOrFail();
}

it('membuat akun detail di bawah header dengan tipe dan saldo normal dari induk', function () {
    $account = $this->save->execute([
        'parent_id' => account('1-1200')->id,
        'code' => '1-1202',
        'name' => 'Bank BCA',
        'is_cash_bank' => true,
    ]);

    expect($account->type)->toBe(AccountType::Asset)
        ->and($account->normal_balance)->toBe(NormalBalance::Debit)
        ->and($account->is_cash_bank)->toBeTrue()
        ->and($account->is_system)->toBeFalse();
});

it('menolak kode akun ganda tanpa membedakan huruf besar/kecil', function () {
    $this->save->execute(['code' => '6-9100', 'name' => 'Beban A', 'type' => 'expense', 'parent_id' => account('6')->id]);
    $this->save->execute(['code' => '6-9100', 'name' => 'Beban B', 'type' => 'expense', 'parent_id' => account('6')->id]);
})->throws(AccountingException::class, 'Kode akun 6-9100 sudah dipakai.');

it('menolak induk yang bukan header atau berbeda tipe', function (string $parent, string $type, string $message) {
    expect(fn () => $this->save->execute(['code' => '9-0001', 'name' => 'Uji', 'type' => $type, 'parent_id' => account($parent)->id]))
        ->toThrow(AccountingException::class, $message);
})->with([
    'induk detail' => ['1-1101', 'asset', 'Akun induk harus akun header.'],
    'tipe berbeda' => ['6', 'asset', 'Tipe akun harus sama'],
]);

it('mengizinkan pendapatan lain dan beban lain berbagi header grup 7', function () {
    $account = $this->save->execute(['code' => '7-3000', 'name' => 'Beban Selisih Kurs', 'type' => 'other_expense', 'parent_id' => account('7')->id]);

    expect($account->parent_id)->toBe(account('7')->id);
});

it('menolak induk yang membentuk lingkaran', function () {
    $this->save->execute([
        ...account('1-1')->only(['code', 'name', 'type', 'normal_balance', 'is_header', 'is_active']),
        'type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => account('1-1100')->id,
    ], account('1-1'));
})->throws(AccountingException::class, 'turunannya');

it('mengunci tipe, jenis, dan status aktif akun sistem tetapi kode dan nama boleh diubah', function () {
    $piutang = account('1-1300');

    $updated = $this->save->execute([
        'parent_id' => $piutang->parent_id,
        'code' => '1-1310',
        'name' => 'Piutang Dagang',
        'type' => 'asset',
        'normal_balance' => 'debit',
        'is_header' => false,
        'is_active' => true,
    ], $piutang);

    expect($updated->code)->toBe('1-1310')->and($updated->name)->toBe('Piutang Dagang');

    expect(fn () => $this->save->execute([...$updated->only(['parent_id', 'code', 'name']), 'type' => 'asset', 'is_header' => false, 'is_active' => false], $updated))
        ->toThrow(AccountingException::class, 'Akun sistem');
});

it('menolak mengubah tipe akun yang sudah punya transaksi', function () {
    $this->postJournal('2026-12-02', [['6-1000', '1000', '0'], ['1-1101', '0', '1000']]);
    $gaji = account('6-1000');

    $this->save->execute([...$gaji->only(['code', 'name']), 'type' => 'other_expense', 'is_header' => false, 'is_active' => true], $gaji);
})->throws(AccountingException::class, 'Tipe akun tidak bisa diubah');

it('menolak menjadikan header akun yang sudah punya transaksi', function () {
    $this->postJournal('2026-12-02', [['6-1000', '1000', '0'], ['1-1101', '0', '1000']]);
    $gaji = account('6-1000');

    $this->save->execute([...$gaji->only(['parent_id', 'code', 'name']), 'type' => 'expense', 'is_header' => true, 'is_active' => true], $gaji);
})->throws(AccountingException::class, 'tidak bisa dijadikan header');

it('menolak menonaktifkan akun yang dipakai sebagai akun default', function () {
    // Akun default yang bukan akun sistem: ganti mapping bank_charges ke akun baru lalu coba nonaktifkan.
    $baru = $this->save->execute(['code' => '6-6100', 'name' => 'Biaya Bank Lain', 'type' => 'expense', 'parent_id' => account('6')->id]);
    $mappings = app(AccountMappingService::class)->all();
    $mappings[AccountMappingKey::BankCharges->value] = $baru->id;
    app(UpdateAccountMappingsAction::class)->execute($mappings);

    $this->save->execute([...$baru->only(['parent_id', 'code', 'name']), 'type' => 'expense', 'is_header' => false, 'is_active' => false], $baru);
})->throws(AccountingException::class, 'dipakai sebagai akun default');

describe('hapus akun', function () {
    it('boleh untuk akun biasa tanpa transaksi (soft delete)', function () {
        app(DeleteAccountAction::class)->execute(account('6-4000'));

        expect(Account::query()->where('code', '6-4000')->exists())->toBeFalse()
            ->and(Account::withTrashed()->where('code', '6-4000')->exists())->toBeTrue();
    });

    it('menolak akun sistem, akun bertransaksi, dan akun yang punya anak', function (string $code, string $message) {
        $this->postJournal('2026-12-02', [['6-2000', '1000', '0'], ['1-1101', '0', '1000']]);

        expect(fn () => app(DeleteAccountAction::class)->execute(account($code)))
            ->toThrow(AccountingException::class, $message);
    })->with([
        'akun sistem' => ['3-4000', 'Akun sistem tidak boleh dihapus.'],
        'punya transaksi' => ['6-2000', 'sudah punya transaksi'],
        'punya anak' => ['1-1100', 'punya sub-akun'],
    ]);

    it('membebaskan kodenya untuk dipakai lagi', function () {
        app(DeleteAccountAction::class)->execute(account('6-4000'));

        $account = $this->save->execute(['code' => '6-4000', 'name' => 'Beban Transportasi (baru)', 'type' => 'expense', 'parent_id' => account('6')->id]);

        expect($account->exists)->toBeTrue();
    });
});

describe('akun default', function () {
    it('bisa diganti ke akun dengan tipe yang sesuai', function () {
        $mappings = app(AccountMappingService::class)->all();
        $mappings['sales_revenue'] = account('4-2000')->id;

        app(UpdateAccountMappingsAction::class)->execute($mappings);

        expect(app(AccountMappingService::class)->account(AccountMappingKey::SalesRevenue)->code)->toBe('4-2000');
    });

    it('menolak akun dengan tipe yang tidak sesuai', function () {
        $mappings = app(AccountMappingService::class)->all();
        $mappings['vat_out'] = account('1-1500')->id;

        app(UpdateAccountMappingsAction::class)->execute($mappings);
    })->throws(AccountingException::class, 'harus bertipe Liabilitas');

    it('menolak akun header atau kunci kosong', function () {
        $mappings = app(AccountMappingService::class)->all();
        $mappings['inventory'] = account('1-1')->id;

        app(UpdateAccountMappingsAction::class)->execute($mappings);
    })->throws(AccountingException::class, 'harus akun detail yang aktif');
});
