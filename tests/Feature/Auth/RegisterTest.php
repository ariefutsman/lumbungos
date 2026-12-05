<?php

declare(strict_types=1);

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\Tenancy\RegisterCompany;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('menampilkan halaman "Daftarkan usaha Anda"', function () {
    $this->get('/app/register')
        ->assertOk()
        ->assertSee('Daftarkan usaha Anda')
        ->assertSee('Nama usaha');
});

it('mendaftarkan user dan usaha sekaligus, lalu menjalankan onboarding', function () {
    Livewire::test(Register::class)
        ->fillForm([
            'company_name' => 'Toko Sumber Rejeki',
            'name' => 'Budi Santoso',
            'email' => 'budi@sumberrejeki.com',
            'password' => 'rahasia123',
            'passwordConfirmation' => 'rahasia123',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'budi@sumberrejeki.com')->firstOrFail();
    $company = Company::query()->where('name', 'Toko Sumber Rejeki')->firstOrFail();

    $this->assertAuthenticatedAs($user);

    expect($company->slug)->toBe('toko-sumber-rejeki')
        ->and($user->roleIn($company))->toBe(CompanyRole::Owner)
        ->and($user->canAccessTenant($company))->toBeTrue()
        ->and($company->subscriptions()->first()->status)->toBe(SubscriptionStatus::Trial);

    app(CurrentCompany::class)->run($company, function () {
        $branch = Branch::query()->sole();
        $warehouse = Warehouse::query()->sole();

        expect($branch->only(['code', 'name']))->toBe(['code' => 'PST', 'name' => 'Pusat'])
            ->and($warehouse->only(['code', 'name', 'branch_id']))->toBe(['code' => 'UTAMA', 'name' => 'Gudang Utama', 'branch_id' => $branch->id]);
    });
});

it('menolak email yang sudah terdaftar', function () {
    User::factory()->create(['email' => 'ada@usaha.com']);

    Livewire::test(Register::class)
        ->fillForm([
            'company_name' => 'Usaha Baru',
            'name' => 'Seseorang',
            'email' => 'ada@usaha.com',
            'password' => 'rahasia123',
            'passwordConfirmation' => 'rahasia123',
        ])
        ->call('register')
        ->assertHasFormErrors(['email' => 'unique']);

    expect(Company::query()->where('name', 'Usaha Baru')->exists())->toBeFalse();
});

it('membuat slug unik untuk nama usaha yang sama', function () {
    $first = $this->createCompany(attributes: ['name' => 'Toko Berkah']);
    $second = $this->createCompany(attributes: ['name' => 'Toko Berkah']);

    expect($first->slug)->toBe('toko-berkah')
        ->and($second->slug)->toBe('toko-berkah-2');
});

it('mengizinkan user terdaftar menambah perusahaan lain', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);

    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    Livewire::test(RegisterCompany::class)
        ->fillForm(['name' => 'Cabang Usaha Kedua'])
        ->call('register')
        ->assertHasNoFormErrors();

    $second = Company::query()->where('name', 'Cabang Usaha Kedua')->firstOrFail();

    expect($owner->roleIn($second))->toBe(CompanyRole::Owner)
        ->and($owner->companies()->count())->toBe(2);
});
