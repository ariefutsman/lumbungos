<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * User demo untuk pengembangan lokal (Fase 0). Tidak dijalankan di produksi.
 */
class DemoUserSeeder extends Seeder
{
    public const EMAIL = 'admin@lumbungos.test';

    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'Admin LumbungOS',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );
    }
}
