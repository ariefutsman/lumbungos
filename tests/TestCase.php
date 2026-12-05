<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Domain\Tenancy\Actions\CreateCompanyAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Peran, permission, dan paket tersedia di setiap test yang memakai RefreshDatabase.
     */
    protected bool $seed = true;

    protected string $seeder = ReferenceDataSeeder::class;

    /**
     * Perusahaan lengkap lewat alur resmi (onboarding + Owner + masa uji coba).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function createCompany(?User $owner = null, array $attributes = []): Company
    {
        $owner ??= User::factory()->create();

        $company = app(CreateCompanyAction::class)->execute($owner, [
            'name' => $attributes['name'] ?? fake()->unique()->company(),
            ...$attributes,
        ]);

        app(CurrentCompany::class)->forget();

        return $company->refresh();
    }

    public function ownerOf(Company $company): User
    {
        return User::query()->findOrFail($company->created_by);
    }

    /**
     * @param  list<int>  $branchIds
     */
    protected function addMember(Company $company, CompanyRole $role, array $branchIds = [], ?User $user = null): User
    {
        $owner = $this->ownerOf($company);
        $email = $user?->email ?? fake()->unique()->safeEmail();

        app(CurrentCompany::class)->run($company, fn () => app(AddCompanyMemberAction::class)->execute($owner, [
            'name' => $user?->name ?? fake()->name(),
            'email' => $email,
            'password' => 'rahasia123',
            'role' => $role,
            'branch_ids' => $branchIds,
        ]));

        return User::query()->where('email', $email)->firstOrFail();
    }

    /**
     * Masuk sebagai user dan aktifkan perusahaan sebagai tenant Filament (sama seperti membuka /app/{slug}).
     */
    protected function actingInCompany(User $user, Company $company): static
    {
        $this->actingAs($user);

        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($company);

        return $this;
    }
}
