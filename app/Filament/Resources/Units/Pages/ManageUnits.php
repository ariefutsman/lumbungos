<?php

declare(strict_types=1);

namespace App\Filament\Resources\Units\Pages;

use App\Domain\Inventory\Actions\SaveUnitAction;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\DomainAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageUnits extends ManageRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data): Model => DomainAction::run(fn () => app(SaveUnitAction::class)->execute($data))),
        ];
    }
}
