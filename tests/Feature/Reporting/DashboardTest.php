<?php

declare(strict_types=1);

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\PurchaseInvoices\Pages\CreatePurchaseInvoice;
use App\Filament\Resources\SalesInvoices\Pages\CreateSalesInvoice;
use App\Filament\Widgets\Dashboard\CashierRecent;
use App\Filament\Widgets\Dashboard\CashierStats;
use App\Filament\Widgets\Dashboard\DueInvoices;
use App\Filament\Widgets\Dashboard\LowStock;
use App\Filament\Widgets\Dashboard\SalesChart;
use App\Filament\Widgets\Dashboard\SummaryStats;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Dasbor (PRD 12.3, DESIGN 6) dan dasbor kasir (DESIGN 6.6).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->extendSubscription($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);

    $this->product = $this->stockProduct('BRG-01', ['min_stock' => '10']);
    $this->stockIn($this->product, '2026-11-01', '20', '5000');
    $this->buyer = $this->customer();
});

it('kartu ringkasan: kas, penjualan dengan perubahan, laba & margin, piutang dan utang jatuh tempo', function () {
    $this->postJournal('2026-11-02', [['1-1101', '10000000', '0'], ['3-1000', '0', '10000000']]);
    $this->invoice($this->buyer, ['date' => '2026-11-10', 'lines' => [['product_id' => $this->product->id, 'quantity' => '2', 'unit_price' => '50000']]]);
    $this->invoice($this->buyer, ['date' => '2026-12-01', 'payment_term_days' => 7, 'lines' => [['product_id' => $this->product->id, 'quantity' => '3', 'unit_price' => '50000']]]);
    $bill = $this->bill($this->supplier(), ['date' => '2026-12-01', 'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '5000']]]);

    $data = app(DashboardService::class)->summary($this->owner, null, CarbonImmutable::parse('2026-12-01'));

    expect($data['cash']->toDecimalString())->toBe('10000000.00')
        ->and($data['sales']->toDecimalString())->toBe('150000.00')
        ->and($data['sales_previous']->toDecimalString())->toBe('100000.00')
        ->and(DashboardService::percentChange($data['sales'], $data['sales_previous']))->toBe('50.0')
        ->and($data['profit']->toDecimalString())->toBe('135000.00')
        ->and($data['receivable_due_count'])->toBe(2)
        ->and($data['receivable_due']->toDecimalString())->toBe('250000.00')
        ->and($data['payable_due_count'])->toBe($bill->due_date->lessThanOrEqualTo(CarbonImmutable::parse('2026-12-22')) ? 1 : 0);

    Livewire::test(SummaryStats::class, ['pageFilters' => ['month' => '2026-12']])
        ->assertSee('Kas &amp; Bank', false)
        ->assertSee('Rp 10 jt')
        ->assertSee('+50,0% dari November')
        ->assertSee('Margin 90,0%')
        ->assertSee('2 faktur lewat tempo');
});

it('grafik penjualan 12 bulan: bulan terpilih emas, lainnya hijau, dalam juta', function () {
    $this->invoice($this->buyer, ['date' => '2026-12-02', 'lines' => [['product_id' => $this->product->id, 'quantity' => '5', 'unit_price' => '500000']]]);

    $series = app(DashboardService::class)->monthlySales($this->owner, null, CarbonImmutable::parse('2026-12-01'));
    expect($series)->toHaveCount(12)
        ->and(array_key_first($series))->toBe('2026-01')
        ->and($series['2026-12']->toDecimalString())->toBe('2500000.00');

    $chart = Livewire::test(SalesChart::class, ['pageFilters' => ['month' => '2026-12']])->instance();
    $data = (fn () => $this->getData())->call($chart);
    expect(end($data['datasets'][0]['data']))->toBe(2.5)
        ->and(end($data['datasets'][0]['backgroundColor']))->toBe('#E0A526')
        ->and($data['datasets'][0]['backgroundColor'][0])->toBe('#0F3D3E')
        ->and(end($data['labels']))->toBe('Des');
});

it('daftar faktur jatuh tempo 7 hari dan stok di bawah minimum dengan tautan pembelian', function () {
    $this->invoice($this->buyer, ['date' => '2026-12-10', 'payment_term_days' => 8, 'lines' => [['product_id' => $this->product->id, 'quantity' => '15', 'unit_price' => '10000']]]);
    $late = $this->invoice($this->customer('PLG-02'), ['date' => '2026-12-10', 'payment_term_days' => 30, 'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '10000']]]);

    Livewire::test(DueInvoices::class)
        ->assertSee($this->buyer->name)
        ->assertSee('jatuh tempo 18 Des 2026')
        ->assertDontSee($late->number);

    Livewire::test(LowStock::class)
        ->assertSee($this->product->label())
        ->assertSee('Buat pesanan pembelian')
        ->assertSee('produk='.$this->product->id, false);

    Livewire::test(CreatePurchaseInvoice::class, ['prefillProduct' => (string) $this->product->id])
        ->assertSet('data.lines', fn (array $lines) => collect($lines)->first()['product_id'] === $this->product->id
            && collect($lines)->first()['quantity'] === '6');
});

it('cache dasbor dibersihkan saat jurnal diposting', function () {
    $service = app(DashboardService::class);
    expect($service->summary($this->owner, null, CarbonImmutable::parse('2026-12-01'))['cash']->isZero())->toBeTrue();

    $this->postJournal('2026-12-03', [['1-1101', '750000', '0'], ['3-1000', '0', '750000']]);

    expect($service->summary($this->owner, null, CarbonImmutable::parse('2026-12-01'))['cash']->toDecimalString())->toBe('750000.00');
});

it('halaman dasbor menampilkan filter dan menu transaksi baru untuk owner', function () {
    Livewire::test(Dashboard::class)
        ->assertSee('Desember 2026')
        ->assertActionVisible('new_sales_invoice')
        ->assertActionVisible('new_journal')
        ->assertSeeLivewire(SummaryStats::class)
        ->assertDontSeeLivewire(CashierStats::class);
});

it('dasbor kasir: penjualan & transaksi hari ini di cabangnya, kas di laci, transaksi terakhirnya', function () {
    $this->invoice($this->buyer, ['date' => '2026-12-15', 'kind' => 'cash', 'cash_bank_account_id' => $this->cashBankId(), 'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '25000']]]);

    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);
    $this->actingInCompany($cashier, $this->company);
    $this->invoice($this->buyer, ['date' => '2026-12-15', 'kind' => 'cash', 'cash_bank_account_id' => $this->cashBankId(), 'lines' => [['product_id' => $this->product->id, 'quantity' => '2', 'unit_price' => '10000']]]);

    $data = app(DashboardService::class)->cashier($cashier);
    expect($data['sales']->toDecimalString())->toBe('45000.00')
        ->and($data['transactions'])->toBe(2)
        ->and($data['drawer']->toDecimalString())->toBe('45000.00')
        ->and($data['recent'])->toHaveCount(1);

    Livewire::test(Dashboard::class)
        ->assertSeeLivewire(CashierStats::class)
        ->assertDontSeeLivewire(SummaryStats::class)
        ->assertActionHidden('new_sales_invoice');

    Livewire::test(CashierRecent::class)->assertSee('Penjualan tunai')->assertSee('jenis=cash', false);
    Livewire::test(CreateSalesInvoice::class, ['prefillKind' => 'cash'])->assertSet('data.kind', 'cash');
});

it('dasbor terbuka lewat URL untuk semua peran', function (CompanyRole $role) {
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($member)->get("/app/{$this->company->slug}")->assertOk();
})->with([CompanyRole::Owner, CompanyRole::Accountant, CompanyRole::Admin, CompanyRole::Cashier]);
