<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menyinkronkan permission dan 4 peran global (company_id = null) sesuai matriks PRD 5. Aman dijalankan berulang.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        foreach (Permission::values() as $name) {
            PermissionModel::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        PermissionModel::query()->whereNotIn('name', Permission::values())->delete();

        foreach (CompanyRole::cases() as $companyRole) {
            $role = Role::query()->firstOrCreate([
                'name' => $companyRole->value,
                'guard_name' => 'web',
                'company_id' => null,
            ]);

            $role->syncPermissions(array_map(fn (Permission $permission): string => $permission->value, $companyRole->permissions()));
        }

        setPermissionsTeamId($previousTeam);
        $registrar->forgetCachedPermissions();
    }
}
