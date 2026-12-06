<?php

declare(strict_types=1);

use App\Domain\CashBank\Actions\DeleteCashBankAccountAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\Inventory\Actions\DeleteProductAction;
use App\Domain\Purchasing\Actions\DeleteSupplierAction;
use App\Domain\Sales\Actions\DeleteCustomerAction;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Tax\Actions\DeleteTaxRateAction;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;
use Carbon\CarbonImmutable;

/*
 * D-086: data master yang sudah dipakai transaksi (draft maupun posted) tidak bisa dihapus, cukup dinonaktifkan.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
});

it('menolak menghapus pelanggan yang sudah dipakai, tapi menghapus yang belum', function () {
    $used = $this->customer('PLG-01');
    $unused = $this->customer('PLG-02');
    $this->draftInvoice($used, ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '1000']]]);

    expect(fn () => app(DeleteCustomerAction::class)->execute($used))->toThrow(MasterDataException::class, 'sudah dipakai transaksi');

    app(DeleteCustomerAction::class)->execute($unused);
    expect($unused->fresh()->trashed())->toBeTrue()
        ->and($used->fresh()->trashed())->toBeFalse();
});

it('menolak menghapus supplier yang dipakai kas keluar', function () {
    $used = $this->supplier('SUP-01');
    $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000']], ['supplier_id' => $used->id]);

    expect(fn () => app(DeleteSupplierAction::class)->execute($used))->toThrow(MasterDataException::class, 'sudah dipakai transaksi');

    $unused = $this->supplier('SUP-02');
    app(DeleteSupplierAction::class)->execute($unused);
    expect($unused->fresh()->trashed())->toBeTrue();
});

it('menolak menghapus produk yang punya mutasi stok', function () {
    $used = $this->stockProduct('BRG-01');
    $this->stockIn($used, '2026-12-01', '1', '1000');

    expect(fn () => app(DeleteProductAction::class)->execute($used))->toThrow(MasterDataException::class, 'mutasi stok');

    $unused = $this->stockProduct('BRG-02');
    app(DeleteProductAction::class)->execute($unused);
    expect($unused->fresh()->trashed())->toBeTrue();
});

it('menolak menghapus tarif pajak yang dipakai transaksi', function () {
    $vendor = $this->supplier();
    $this->draftCash(CashTransactionType::Out, [['account' => '6-9000', 'amount' => '1000', 'is_withholding_applicable' => true]], [
        'supplier_id' => $vendor->id, 'withholding_rate_id' => $this->taxRateId('PPH23-2'),
    ]);
    $rate = TaxRate::query()->findOrFail($this->taxRateId('PPH23-2'));

    expect(fn () => app(DeleteTaxRateAction::class)->execute($rate))->toThrow(TaxException::class, 'sudah dipakai transaksi')
        ->and($this->owner->can('delete', $rate))->toBeFalse();

    $unused = TaxRate::query()->findOrFail($this->taxRateId('PPH23-15'));
    app(DeleteTaxRateAction::class)->execute($unused);
    expect($unused->fresh()->trashed())->toBeTrue();
});

it('menolak menghapus rekening kas/bank yang dipakai transaksi', function () {
    $this->draftCash(CashTransactionType::In, [['account' => '7-1000', 'amount' => '1000']], ['cash_bank_account_id' => $this->cashBankId('1-1201')]);

    expect(fn () => app(DeleteCashBankAccountAction::class)->execute($this->cashBankModel('1-1201')))->toThrow(MasterDataException::class, 'sudah dipakai transaksi');

    $unused = $this->cashBankModel('1-1102');
    app(DeleteCashBankAccountAction::class)->execute($unused);
    expect($unused->fresh()->trashed())->toBeTrue();
});
