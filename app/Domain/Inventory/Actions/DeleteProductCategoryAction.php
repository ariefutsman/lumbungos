<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Shared\Exceptions\MasterDataException;

/**
 * Kategori yang masih dipakai produk tidak boleh dihapus.
 */
final class DeleteProductCategoryAction
{
    public function execute(ProductCategory $category): void
    {
        if ($reason = $this->blockingReason($category)) {
            throw MasterDataException::make($reason);
        }

        $category->delete();
    }

    public function blockingReason(ProductCategory $category): ?string
    {
        return $category->products()->exists() ? 'category_in_use' : null;
    }
}
