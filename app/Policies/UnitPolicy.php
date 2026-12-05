<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Inventory\Actions\DeleteUnitAction;
use App\Domain\Inventory\Models\Unit;
use Illuminate\Database\Eloquent\Model;

class UnitPolicy extends MasterDataPolicy
{
    protected function deletable(Model $model): bool
    {
        /** @var Unit $model */
        return app(DeleteUnitAction::class)->blockingReason($model) === null;
    }
}
