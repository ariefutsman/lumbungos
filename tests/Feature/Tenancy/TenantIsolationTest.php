<?php

declare(strict_types=1);

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Exceptions\CompanyOwnershipViolation;
use App\Domain\Tenancy\Exceptions\MissingCompanyContext;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use Livewire\Livewire;

/*
 * AC Fase 1: user perusahaan A tidak bisa mengakses data perusahaan B, baik lewat URL langsung maupun query.
 * PRD 15 skenario 9: user A mencoba membuka data perusahaan B → 403/404.
 */

beforeEach(function () {
    $this->companyA = $this->createCompany(attributes: ['name' => 'Perusahaan A']);
    $this->companyB = $this->createCompany(attributes: ['name' => 'Perusahaan B']);
    $this->ownerA = $this->ownerOf($this->companyA);

    $this->branchB = app(CurrentCompany::class)->run($this->companyB, fn () => Branch::query()->firstOrFail());
    $this->warehouseB = app(CurrentCompany::class)->run($this->companyB, fn () => Warehouse::query()->firstOrFail());
    $this->memberB = app(CurrentCompany::class)->run($this->companyB, fn () => CompanyMember::query()->firstOrFail());
});

describe('lewat URL langsung', function () {
    it('menolak membuka dasbor perusahaan lain', function () {
        $this->actingAs($this->ownerA)
            ->get("/app/{$this->companyB->slug}")
            ->assertNotFound();
    });

    it('menolak membuka data perusahaan lain lewat URL perusahaan sendiri', function (string $path) {
        $id = match ($path) {
            'cabang' => $this->branchB->id,
            'gudang' => $this->warehouseB->id,
            'pengguna' => $this->memberB->id,
        };

        $this->actingAs($this->ownerA)
            ->get("/app/{$this->companyA->slug}/{$path}/{$id}/edit")
            ->assertNotFound();
    })->with(['cabang', 'gudang', 'pengguna']);

    it('menolak membuka daftar data perusahaan lain', function (string $path) {
        $this->actingAs($this->ownerA)
            ->get("/app/{$this->companyB->slug}/{$path}")
            ->assertNotFound();
    })->with(['cabang', 'gudang', 'pengguna', 'profil']);

    it('tetap bisa membuka data perusahaan sendiri', function () {
        $branchA = app(CurrentCompany::class)->run($this->companyA, fn () => Branch::query()->firstOrFail());

        $this->actingAs($this->ownerA)
            ->get("/app/{$this->companyA->slug}/cabang/{$branchA->id}/edit")
            ->assertOk();
    });

    it('menolak memuat record perusahaan lain di komponen Livewire', function () {
        $this->actingInCompany($this->ownerA, $this->companyA);

        Livewire::test(EditBranch::class, ['record' => $this->branchB->getRouteKey()])
            ->assertNotFound();
    });

    it('tidak menampilkan cabang perusahaan lain di tabel', function () {
        $this->actingInCompany($this->ownerA, $this->companyA);
        $branchA = Branch::query()->firstOrFail();

        Livewire::test(ListBranches::class)
            ->assertCanSeeTableRecords([$branchA])
            ->assertCanNotSeeTableRecords([$this->branchB]);
    });
});

describe('lewat query', function () {
    it('hanya mengembalikan data perusahaan aktif', function () {
        app(CurrentCompany::class)->run($this->companyA, function () {
            expect(Branch::query()->pluck('company_id')->unique()->all())->toBe([$this->companyA->id])
                ->and(Branch::query()->find($this->branchB->id))->toBeNull()
                ->and(Warehouse::query()->find($this->warehouseB->id))->toBeNull()
                ->and(CompanyMember::query()->find($this->memberB->id))->toBeNull()
                ->and(Branch::query()->whereKey($this->branchB->id)->exists())->toBeFalse();
        });
    });

    it('tidak mengembalikan apa pun tanpa konteks perusahaan (gagal-tertutup)', function () {
        app(CurrentCompany::class)->forget();

        expect(Branch::query()->count())->toBe(0)
            ->and(Warehouse::query()->count())->toBe(0)
            ->and(CompanyMember::query()->count())->toBe(0)
            ->and(Branch::withoutCompanyScope()->count())->toBe(2);
    });

    it('mengisi company_id otomatis dari perusahaan aktif', function () {
        $branch = app(CurrentCompany::class)->run($this->companyA, fn () => Branch::query()->create(['code' => 'X1', 'name' => 'Cabang X']));

        expect($branch->company_id)->toBe($this->companyA->id);
    });

    it('menolak membuat data dengan company_id perusahaan lain', function () {
        app(CurrentCompany::class)->run($this->companyA, fn () => Branch::query()->create([
            'company_id' => $this->companyB->id,
            'code' => 'X2',
            'name' => 'Cabang Titipan',
        ]));
    })->throws(CompanyOwnershipViolation::class);

    it('menolak memindahkan data ke perusahaan lain', function () {
        app(CurrentCompany::class)->run($this->companyB, function () {
            $this->branchB->company_id = $this->companyA->id;
            $this->branchB->save();
        });
    })->throws(CompanyOwnershipViolation::class);

    it('menolak membuat data tanpa konteks perusahaan', function () {
        app(CurrentCompany::class)->forget();

        Branch::query()->create(['code' => 'X3', 'name' => 'Tanpa Perusahaan']);
    })->throws(MissingCompanyContext::class);

    it('memisahkan peran per perusahaan', function () {
        $user = $this->addMember($this->companyA, CompanyRole::Admin);
        $this->addMember($this->companyB, CompanyRole::Cashier, [$this->branchB->id], $user);

        expect($user->roleIn($this->companyA))->toBe(CompanyRole::Admin)
            ->and($user->roleIn($this->companyB))->toBe(CompanyRole::Cashier);

        app(CurrentCompany::class)->run($this->companyA, fn () => expect($user->fresh()->can('branch.manage'))->toBeTrue());
        app(CurrentCompany::class)->run($this->companyB, fn () => expect($user->fresh()->can('branch.manage'))->toBeFalse());
    });
});
