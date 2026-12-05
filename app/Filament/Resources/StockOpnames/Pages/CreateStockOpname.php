<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames\Pages;

use App\Domain\Inventory\Actions\SaveStockOpnameAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockOpname extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockOpnameResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveStockOpnameAction::class)->execute($user, $data));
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
