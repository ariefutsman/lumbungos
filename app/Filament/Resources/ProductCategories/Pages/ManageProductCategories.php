<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProductCategories\Pages;

use App\Domain\Inventory\Actions\SaveProductCategoryAction;
use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Filament\Support\DomainAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageProductCategories extends ManageRecords
{
    protected static string $resource = ProductCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data): Model => DomainAction::run(fn () => app(SaveProductCategoryAction::class)->execute($data))),
        ];
    }
}
