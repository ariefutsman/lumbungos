<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockAdjustment extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockAdjustmentResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var class-string<StockAdjustmentResource> $resource */
        $resource = static::getResource();

        return $this->runDomainAction(fn () => app(SaveStockAdjustmentAction::class)->execute($user, ['kind' => $resource::kind()->value, ...$data]));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('inventory.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
