<?php

declare(strict_types=1);

use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use Carbon\CarbonImmutable;

/*
 * PRD 5: hak akses menu persediaan per peran, plus pembatasan cabang gudang.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->adjustment, $this->opening] = app(CurrentCompany::class)->run($this->company, function () {
        $this->actingAs($this->owner);
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
        Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);
        $product = $this->stockProduct();
        $adjustment = $this->stockIn($product, '2026-12-01', '5', '1000');
        $opening = app(SaveStockAdjustmentAction::class)->execute($this->owner, [
            'kind' => 'opening',
            'date' => '2026-12-01',
            'warehouse_id' => $this->warehouseId(),
            'lines' => [['product_id' => $product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => '1', 'unit_cost' => '10']],
        ]);

        return [$bandung, $adjustment, $opening];
    });

    app(CurrentCompany::class)->forget();
});

dataset('halaman persediaan', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'saldo-stok' => ['saldo-stok', [200, 200, 200, 403]],
    'kartu-stok' => ['kartu-stok', [200, 200, 200, 403]],
    'penyesuaian-stok' => ['penyesuaian-stok', [200, 200, 200, 403]],
    'penyesuaian-stok/create' => ['penyesuaian-stok/create', [200, 200, 200, 403]],
    'transfer-stok/create' => ['transfer-stok/create', [200, 200, 200, 403]],
    'stok-opname/create' => ['stok-opname/create', [200, 200, 200, 403]],
    'saldo-awal-stok' => ['saldo-awal-stok', [200, 403, 200, 403]],
    'saldo-awal-stok/create' => ['saldo-awal-stok/create', [200, 403, 200, 403]],
    'pengaturan-persediaan' => ['pengaturan-persediaan', [200, 200, 403, 403]],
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
})->with('halaman persediaan')->with('peran');

it('membuka dokumen posted tetapi menolak halaman ubahnya', function () {
    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/penyesuaian-stok/{$this->adjustment->id}")
        ->assertOk()
        ->assertSee('ADJ/PST/2026/12/00001')
        ->assertSee('Rp 5.000');

    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/penyesuaian-stok/{$this->adjustment->id}/edit")
        ->assertForbidden();
});

it('menyembunyikan saldo awal stok dari admin walau lewat URL', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);
    app(CurrentCompany::class)->forget();

    $this->actingAs($admin)
        ->get("/app/{$this->company->slug}/saldo-awal-stok/{$this->opening->id}")
        ->assertForbidden();
});

it('menyembunyikan dokumen gudang cabang lain dari akuntan yang dibatasi cabang', function () {
    $accountant = $this->addMember($this->company, CompanyRole::Accountant, [$this->bandung->id]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($accountant)
        ->get("/app/{$this->company->slug}/penyesuaian-stok/{$this->adjustment->id}")
        ->assertNotFound();
});

it('menolak dokumen perusahaan lain', function () {
    $other = $this->createCompany();

    $this->actingAs($this->ownerOf($other))
        ->get("/app/{$other->slug}/penyesuaian-stok/{$this->adjustment->id}")
        ->assertNotFound();
});

it('menolak posting persediaan dalam mode baca-saja lewat policy', function () {
    $this->company->subscriptions()->update(['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('post', $this->opening))->toBeFalse()
        ->and($this->owner->can('view', $this->opening))->toBeTrue();
});
