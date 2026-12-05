<?php

declare(strict_types=1);

use App\Domain\Tenancy\Actions\CreateBranchAction;
use App\Domain\Tenancy\Actions\RecordSubscriptionAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\PlanLimit;
use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Domain\Tenancy\Exceptions\PlanLimitExceeded;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Domain\Tenancy\Services\PlanLimitGuard;
use App\Domain\Tenancy\Services\SubscriptionStatusService;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * PRD 4.1: langganan, mode baca-saja, dan batas paket.
 */

function expireSubscriptions(Company $company): void
{
    $company->subscriptions()->update([
        'starts_on' => now()->subDays(40)->toDateString(),
        'ends_on' => now()->subDays(10)->toDateString(),
    ]);
}

it('memberi perusahaan baru masa uji coba 30 hari', function () {
    $company = $this->createCompany();
    $subscription = app(SubscriptionStatusService::class)->current($company);

    expect($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe(SubscriptionStatus::Trial)
        ->and($subscription->plan->code)->toBe(Plan::TRIAL_CODE)
        ->and($subscription->starts_on->diffInDays($subscription->ends_on) + 1)->toEqual(30)
        ->and(app(CurrentCompany::class)->run($company, fn () => app(CurrentCompany::class)->isReadOnly()))->toBeFalse();
});

it('masuk mode baca-saja bila langganan habis', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);
    expireSubscriptions($company);

    app(CurrentCompany::class)->run($company, function () use ($owner) {
        expect(app(CurrentCompany::class)->isReadOnly())->toBeTrue()
            ->and($owner->can('branch.view'))->toBeTrue()
            ->and($owner->can('branch.manage'))->toBeFalse()
            ->and($owner->can('sales.post'))->toBeFalse()
            ->and($owner->can('viewAny', Branch::class))->toBeTrue()
            ->and($owner->can('create', Branch::class))->toBeFalse()
            ->and($owner->can('update', Branch::query()->firstOrFail()))->toBeFalse();
    });
});

it('tetap bisa masuk dan melihat data saat baca-saja, dengan banner', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);
    expireSubscriptions($company);

    $this->actingAs($owner)
        ->get("/app/{$company->slug}/cabang")
        ->assertOk()
        ->assertSee(__('app.read_only.banner'));

    $this->actingAs($owner)
        ->get("/app/{$company->slug}/cabang/create")
        ->assertForbidden();
});

it('tidak menampilkan banner saat langganan aktif', function () {
    $company = $this->createCompany();

    $this->actingAs($this->ownerOf($company))
        ->get("/app/{$company->slug}/cabang")
        ->assertOk()
        ->assertDontSee(__('app.read_only.banner'));
});

it('menolak cabang melebihi batas paket', function () {
    $company = $this->createCompany();

    app(CurrentCompany::class)->run($company, fn () => app(CreateBranchAction::class)->execute(['code' => 'BDG', 'name' => 'Bandung']));
})->throws(PlanLimitExceeded::class, 'Batas cabang pada paket Uji Coba sudah tercapai (maksimal 1).');

it('menampilkan pesan batas paket di form cabang tanpa menyimpan data', function () {
    $company = $this->createCompany();
    $this->actingInCompany($this->ownerOf($company), $company);

    Livewire::test(CreateBranch::class)
        ->fillForm(['code' => 'bdg', 'name' => 'Cabang Bandung', 'is_active' => true])
        ->call('create')
        ->assertNotified(__('app.errors.plan_limit', ['resource' => 'cabang', 'max' => 1, 'plan' => 'Uji Coba']));

    expect(Branch::query()->count())->toBe(1);
});

it('mengizinkan cabang baru setelah paket ditingkatkan', function () {
    $company = $this->createCompany();
    $company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'dasar')->value('id')]);
    $this->actingInCompany($this->ownerOf($company), $company);

    Livewire::test(CreateBranch::class)
        ->fillForm(['code' => 'bdg', 'name' => 'Cabang Bandung', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Branch::query()->where('code', 'BDG')->exists())->toBeTrue();
});

it('menolak kode cabang ganda di perusahaan yang sama tanpa membedakan huruf besar/kecil', function () {
    $company = $this->createCompany();
    $company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'dasar')->value('id')]);
    $this->actingInCompany($this->ownerOf($company), $company);

    Livewire::test(CreateBranch::class)
        ->fillForm(['code' => 'pst', 'name' => 'Pusat Kedua', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['code']);

    expect(Branch::query()->count())->toBe(1);
});

it('menghitung batas pengguna dari anggota aktif', function () {
    $company = $this->createCompany();
    $branchId = app(CurrentCompany::class)->run($company, fn () => Branch::query()->value('id'));

    $this->addMember($company, CompanyRole::Admin);
    $this->addMember($company, CompanyRole::Cashier, [$branchId]);

    expect(app(PlanLimitGuard::class)->count($company, PlanLimit::Users))->toBe(3);

    $this->addMember($company, CompanyRole::Accountant);
})->throws(PlanLimitExceeded::class);

it('memperpanjang langganan mulai sehari setelah langganan terakhir berakhir', function () {
    $company = $this->createCompany();
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true])->save();
    $latestEnd = app(SubscriptionStatusService::class)->latest($company)->ends_on;

    $subscription = app(RecordSubscriptionAction::class)->execute($superAdmin, $company, [
        'plan_id' => Plan::query()->where('code', 'dasar')->value('id'),
        'payment_reference' => 'TRF-001',
    ]);

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($subscription->starts_on->toDateString())->toBe($latestEnd->addDay()->toDateString())
        ->and($subscription->ends_on->toDateString())->toBe($latestEnd->addDays(30)->toDateString())
        ->and($subscription->price->toDecimalString())->toBe('250000.00');
});

it('mengaktifkan kembali perusahaan yang langganannya habis setelah langganan dicatat', function () {
    $company = $this->createCompany();
    expireSubscriptions($company);
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true])->save();

    $subscription = app(RecordSubscriptionAction::class)->execute($superAdmin, $company, [
        'plan_id' => Plan::query()->where('code', 'dasar')->value('id'),
    ]);

    expect($subscription->starts_on->toDateString())->toBe(CarbonImmutable::now('Asia/Jakarta')->toDateString())
        ->and(app(SubscriptionStatusService::class)->hasActiveSubscription($company))->toBeTrue();
});

it('hanya Super Admin yang boleh mencatat langganan', function () {
    $company = $this->createCompany();

    app(RecordSubscriptionAction::class)->execute($this->ownerOf($company), $company, [
        'plan_id' => Plan::query()->where('code', 'dasar')->value('id'),
    ]);
})->throws(InvalidArgumentException::class);
