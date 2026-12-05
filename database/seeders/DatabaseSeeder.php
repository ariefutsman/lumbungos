<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Data referensi: aman di semua lingkungan.
        $this->call(ReferenceDataSeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $this->call(DemoSeeder::class);
    }
}
