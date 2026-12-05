<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\AccountChoice;
use App\Domain\Shared\Support\MasterCode;
use Illuminate\Support\Facades\DB;

final class SaveProductCategoryAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?ProductCategory $category = null): ProductCategory
    {
        return DB::transaction(function () use ($data, $category): ProductCategory {
            $category ??= new ProductCategory;
            $name = MasterCode::required($data['name'] ?? null);

            $duplicate = ProductCategory::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($category->exists, fn ($query) => $query->whereKeyNot($category->getKey()))
                ->exists();

            if ($duplicate) {
                throw MasterDataException::make('category_name_taken', ['name' => $name]);
            }

            $category->fill(['name' => $name, 'description' => MasterCode::text($data['description'] ?? null)]);

            foreach (ProductCategory::ACCOUNT_OVERRIDES as $column) {
                $category->setAttribute($column, AccountChoice::validated($column, $data[$column] ?? null));
            }

            $category->save();

            return $category;
        });
    }
}
