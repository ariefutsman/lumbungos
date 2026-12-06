<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\Purchasing\Actions\DeletePurchaseDocumentAction;
use App\Domain\Purchasing\Actions\VoidPurchaseDocumentAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Support\VoidDocumentAction;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi halaman lihat dokumen pembelian: hapus & ubah draft, posting.
 */
trait PurchaseDocumentActions
{
    use HandlesDomainExceptions;

    /**
     * Action domain posting: object dengan method execute(User, dokumen).
     */
    abstract protected function postAction(): object;

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [];
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ...$this->extraHeaderActions(),
            DeleteAction::make()
                ->modalHeading(__('sales.document.delete_heading'))
                ->successNotificationTitle(__('sales.document.deleted'))
                ->using(function (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): bool {
                    $this->runDomainAction(fn () => app(DeletePurchaseDocumentAction::class)->execute($this->user(), $record));

                    return true;
                }),
            VoidDocumentAction::make(fn (User $user, Model $record, string $reason): Model => app(VoidPurchaseDocumentAction::class)->execute($user, $record, $reason)),
            EditAction::make()
                ->color('gray'),
            Action::make('post')
                ->label(__('sales.document.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): bool => $this->user()->can('post', $record))
                ->requiresConfirmation()
                ->modalHeading(__('sales.document.post_heading'))
                ->modalDescription(__('sales.document.post_description'))
                ->modalSubmitActionLabel(__('sales.document.post'))
                ->action(function (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): void {
                    $posted = $this->runDomainAction(fn () => $this->postAction()->execute($this->user(), $record));

                    Notification::make()->success()->title(__('sales.document.posted', ['number' => $posted->number]))->send();
                    $this->record = $posted->fresh();
                }),
        ];
    }

    public function getTitle(): string
    {
        /** @var PurchaseInvoice|PurchaseReturn|SupplierPayment $record */
        $record = $this->getRecord();

        return $record->displayNumber();
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
