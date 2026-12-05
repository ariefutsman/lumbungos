<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockTransfer extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockTransferResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveStockTransferAction::class)->execute($user, $data));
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
