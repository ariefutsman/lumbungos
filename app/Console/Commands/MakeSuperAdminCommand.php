<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class MakeSuperAdminCommand extends Command
{
    protected $signature = 'lumbungos:make-super-admin
        {email : Email Super Admin}
        {--name= : Nama (wajib bila user belum ada)}
        {--password= : Kata sandi (ditanyakan bila tidak diisi dan user belum ada)}';

    protected $description = 'Menjadikan user sebagai Super Admin platform (membuat user bila belum ada).';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $name = (string) ($this->option('name') ?: $this->ask('Nama'));
            $password = (string) ($this->option('password') ?: $this->secret('Kata sandi (minimal 8 karakter)'));

            if (mb_strlen($password) < 8 || blank($name)) {
                $this->error('Nama wajib diisi dan kata sandi minimal 8 karakter.');

                return self::FAILURE;
            }

            $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now()]);
        }

        $user->forceFill(['is_super_admin' => true])->save();

        $this->info("{$user->email} sekarang Super Admin.");

        return self::SUCCESS;
    }
}
