<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('C??#')),
            'name' => 'Cabang '.fake()->city(),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
