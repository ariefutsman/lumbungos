<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya membuat baris perusahaan. Untuk perusahaan lengkap (cabang, Owner, langganan) pakai CreateCompanyAction.
 *
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'email' => fake()->unique()->companyEmail(),
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ];
    }

    public function suspended(string $reason = 'Tunggakan pembayaran'): static
    {
        return $this->state(fn (): array => ['is_active' => false, 'suspended_reason' => $reason]);
    }
}
