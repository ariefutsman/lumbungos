<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Pages;

use App\Domain\Accounting\Actions\UpdateManualJournalAction;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Hanya draft jurnal manual yang bisa diubah (JournalPolicy::update).
 */
class EditJournal extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = JournalResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Journal $journal */
        $journal = $this->getRecord();

        // Hanya field form; atribut lain (mis. total_amount bertipe Money) tidak boleh masuk state Livewire.
        $data = [
            'date' => $journal->date->toDateString(),
            'branch_id' => $journal->branch_id,
            'description' => $journal->description,
            'reference' => $journal->reference,
        ];
        $data['lines'] = $journal->lines()->get()->map(fn (JournalLine $line): array => [
            'account_id' => $line->account_id,
            'memo' => $line->memo,
            'debit' => $line->debit->isZero() ? null : $line->debit->toDecimalString(),
            'credit' => $line->credit->isZero() ? null : $line->credit->toDecimalString(),
        ])->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var Journal $record */
        return $this->runDomainAction(fn () => app(UpdateManualJournalAction::class)->execute($user, $record, $data));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('accounting.journal.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
