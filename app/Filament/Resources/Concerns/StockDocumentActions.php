<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\Inventory\Actions\DeleteStockDocumentAction;
use App\Domain\Inventory\Actions\VoidStockDocumentAction;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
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
 * Aksi halaman lihat dokumen persediaan: hapus & ubah draft, posting (D-045).
 */
trait StockDocumentActions
{
    use HandlesDomainExceptions;

    /**
     * Action domain posting: object dengan method execute(User, dokumen).
     */
    abstract protected function postAction(): object;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalHeading(__('inventory.document.delete_heading'))
                ->successNotificationTitle(__('inventory.document.deleted'))
                ->using(function (StockAdjustment|StockTransfer|StockOpname $record): bool {
                    $this->runDomainAction(fn () => app(DeleteStockDocumentAction::class)->execute($this->user(), $record));

                    return true;
                }),
            VoidDocumentAction::make(fn (User $user, Model $record, string $reason): Model => app(VoidStockDocumentAction::class)->execute($user, $record, $reason)),
            EditAction::make()
                ->color('gray'),
            Action::make('post')
                ->label(__('inventory.document.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (StockAdjustment|StockTransfer|StockOpname $record): bool => $this->user()->can('post', $record))
                ->requiresConfirmation()
                ->modalHeading(__('inventory.document.post_heading'))
                ->modalDescription(__('inventory.document.post_description'))
                ->modalSubmitActionLabel(__('inventory.document.post'))
                ->action(function (StockAdjustment|StockTransfer|StockOpname $record): void {
                    $posted = $this->runDomainAction(fn () => $this->postAction()->execute($this->user(), $record));

                    Notification::make()->success()->title(__('inventory.document.posted', ['number' => $posted->number]))->send();
                    $this->record = $posted->fresh();
                }),
        ];
    }

    public function getTitle(): string
    {
        /** @var StockAdjustment|StockTransfer|StockOpname $record */
        $record = $this->getRecord();

        return $record->displayNumber();
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
