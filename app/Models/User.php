<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Domain\Tenancy\Services\CurrentCompany;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasDefaultTenant;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_super_admin
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasDefaultTenant, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use InteractsWithAppAuthentication;
    use InteractsWithAppAuthenticationRecovery;
    use Notifiable;

    /**
     * `is_super_admin` sengaja tidak fillable: hanya lewat perintah `lumbungos:make-super-admin`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Panel `app`: semua user (perusahaan dibatasi lewat tenancy). Panel `platform`: hanya Super Admin.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'platform' => $this->isSuperAdmin(),
            'app' => true,
            default => false,
        };
    }

    /**
     * Perusahaan tempat user menjadi anggota aktif.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot(['is_active'])
            ->wherePivot('is_active', true)
            ->withTimestamps();
    }

    /**
     * Cabang yang ditetapkan untuk user di perusahaan aktif (global scope Branch berlaku).
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function assignedBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)
            ->withPivot(['company_id'])
            ->withTimestamps();
    }

    /**
     * @return Collection<int, Company>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->companies()->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Company
            && $this->companies()->whereKey($tenant->getKey())->exists();
    }

    public function getDefaultTenant(Panel $panel): ?Model
    {
        return $this->companies()->orderBy('name')->first();
    }

    /**
     * Peran user di perusahaan tertentu (spatie teams, kolom `company_id`).
     */
    public function roleIn(Company $company): ?CompanyRole
    {
        $name = DB::table(config('permission.table_names.model_has_roles'))
            ->join(config('permission.table_names.roles'), 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $this->getMorphClass())
            ->where('model_has_roles.model_id', $this->getKey())
            ->where('model_has_roles.company_id', $company->getKey())
            ->value('roles.name');

        return $name === null ? null : CompanyRole::tryFrom((string) $name);
    }

    public function hasCompanyRole(Company $company, CompanyRole $role): bool
    {
        return $this->roleIn($company) === $role;
    }

    /**
     * Tetapkan satu peran di perusahaan (menggantikan peran sebelumnya di perusahaan itu saja).
     */
    public function assignCompanyRole(Company $company, CompanyRole $role): void
    {
        app(CurrentCompany::class)->run($company, function () use ($role): void {
            $this->unsetRelation('roles');
            $this->syncRoles([$role->value]);
            $this->unsetRelation('roles');
        });

        app(BranchAccess::class)->flush();
    }
}
