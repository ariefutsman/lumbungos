<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\CashBank\Actions\DeleteCashTransactionAction;
use App\Domain\CashBank\Actions\PostCashTransactionAction;
use App\Domain\CashBank\Models\CashTransaction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi halaman lihat transaksi kas: hapus & ubah draft, posting.
 */
trait CashDocumentActions
{
    use HandlesDomainExceptions;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalHeading(__('sales.document.delete_heading'))
                ->successNotificationTitle(__('sales.document.deleted'))
                ->using(function (CashTransaction $record): bool {
                    $this->runDomainAction(fn () => app(DeleteCashTransactionAction::class)->execute($this->user(), $record));

                    return true;
                }),
            EditAction::make()
                ->color('gray'),
            Action::make('post')
                ->label(__('sales.document.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (CashTransaction $record): bool => $this->user()->can('post', $record))
                ->requiresConfirmation()
                ->modalHeading(__('sales.document.post_heading'))
                ->modalDescription(__('sales.document.post_description'))
                ->modalSubmitActionLabel(__('sales.document.post'))
                ->action(function (CashTransaction $record): void {
                    $posted = $this->runDomainAction(fn () => app(PostCashTransactionAction::class)->execute($this->user(), $record));

                    Notification::make()->success()->title(__('sales.document.posted', ['number' => $posted->number]))->send();
                    $this->record = $posted->fresh();
                }),
        ];
    }

    public function getTitle(): string
    {
        /** @var CashTransaction $record */
        $record = $this->getRecord();

        return $record->displayNumber();
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
