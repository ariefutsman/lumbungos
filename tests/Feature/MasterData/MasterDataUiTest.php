<?php

declare(strict_types=1);

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Filament\Pages\Tax\TaxSettings;
use App\Filament\Resources\CashBankAccounts\Pages\CreateCashBankAccount;
use App\Filament\Resources\CashBankAccounts\Pages\EditCashBankAccount;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\ProductCategories\Pages\ManageProductCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\TaxRates\Pages\EditTaxRate;
use App\Filament\Resources\Units\Pages\ManageUnits;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament Fase 3: semua penyimpanan lewat action domain.
 */

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

it('membuat dan mengubah pelanggan dari form', function () {
    Livewire::test(CreateCustomer::class)
        ->fillForm(['code' => 'c-01', 'name' => 'Toko Berkah', 'credit_limit' => '5000000', 'payment_term_days' => 30, 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $customer = Customer::query()->sole();

    expect($customer->code)->toBe('C-01')
        ->and($customer->credit_limit->toDecimalString())->toBe('5000000.00');

    Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
        ->assertSchemaStateSet(['credit_limit' => '5000000.00', 'code' => 'C-01'])
        ->fillForm(['credit_limit' => '', 'is_pkp' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($customer->fresh()->credit_limit)->toBeNull()
        ->and($customer->fresh()->is_pkp)->toBeTrue();
});

it('menampilkan galat validasi kode ganda di form', function () {
    Customer::query()->create(['code' => 'C-01', 'name' => 'A']);

    Livewire::test(CreateCustomer::class)
        ->fillForm(['code' => 'c-01', 'name' => 'B'])
        ->call('create')
        ->assertHasFormErrors(['code']);
});

it('membuat produk beserta konversi satuan dari form lalu memuatnya kembali', function () {
    $pcs = Unit::query()->where('code', 'PCS')->value('id');
    $box = Unit::query()->where('code', 'BOX')->value('id');

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'sku' => 'sku-1',
            'name' => 'Mie Instan',
            'type' => 'stock',
            'base_unit_id' => $pcs,
            'sale_price' => '3500',
            'last_purchase_price' => '3000',
            'min_stock' => '40',
            'conversions' => [['unit_id' => $box, 'ratio' => '40']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->sole();

    expect($product->units()->count())->toBe(2);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet([
            'sale_price' => '3500.00',
            'min_stock' => '40',
            'conversions' => [['unit_id' => $box, 'ratio' => '40']],
        ])
        ->fillForm(['conversions' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->units()->count())->toBe(1);
});

it('membuat satuan dan kategori lewat modal', function () {
    Livewire::test(ManageUnits::class)
        ->callAction('create', ['code' => 'lsn', 'name' => 'Lusin', 'is_active' => true])
        ->assertHasNoActionErrors();

    Livewire::test(ManageProductCategories::class)
        ->callAction('create', ['name' => 'Minuman', 'sales_account_id' => $this->accountId('4-1000')])
        ->assertHasNoActionErrors();

    expect(Unit::query()->where('code', 'LSN')->exists())->toBeTrue()
        ->and(ProductCategory::query()->sole()->sales_account_id)->toBe($this->accountId('4-1000'));
});

it('menampilkan notifikasi saat menghapus satuan yang dipakai lewat aksi tabel', function () {
    $pcs = Unit::query()->where('code', 'PCS')->sole();
    Product::query()->create(['sku' => 'X', 'name' => 'X', 'type' => 'stock', 'base_unit_id' => $pcs->id]);

    Livewire::test(ManageUnits::class)
        ->assertActionHidden(TestAction::make('delete')->table($pcs));
});

it('membuat rekening bank baru dari form', function () {
    Livewire::test(CreateCashBankAccount::class)
        ->assertSchemaStateSet(['type' => 'bank', 'account_source' => 'new', 'parent_id' => $this->accountId('1-1200'), 'code' => '1-1202'])
        ->fillForm(['name' => 'Bank BRI', 'bank_name' => 'BRI', 'account_number' => '0011'])
        ->call('create')
        ->assertHasNoFormErrors();

    $bank = CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1202'))->sole();

    expect($bank->account->name)->toBe('Bank BRI');

    Livewire::test(EditCashBankAccount::class, ['record' => $bank->getRouteKey()])
        ->assertSchemaStateSet(['account_code' => '1-1202', 'name' => 'Bank BRI', 'is_active' => true])
        ->fillForm(['name' => 'Bank BRI Giro'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($bank->account->fresh()->name)->toBe('Bank BRI Giro');
});

it('mengubah tarif pajak dan pengaturan pajak dari UI', function () {
    $rate = TaxRate::query()->where('code', 'PPH23-2')->sole();

    Livewire::test(EditTaxRate::class, ['record' => $rate->getRouteKey()])
        ->assertSchemaStateSet(['rate' => '2', 'dpp_multiplier_numerator' => 1])
        ->fillForm(['rate' => '2.5'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((string) $rate->fresh()->rate)->toBe('2.5000');

    Livewire::test(TaxSettings::class)
        ->assertSchemaStateSet(['is_pkp' => false, 'rounding_mode' => 'half_up'])
        ->fillForm(['is_pkp' => true, 'prices_include_vat' => true])
        ->call('save')
        ->assertNotified();

    expect(app(TaxSettingsService::class)->get()->isPkp)->toBeTrue()
        ->and(app(TaxSettingsService::class)->get()->pricesIncludeVat)->toBeTrue();
});

it('menolak tarif PPN default yang bukan PPN atau kosong untuk PKP di form pengaturan pajak', function () {
    Livewire::test(TaxSettings::class)
        ->fillForm(['default_vat_rate_id' => TaxRate::query()->where('code', 'PPH23-2')->value('id')])
        ->call('save')
        ->assertHasFormErrors(['default_vat_rate_id']);

    Livewire::test(TaxSettings::class)
        ->fillForm(['is_pkp' => true, 'default_vat_rate_id' => null])
        ->call('save')
        ->assertHasFormErrors(['default_vat_rate_id' => 'required']);
});

it('menampilkan galat domain sebagai notifikasi di form', function () {
    $default = TaxRate::query()->where('code', 'PPN12')->sole();

    Livewire::test(EditTaxRate::class, ['record' => $default->getRouteKey()])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertNotified('Tarif ini adalah tarif PPN default. Ganti dulu tarif default di Pengaturan Pajak.');

    expect($default->fresh()->is_active)->toBeTrue();
});
