<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Inventory\Actions\DeleteProductCategoryAction;
use App\Domain\Inventory\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;

class ProductCategoryPolicy extends MasterDataPolicy
{
    protected function deletable(Model $model): bool
    {
        /** @var ProductCategory $model */
        return app(DeleteProductCategoryAction::class)->blockingReason($model) === null;
    }
}
