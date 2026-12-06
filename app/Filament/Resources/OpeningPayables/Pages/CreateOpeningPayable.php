<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables\Pages;

use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\OpeningPayables\OpeningPayableResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOpeningPayable extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = OpeningPayableResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SavePurchaseInvoiceAction::class)->execute($user, ['kind' => PurchaseInvoiceKind::Opening->value, ...$data]));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
