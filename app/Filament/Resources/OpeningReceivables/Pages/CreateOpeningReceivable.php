<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningReceivables\Pages;

use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOpeningReceivable extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = OpeningReceivableResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveSalesInvoiceAction::class)->execute($user, ['kind' => SalesInvoiceKind::Opening->value, ...$data]));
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
