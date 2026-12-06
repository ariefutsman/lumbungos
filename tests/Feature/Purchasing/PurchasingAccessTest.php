<?php

declare(strict_types=1);

use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use Carbon\CarbonImmutable;

/*
 * PRD 5: hak akses menu pembelian per peran (kasir tanpa akses), pembatasan cabang, dan skenario 15.9 (isolasi tenant).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->bill, $this->opening, $this->vendor] = app(CurrentCompany::class)->run($this->company, function () {
        $this->actingAs($this->owner);
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
        Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);
        $vendor = $this->supplier();
        $service = $this->serviceProduct();
        $bill = $this->bill($vendor, ['reference' => 'SUP-INV-9', 'lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '125000']]]);
        $opening = app(SavePurchaseInvoiceAction::class)->execute($this->owner, [
            'kind' => 'opening', 'date' => '2026-12-01', 'supplier_id' => $vendor->id, 'branch_id' => $this->branchId(), 'opening_amount' => '50000',
        ]);

        return [$bandung, $bill, $opening, $vendor];
    });

    app(CurrentCompany::class)->forget();
});

dataset('halaman pembelian', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'faktur-pembelian' => ['faktur-pembelian', [200, 200, 200, 403]],
    'faktur-pembelian/create' => ['faktur-pembelian/create', [200, 200, 200, 403]],
    'pembayaran-supplier/create' => ['pembayaran-supplier/create', [200, 200, 200, 403]],
    'retur-pembelian/create' => ['retur-pembelian/create', [200, 200, 200, 403]],
    'kartu-utang' => ['kartu-utang', [200, 200, 200, 403]],
    'umur-utang' => ['umur-utang', [200, 200, 200, 403]],
    'saldo-awal-utang' => ['saldo-awal-utang', [200, 403, 200, 403]],
    'saldo-awal-utang/create' => ['saldo-awal-utang/create', [200, 403, 200, 403]],
]);

dataset('peran pembelian', ['owner' => 0, 'admin' => 1, 'akuntan' => 2, 'kasir' => 3]);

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
})->with('halaman pembelian')->with('peran pembelian');

it('menampilkan faktur posted, kartu utang, dan umur utang', function () {
    $base = "/app/{$this->company->slug}";

    $this->actingAs($this->owner)->get("{$base}/faktur-pembelian/{$this->bill->id}")
        ->assertOk()
        ->assertSee('BILL/PST/2026/12/00001')
        ->assertSee('SUP-INV-9')
        ->assertSee('Rp 125.000');

    $this->actingAs($this->owner)->get("{$base}/faktur-pembelian/{$this->bill->id}/edit")->assertForbidden();

    $this->actingAs($this->owner)->get("{$base}/kartu-utang?supplier={$this->vendor->id}")
        ->assertOk()
        ->assertSee('BILL/PST/2026/12/00001');

    $this->actingAs($this->owner)->get("{$base}/umur-utang")
        ->assertOk()
        ->assertSee($this->vendor->name)
        ->assertSee('Rp 125.000');
});

it('membatasi dokumen pembelian ke cabang yang bisa diakses', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin, [$this->bandung->id]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($admin)
        ->get("/app/{$this->company->slug}/faktur-pembelian/{$this->bill->id}")
        ->assertNotFound();
});

it('menyembunyikan saldo awal utang dari admin walau lewat URL', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);
    app(CurrentCompany::class)->forget();

    $this->actingAs($admin)
        ->get("/app/{$this->company->slug}/saldo-awal-utang/{$this->opening->id}")
        ->assertForbidden();
});

it('skenario 15.9: user perusahaan lain tidak bisa membuka faktur pembelian', function () {
    $other = $this->createCompany();
    $outsider = $this->ownerOf($other);

    $this->actingAs($outsider)
        ->get("/app/{$other->slug}/faktur-pembelian/{$this->bill->id}")
        ->assertNotFound();

    $this->actingAs($outsider)
        ->get("/app/{$this->company->slug}/faktur-pembelian/{$this->bill->id}")
        ->assertNotFound();
});

it('menolak posting pembelian dalam mode baca-saja lewat policy', function () {
    $this->company->subscriptions()->update(['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('post', $this->opening))->toBeFalse()
        ->and($this->owner->can('view', $this->bill))->toBeTrue();
});
