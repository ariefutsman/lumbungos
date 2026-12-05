<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Accounting\Actions\CreateManualJournalAction;
use App\Domain\Accounting\Actions\PostJournalAction;
use App\Domain\Accounting\Actions\SaveOpeningBalancesAction;
use App\Domain\Accounting\Models\Account;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Services\PeriodService;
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
 * - akuntan@lumbungos.test     → Akuntan di "Toko Maju Jaya", semua cabang
 *
 * "Toko Maju Jaya" berisi saldo awal dan beberapa jurnal umum contoh (posted dan draft).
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

            app(AddCompanyMemberAction::class)->execute($owner, [
                'name' => 'Akuntan Toko',
                'email' => 'akuntan@lumbungos.test',
                'password' => self::PASSWORD,
                'role' => CompanyRole::Accountant,
                'branch_ids' => [],
            ]);

            $this->seedJournals($owner, $bandung);
        });
    }

    private function seedJournals(User $owner, Branch $bandung): void
    {
        $account = fn (string $code): int => (int) Account::query()->where('code', $code)->value('id');
        $pusat = (int) Branch::query()->where('code', 'PST')->value('id');
        $today = app(PeriodService::class)->today();
        // Tanggal di bulan berjalan yang tidak melewati hari ini.
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();

        app(SaveOpeningBalancesAction::class)->execute($owner, [
            'branch_id' => $pusat,
            'date' => FiscalYear::query()->orderBy('starts_on')->value('starts_on')->toDateString(),
            'lines' => [
                ['account_id' => $account('1-1101'), 'debit' => '15000000', 'credit' => null],
                ['account_id' => $account('1-1201'), 'debit' => '85000000', 'credit' => null],
                ['account_id' => $account('1-2100'), 'debit' => '24000000', 'credit' => null],
                ['account_id' => $account('2-1800'), 'debit' => null, 'credit' => '9000000'],
                ['account_id' => $account('3-1000'), 'debit' => null, 'credit' => '100000000'],
            ],
        ]);

        $journals = [
            [$pusat, 1, 'Bayar sewa toko bulan ini', [['6-2000', '4500000', null], ['1-1201', null, '4500000']], true],
            [$pusat, 2, 'Setor kas besar ke bank', [['1-1201', '5000000', null], ['1-1101', null, '5000000']], true],
            [$bandung->id, 3, 'Modal kerja cabang Bandung', [['1-1101', '10000000', null], ['3-1000', null, '10000000']], true],
            [$bandung->id, 4, 'Bayar listrik & internet cabang', [['6-3000', '1250000', null], ['1-1101', null, '1250000']], true],
            [$pusat, 5, 'Gaji karyawan (menunggu persetujuan)', [['6-1000', '12000000', null], ['1-1201', null, '12000000']], false],
        ];

        foreach ($journals as [$branchId, $date, $description, $lines, $post]) {
            $journal = app(CreateManualJournalAction::class)->execute($owner, [
                'date' => $day($date),
                'branch_id' => $branchId,
                'description' => $description,
                'lines' => array_map(fn (array $line): array => [
                    'account_id' => $account($line[0]),
                    'debit' => $line[1],
                    'credit' => $line[2],
                ], $lines),
            ]);

            if ($post) {
                app(PostJournalAction::class)->execute($owner, $journal);
            }
        }
    }
}
