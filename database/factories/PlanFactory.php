<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->slug(2),
            'name' => 'Paket '.fake()->word(),
            'price' => '100000',
            'duration_days' => 30,
            'is_trial' => false,
            'max_branches' => null,
            'max_warehouses' => null,
            'max_users' => null,
            'is_active' => true,
        ];
    }
}
