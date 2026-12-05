<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\Unit;
use App\Domain\Shared\Support\MasterCode;
use Illuminate\Support\Facades\DB;

final class SaveUnitAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Unit $unit = null): Unit
    {
        return DB::transaction(function () use ($data, $unit): Unit {
            $unit ??= new Unit;

            $unit->fill([
                'code' => MasterCode::unique(Unit::class, $data['code'] ?? null, $unit),
                'name' => MasterCode::required($data['name'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            return $unit;
        });
    }
}
