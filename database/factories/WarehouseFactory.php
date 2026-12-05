<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('G??#')),
            'name' => 'Gudang '.fake()->city(),
            'is_active' => true,
        ];
    }
}
