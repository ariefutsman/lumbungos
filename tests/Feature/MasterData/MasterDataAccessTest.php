<?php

declare(strict_types=1);

use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;

/*
 * PRD 5: "Master pelanggan, supplier, produk" (Kasir lihat saja) dan "Pengaturan pajak" (Owner & Akuntan).
 */

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->customer] = app(CurrentCompany::class)->run($this->company, fn () => [
        Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']),
        app(SaveCustomerAction::class)->execute(['code' => 'C-1', 'name' => 'Pelanggan Satu']),
    ]);

    app(CurrentCompany::class)->forget();
});

dataset('halaman master', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'pelanggan' => ['pelanggan', [200, 200, 200, 200]],
    'pelanggan/create' => ['pelanggan/create', [200, 200, 200, 403]],
    'supplier' => ['supplier', [200, 200, 200, 200]],
    'supplier/create' => ['supplier/create', [200, 200, 200, 403]],
    'produk' => ['produk', [200, 200, 200, 200]],
    'produk/create' => ['produk/create', [200, 200, 200, 403]],
    'kategori-produk' => ['kategori-produk', [200, 200, 200, 200]],
    'satuan' => ['satuan', [200, 200, 200, 200]],
    'rekening-kas-bank' => ['rekening-kas-bank', [200, 200, 200, 200]],
    'rekening-kas-bank/create' => ['rekening-kas-bank/create', [200, 403, 200, 403]],
    'tarif-pajak' => ['tarif-pajak', [200, 200, 200, 200]],
    'tarif-pajak/create' => ['tarif-pajak/create', [200, 403, 200, 403]],
    'pengaturan-pajak' => ['pengaturan-pajak', [200, 403, 200, 403]],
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
})->with('halaman master')->with('peran');

it('menolak kasir membuka halaman ubah pelanggan', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/pelanggan/{$this->customer->id}/edit")
        ->assertForbidden();
});

it('menolak membuka pelanggan perusahaan lain lewat URL', function () {
    $other = $this->createCompany();

    $this->actingAs($this->ownerOf($other))
        ->get("/app/{$other->slug}/pelanggan/{$this->customer->id}/edit")
        ->assertNotFound();
});

it('menampilkan data master di daftar', function () {
    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/pelanggan")
        ->assertOk()
        ->assertSee('Pelanggan Satu');

    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/tarif-pajak")
        ->assertOk()
        ->assertSee('PPN12')
        ->assertSee('11/12')
        ->assertSee('PPN default');

    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/rekening-kas-bank")
        ->assertOk()
        ->assertSee('Bank (rekening utama)');
});

it('menolak perubahan master dalam mode baca-saja', function () {
    $this->company->subscriptions()->update(['starts_on' => '2020-01-01', 'ends_on' => '2020-12-31']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('update', $this->customer))->toBeFalse()
        ->and($this->owner->can('view', $this->customer))->toBeTrue();
});
