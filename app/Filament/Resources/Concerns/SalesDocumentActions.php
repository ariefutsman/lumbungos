<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\Sales\Actions\DeleteSalesDocumentAction;
use App\Domain\Sales\Actions\VoidSalesDocumentAction;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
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
 * Aksi halaman lihat dokumen penjualan: hapus & ubah draft, posting.
 */
trait SalesDocumentActions
{
    use HandlesDomainExceptions;

    /**
     * Action domain posting: object dengan method execute(User, dokumen).
     */
    abstract protected function postAction(): object;

    /**
     * Keterangan tambahan modal posting (mis. peringatan batas kredit).
     */
    protected function postWarning(SalesInvoice|SalesReturn|Payment $record): ?string
    {
        return null;
    }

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
                ->using(function (SalesInvoice|SalesReturn|Payment $record): bool {
                    $this->runDomainAction(fn () => app(DeleteSalesDocumentAction::class)->execute($this->user(), $record));

                    return true;
                }),
            VoidDocumentAction::make(fn (User $user, Model $record, string $reason): Model => app(VoidSalesDocumentAction::class)->execute($user, $record, $reason)),
            EditAction::make()
                ->color('gray'),
            Action::make('post')
                ->label(__('sales.document.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (SalesInvoice|SalesReturn|Payment $record): bool => $this->user()->can('post', $record))
                ->requiresConfirmation()
                ->modalHeading(__('sales.document.post_heading'))
                ->modalDescription(function (SalesInvoice|SalesReturn|Payment $record): string {
                    $warning = $this->postWarning($record);

                    return __('sales.document.post_description').($warning === null ? '' : "\n\n⚠ ".$warning);
                })
                ->modalSubmitActionLabel(__('sales.document.post'))
                ->action(function (SalesInvoice|SalesReturn|Payment $record): void {
                    $posted = $this->runDomainAction(fn () => $this->postAction()->execute($this->user(), $record));

                    Notification::make()->success()->title(__('sales.document.posted', ['number' => $posted->number]))->send();
                    $this->record = $posted->fresh();
                }),
        ];
    }

    public function getTitle(): string
    {
        /** @var SalesInvoice|SalesReturn|Payment $record */
        $record = $this->getRecord();

        return $record->displayNumber();
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
