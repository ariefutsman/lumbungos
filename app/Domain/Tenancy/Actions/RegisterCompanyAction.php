<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Registrasi usaha baru dari halaman "Daftarkan usaha Anda": user + perusahaan dalam satu transaksi.
 */
final class RegisterCompanyAction
{
    public function __construct(private readonly CreateCompanyAction $createCompany) {}

    /**
     * @param  array{name: string, email: string, password: string, company_name: string}  $data
     */
    public function execute(#[SensitiveParameter] array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
            ]);

            $this->createCompany->execute($user, ['name' => $data['company_name']]);

            return $user;
        });
    }
}
