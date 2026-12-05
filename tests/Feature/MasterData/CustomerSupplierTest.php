<?php

declare(strict_types=1);

use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Domain\Sales\Actions\DeleteCustomerAction;
use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Sales\Models\Customer;
use App\Domain\Shared\Exceptions\MasterDataException;

/*
 * PRD 7.1: pelanggan dan supplier.
 */

beforeEach(function () {
    $this->inCompany($this->createCompany());
});

it('menyimpan pelanggan lengkap dengan batas kredit dan akun piutang override', function () {
    $customer = app(SaveCustomerAction::class)->execute([
        'code' => 'c-001',
        'name' => '  PT Sinar Jaya ',
        'npwp' => '01.234.567.8-901.000',
        'email' => 'keuangan@sinarjaya.test',
        'credit_limit' => '25000000.50',
        'payment_term_days' => '30',
        'is_pkp' => true,
        'receivable_account_id' => $this->accountId('1-1300'),
    ]);

    expect($customer->code)->toBe('C-001')
        ->and($customer->name)->toBe('PT Sinar Jaya')
        ->and($customer->credit_limit->toDecimalString())->toBe('25000000.50')
        ->and($customer->payment_term_days)->toBe(30)
        ->and($customer->is_pkp)->toBeTrue()
        ->and($customer->receivableAccount->code)->toBe('1-1300');
});

it('menyimpan batas kredit kosong sebagai tanpa batas', function () {
    $customer = app(SaveCustomerAction::class)->execute(['code' => 'UMUM', 'name' => 'Pelanggan Umum', 'credit_limit' => '']);

    expect($customer->fresh()->credit_limit)->toBeNull()
        ->and($customer->payment_term_days)->toBe(0)
        ->and($customer->is_active)->toBeTrue();
});

it('menolak data pelanggan yang tidak valid', function (array $data, string $message) {
    if (($data['receivable_account_id'] ?? null) === 'liability') {
        $data['receivable_account_id'] = $this->accountId('2-1100');
    }

    expect(fn () => app(SaveCustomerAction::class)->execute(['code' => 'C-9', 'name' => 'X', ...$data]))
        ->toThrow(MasterDataException::class, $message);
})->with([
    'tanpa kode' => [['code' => '  '], 'Kode wajib diisi.'],
    'tanpa nama' => [['name' => ''], 'Nama wajib diisi.'],
    'batas kredit float' => [['credit_limit' => 1000.5], 'Angka tidak valid.'],
    'termin negatif' => [['payment_term_days' => '-1'], 'Angka tidak valid.'],
    'akun piutang bukan aset' => [['receivable_account_id' => 'liability'], 'Akun yang dipilih tidak valid.'],
]);

it('membebaskan kode pelanggan setelah dihapus (soft delete)', function () {
    $customer = app(SaveCustomerAction::class)->execute(['code' => 'C-1', 'name' => 'A']);

    expect(fn () => app(SaveCustomerAction::class)->execute(['code' => 'c-1', 'name' => 'B']))->toThrow(MasterDataException::class);

    app(DeleteCustomerAction::class)->execute($customer);

    expect(Customer::withTrashed()->find($customer->id)->trashed())->toBeTrue()
        ->and(app(SaveCustomerAction::class)->execute(['code' => 'C-1', 'name' => 'B'])->exists)->toBeTrue();
});

it('menyimpan supplier', function () {
    $supplier = app(SaveSupplierAction::class)->execute([
        'code' => 'sup-01',
        'name' => 'CV Tani Makmur',
        'contact_person' => 'Bu Sari',
        'payment_term_days' => 14,
        'is_pkp' => true,
    ]);

    expect($supplier->code)->toBe('SUP-01')
        ->and($supplier->contact_person)->toBe('Bu Sari')
        ->and($supplier->payment_term_days)->toBe(14)
        ->and($supplier->is_pkp)->toBeTrue()
        ->and(fn () => app(SaveSupplierAction::class)->execute(['code' => 'SUP-01', 'name' => 'Lain']))->toThrow(MasterDataException::class);
});
