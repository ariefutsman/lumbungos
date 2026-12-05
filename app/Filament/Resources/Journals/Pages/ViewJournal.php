<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Pages;

use App\Domain\Accounting\Actions\DeleteDraftJournalAction;
use App\Domain\Accounting\Actions\PostJournalAction;
use App\Domain\Accounting\Actions\VoidJournalAction;
use App\Domain\Accounting\Models\Journal;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewJournal extends ViewRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = JournalResource::class;

    public function getTitle(): string
    {
        /** @var Journal $journal */
        $journal = $this->getRecord();

        return $journal->number ?? __('accounting.journal.draft_number');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalHeading(__('accounting.journal.delete_heading'))
                ->successNotificationTitle(__('accounting.journal.deleted'))
                ->using(function (Journal $record): bool {
                    $this->runDomainAction(fn () => app(DeleteDraftJournalAction::class)->execute($this->user(), $record));

                    return true;
                }),
            EditAction::make()
                ->color('gray'),
            Action::make('void')
                ->label(__('accounting.journal.void'))
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->outlined()
                ->visible(fn (Journal $record): bool => $this->user()->can('void', $record))
                ->modalHeading(__('accounting.journal.void_heading'))
                ->modalDescription(__('accounting.journal.void_description'))
                ->modalSubmitActionLabel(__('accounting.journal.void'))
                ->schema([
                    Textarea::make('reason')
                        ->label(__('accounting.journal.fields.void_reason'))
                        ->required()
                        ->maxLength(500),
                ])
                ->action(function (Journal $record, array $data): void {
                    $reversal = $this->runDomainAction(fn () => app(VoidJournalAction::class)->execute($this->user(), $record, (string) $data['reason']));

                    Notification::make()->success()->title(__('accounting.journal.voided', ['number' => $reversal->number]))->send();
                    $this->record = $record->fresh();
                }),
            Action::make('post')
                ->label(__('accounting.journal.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (Journal $record): bool => $this->user()->can('post', $record))
                ->requiresConfirmation()
                ->modalHeading(__('accounting.journal.post_heading'))
                ->modalDescription(__('accounting.journal.post_description'))
                ->modalSubmitActionLabel(__('accounting.journal.post'))
                ->action(function (Journal $record): void {
                    $posted = $this->runDomainAction(fn () => app(PostJournalAction::class)->execute($this->user(), $record));

                    Notification::make()->success()->title(__('accounting.journal.posted', ['number' => $posted->number]))->send();
                    $this->record = $posted->fresh();
                }),
        ];
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
