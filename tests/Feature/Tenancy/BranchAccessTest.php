<?php

declare(strict_types=1);

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Warehouses\Pages\ListWarehouses;
use Livewire\Livewire;

/*
 * AC Fase 1: kasir hanya melihat cabangnya.
 */

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);

    [$this->pusat, $this->bandung, $this->bandungWarehouse] = app(CurrentCompany::class)->run($this->company, function () {
        $pusat = Branch::query()->where('code', 'PST')->firstOrFail();
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Cabang Bandung']);
        $warehouse = Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);

        return [$pusat, $bandung, $warehouse];
    });
});

it('membatasi kasir ke cabangnya saja', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);

    app(CurrentCompany::class)->run($this->company, function () use ($cashier) {
        expect(app(BranchAccess::class)->branchIdsFor($cashier))->toBe([$this->bandung->id])
            ->and(Branch::query()->accessibleBy($cashier)->pluck('id')->all())->toBe([$this->bandung->id])
            ->and(Warehouse::query()->accessibleBy($cashier)->pluck('id')->all())->toBe([$this->bandungWarehouse->id])
            ->and(app(BranchAccess::class)->canAccessBranch($cashier, $this->pusat->id))->toBeFalse();
    });
});

it('menolak kasir tanpa cabang', function () {
    $this->addMember($this->company, CompanyRole::Cashier, []);
})->throws(MemberManagementException::class, 'Kasir wajib terikat ke minimal satu cabang.');

it('tidak membuka menu pengaturan cabang untuk kasir', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/cabang")
        ->assertForbidden();

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/gudang")
        ->assertForbidden();
});

it('memberi Owner akses ke semua cabang', function () {
    $owner = $this->ownerOf($this->company);

    app(CurrentCompany::class)->run($this->company, function () use ($owner) {
        expect(app(BranchAccess::class)->branchIdsFor($owner))->toBeNull()
            ->and(Branch::query()->accessibleBy($owner)->count())->toBe(2);
    });
});

it('membatasi admin yang diikat ke satu cabang di daftar cabang dan gudang', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin, [$this->bandung->id]);

    $this->actingInCompany($admin, $this->company);

    Livewire::test(ListBranches::class)
        ->assertCanSeeTableRecords([$this->bandung])
        ->assertCanNotSeeTableRecords([$this->pusat]);

    $pusatWarehouse = Warehouse::query()->where('branch_id', $this->pusat->id)->firstOrFail();

    Livewire::test(ListWarehouses::class)
        ->assertCanSeeTableRecords([$this->bandungWarehouse])
        ->assertCanNotSeeTableRecords([$pusatWarehouse]);

    $this->get("/app/{$this->company->slug}/cabang/{$this->pusat->id}/edit")->assertNotFound();
});

it('memberi admin tanpa pembatasan akses ke semua cabang', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);

    app(CurrentCompany::class)->run($this->company, fn () => expect(app(BranchAccess::class)->branchIdsFor($admin))->toBeNull());
});
