<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Domain\Tenancy\Actions\CreateCompanyAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo lokal (bukan produksi). Semua kata sandi: "password".
 *
 * - superadmin@lumbungos.test  → panel /platform
 * - admin@lumbungos.test       → Owner di 2 perusahaan (memunculkan halaman pilih perusahaan)
 * - kasir@lumbungos.test       → Kasir di "Toko Maju Jaya", hanya cabang Bandung
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(): void
    {
        $superAdmin = User::query()->updateOrCreate(
            ['email' => 'superadmin@lumbungos.test'],
            ['name' => 'Super Admin', 'password' => self::PASSWORD, 'email_verified_at' => now()],
        );
        $superAdmin->forceFill(['is_super_admin' => true])->save();

        $owner = User::query()->updateOrCreate(
            ['email' => 'admin@lumbungos.test'],
            ['name' => 'Admin LumbungOS', 'password' => self::PASSWORD, 'email_verified_at' => now()],
        );

        if (Company::query()->where('slug', 'toko-maju-jaya')->exists()) {
            return;
        }

        $createCompany = app(CreateCompanyAction::class);

        $toko = $createCompany->execute($owner, ['name' => 'Toko Maju Jaya', 'address' => 'Jl. Merdeka No. 10, Jakarta']);
        $createCompany->execute($owner, ['name' => 'CV Sentosa Abadi', 'address' => 'Jl. Pahlawan No. 5, Surabaya']);

        // Toko Maju Jaya memakai paket Bisnis agar bisa punya lebih dari satu cabang.
        $toko->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);

        app(CurrentCompany::class)->run($toko, function () use ($owner): void {
            $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Cabang Bandung', 'address' => 'Jl. Asia Afrika No. 8, Bandung']);
            Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);

            app(AddCompanyMemberAction::class)->execute($owner, [
                'name' => 'Kasir Bandung',
                'email' => 'kasir@lumbungos.test',
                'password' => self::PASSWORD,
                'role' => CompanyRole::Cashier,
                'branch_ids' => [$bandung->id],
            ]);
        });
    }
}
