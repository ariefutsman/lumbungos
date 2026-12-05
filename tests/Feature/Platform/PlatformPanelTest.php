<?php

declare(strict_types=1);

use App\Domain\Tenancy\Models\Plan;
use App\Filament\Platform\Resources\Companies\Pages\ListCompanies;
use App\Filament\Platform\Resources\Plans\Pages\CreatePlan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

beforeEach(function () {
    $this->superAdmin = User::factory()->create();
    $this->superAdmin->forceFill(['is_super_admin' => true])->save();
});

it('hanya bisa dibuka Super Admin', function () {
    $this->actingAs($this->superAdmin)->get('/platform/companies')->assertOk();

    $owner = $this->ownerOf($this->createCompany());
    $this->actingAs($owner)->get('/platform/companies')->assertForbidden();
});

it('menampilkan semua perusahaan lintas tenant', function () {
    $a = $this->createCompany(attributes: ['name' => 'Usaha Alfa']);
    $b = $this->createCompany(attributes: ['name' => 'Usaha Beta']);

    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListCompanies::class)
        ->assertCanSeeTableRecords([$a, $b]);
});

it('menangguhkan perusahaan dengan alasan', function () {
    $company = $this->createCompany();

    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListCompanies::class)
        ->callTableAction('suspend', $company, ['reason' => 'Tunggakan 2 bulan'])
        ->assertHasNoTableActionErrors();

    expect($company->fresh())
        ->is_active->toBeFalse()
        ->suspended_reason->toBe('Tunggakan 2 bulan');
});

it('mencatat langganan dari daftar perusahaan', function () {
    $company = $this->createCompany();

    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListCompanies::class)
        ->callTableAction('recordSubscription', $company, [
            'plan_id' => Plan::query()->where('code', 'bisnis')->value('id'),
            'payment_reference' => 'TRF-2026-12',
        ])
        ->assertHasNoTableActionErrors();

    expect($company->subscriptions()->where('payment_reference', 'TRF-2026-12')->exists())->toBeTrue();
});

it('membuat paket baru dengan harga desimal', function () {
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(CreatePlan::class)
        ->fillForm([
            'code' => 'premium',
            'name' => 'Premium',
            'price' => '1250000.50',
            'duration_days' => 30,
            'max_branches' => null,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $plan = Plan::query()->where('code', 'premium')->firstOrFail();

    expect($plan->price->toDecimalString())->toBe('1250000.50')
        ->and($plan->max_branches)->toBeNull();
});

it('menjadikan user Super Admin lewat perintah artisan', function () {
    Artisan::call('lumbungos:make-super-admin', [
        'email' => 'pemilik@lumbungos.test',
        '--name' => 'Pemilik',
        '--password' => 'rahasia123',
    ]);

    expect(User::query()->where('email', 'pemilik@lumbungos.test')->value('is_super_admin'))->toBeTrue();
});

it('tidak mengizinkan Super Admin membuka perusahaan tanpa keanggotaan', function () {
    $company = $this->createCompany();

    $this->actingAs($this->superAdmin)
        ->get("/app/{$company->slug}")
        ->assertNotFound();
});

it('tidak mengubah status Super Admin lewat mass assignment', function () {
    $user = User::query()->create(['name' => 'X', 'email' => 'x@usaha.com', 'password' => 'rahasia123', 'is_super_admin' => true]);

    expect($user->fresh()->is_super_admin)->toBeFalse();
});
