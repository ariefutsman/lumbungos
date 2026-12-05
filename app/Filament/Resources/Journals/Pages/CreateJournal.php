<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Pages;

use App\Domain\Accounting\Actions\CreateManualJournalAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateJournal extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = JournalResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(CreateManualJournalAction::class)->execute($user, $data));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('accounting.journal.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
