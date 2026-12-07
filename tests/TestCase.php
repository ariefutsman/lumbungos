<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Domain\Tenancy\Actions\CreateCompanyAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Concerns\InteractsWithBank;
use Tests\Concerns\InteractsWithCash;
use Tests\Concerns\InteractsWithImport;
use Tests\Concerns\InteractsWithInventory;
use Tests\Concerns\InteractsWithPeriods;
use Tests\Concerns\InteractsWithPurchasing;
use Tests\Concerns\InteractsWithSales;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithBank;
    use InteractsWithCash;
    use InteractsWithImport;
    use InteractsWithInventory;
    use InteractsWithPeriods;
    use InteractsWithPurchasing;
    use InteractsWithSales;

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

    /**
     * Jadikan perusahaan konteks aktif untuk test service/model (tanpa HTTP).
     */
    protected function inCompany(Company $company): static
    {
        app(CurrentCompany::class)->set($company);

        return $this;
    }

    protected function accountId(string $code): int
    {
        return (int) Account::query()->where('code', $code)->valueOrFail('id');
    }

    protected function branchId(string $code = 'PST'): int
    {
        return (int) Branch::query()->where('code', $code)->valueOrFail('id');
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $lines  [kode akun, debit, kredit]
     */
    protected function journalEntry(string $date, array $lines, ?int $branchId = null, JournalOrigin $origin = JournalOrigin::Manual, string $description = 'Jurnal uji'): JournalEntry
    {
        return new JournalEntry(
            date: CarbonImmutable::parse($date),
            branchId: $branchId ?? $this->branchId(),
            description: $description,
            origin: $origin,
            lines: array_map(fn (array $line): JournalLineData => new JournalLineData(
                $this->accountId($line[0]),
                Money::of($line[1]),
                Money::of($line[2]),
            ), $lines),
        );
    }

    /**
     * Buat dan posting jurnal di perusahaan aktif.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     */
    protected function postJournal(string $date, array $lines, ?int $branchId = null): Journal
    {
        return app(JournalService::class)->record($this->journalEntry($date, $lines, $branchId));
    }
}
