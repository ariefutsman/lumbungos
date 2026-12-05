<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Tenancy\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Paket awal (DECISIONS D-016). Harga paket berbayar hanya contoh dan dapat diubah Super Admin di /platform.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => Plan::TRIAL_CODE,
                'name' => 'Uji Coba',
                'description' => 'Masa uji coba 30 hari untuk usaha baru.',
                'price' => '0',
                'duration_days' => 30,
                'is_trial' => true,
                'max_branches' => 1,
                'max_warehouses' => 2,
                'max_users' => 3,
                'sort_order' => 0,
            ],
            [
                'code' => 'dasar',
                'name' => 'Dasar',
                'description' => 'Contoh paket untuk usaha kecil. Harga wajib disesuaikan.',
                'price' => '250000',
                'duration_days' => 30,
                'is_trial' => false,
                'max_branches' => 2,
                'max_warehouses' => 4,
                'max_users' => 5,
                'sort_order' => 10,
            ],
            [
                'code' => 'bisnis',
                'name' => 'Bisnis',
                'description' => 'Contoh paket untuk usaha multi-cabang. Harga wajib disesuaikan.',
                'price' => '750000',
                'duration_days' => 30,
                'is_trial' => false,
                'max_branches' => 10,
                'max_warehouses' => 20,
                'max_users' => 25,
                'sort_order' => 20,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::withTrashed()->updateOrCreate(['code' => $plan['code']], $plan + ['is_active' => true]);
        }
    }
}
