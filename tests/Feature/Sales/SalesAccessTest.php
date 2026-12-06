<?php

declare(strict_types=1);

use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use Carbon\CarbonImmutable;

/*
 * PRD 5: hak akses menu penjualan per peran, pembatasan cabang kasir, dan skenario 15.9 (isolasi tenant).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->invoice, $this->opening, $this->customerModel] = app(CurrentCompany::class)->run($this->company, function () {
        $this->actingAs($this->owner);
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
        Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);
        $customer = $this->customer();
        $service = $this->serviceProduct();
        $invoice = $this->invoice($customer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '125000']]]);
        $opening = app(SaveSalesInvoiceAction::class)->execute($this->owner, [
            'kind' => 'opening', 'date' => '2026-12-01', 'customer_id' => $customer->id, 'branch_id' => $this->branchId(), 'opening_amount' => '50000',
        ]);

        return [$bandung, $invoice, $opening, $customer];
    });

    app(CurrentCompany::class)->forget();
});

dataset('halaman penjualan', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'faktur-penjualan' => ['faktur-penjualan', [200, 200, 200, 200]],
    'faktur-penjualan/create' => ['faktur-penjualan/create', [200, 200, 200, 200]],
    'penerimaan-pembayaran/create' => ['penerimaan-pembayaran/create', [200, 200, 200, 200]],
    'retur-penjualan/create' => ['retur-penjualan/create', [200, 200, 200, 200]],
    'kartu-piutang' => ['kartu-piutang', [200, 200, 200, 200]],
    'umur-piutang' => ['umur-piutang', [200, 200, 200, 200]],
    'saldo-awal-piutang' => ['saldo-awal-piutang', [200, 403, 200, 403]],
    'saldo-awal-piutang/create' => ['saldo-awal-piutang/create', [200, 403, 200, 403]],
    'pengaturan-penjualan' => ['pengaturan-penjualan', [200, 200, 403, 403]],
]);

dataset('peran', ['owner' => 0, 'admin' => 1, 'akuntan' => 2, 'kasir' => 3]);

it('mengikuti matriks hak akses PRD 5', function (string $path, array $expected, int $role) {
    $user = match ($role) {
        0 => $this->owner,
        1 => $this->addMember($this->company, CompanyRole::Admin),
        2 => $this->addMember($this->company, CompanyRole::Accountant),
        3 => $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]),
    };
    app(CurrentCompany::class)->forget();

    $this->actingAs($user)
        ->get("/app/{$this->company->slug}/{$path}")
        ->assertStatus($expected[$role]);
})->with('halaman penjualan')->with('peran');

it('menampilkan faktur posted, kartu piutang, dan umur piutang', function () {
    $base = "/app/{$this->company->slug}";

    $this->actingAs($this->owner)->get("{$base}/faktur-penjualan/{$this->invoice->id}")
        ->assertOk()
        ->assertSee('INV/PST/2026/12/00001')
        ->assertSee('Rp 125.000');

    $this->actingAs($this->owner)->get("{$base}/faktur-penjualan/{$this->invoice->id}/edit")->assertForbidden();

    $this->actingAs($this->owner)->get("{$base}/kartu-piutang?customer={$this->customerModel->id}")
        ->assertOk()
        ->assertSee('INV/PST/2026/12/00001');

    $this->actingAs($this->owner)->get("{$base}/umur-piutang")
        ->assertOk()
        ->assertSee($this->customerModel->name)
        ->assertSee('Rp 125.000');
});

it('kasir hanya melihat dokumen cabangnya', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/faktur-penjualan/{$this->invoice->id}")
        ->assertNotFound();

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/umur-piutang")
        ->assertOk()
        ->assertDontSee('Rp 125.000');
});

it('menyembunyikan saldo awal piutang dari admin walau lewat URL', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);
    app(CurrentCompany::class)->forget();

    $this->actingAs($admin)
        ->get("/app/{$this->company->slug}/saldo-awal-piutang/{$this->opening->id}")
        ->assertForbidden();
});

it('skenario 15.9: user perusahaan lain tidak bisa membuka faktur', function () {
    $other = $this->createCompany();
    $outsider = $this->ownerOf($other);

    $this->actingAs($outsider)
        ->get("/app/{$other->slug}/faktur-penjualan/{$this->invoice->id}")
        ->assertNotFound();

    $this->actingAs($outsider)
        ->get("/app/{$this->company->slug}/faktur-penjualan/{$this->invoice->id}")
        ->assertNotFound();
});

it('menolak posting penjualan dalam mode baca-saja lewat policy', function () {
    $this->company->subscriptions()->update(['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('post', $this->opening))->toBeFalse()
        ->and($this->owner->can('view', $this->invoice))->toBeTrue();
});
