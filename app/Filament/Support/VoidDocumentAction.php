<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Tombol "Void" di halaman lihat dokumen posted (PRD 8): alasan wajib, lalu action domain void.
 * Tampil hanya bila policy `void` mengizinkan (Owner & Akuntan, dokumen posted, cabang bisa diakses).
 */
final class VoidDocumentAction
{
    /**
     * @param  Closure(User, Model, string): Model  $execute
     */
    public static function make(Closure $execute): Action
    {
        return Action::make('void')
            ->label(__('void.action'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->outlined()
            ->visible(fn (Model $record): bool => self::user()->can('void', $record))
            ->modalHeading(fn (Model $record): string => __('void.heading', ['number' => $record->getAttribute('number')]))
            ->modalDescription(__('void.description'))
            ->modalSubmitActionLabel(__('void.action'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('void.reason'))
                    ->required()
                    ->maxLength(DocumentVoider::REASON_MAX),
            ])
            ->action(function (Model $record, array $data, Component $livewire) use ($execute): void {
                $voided = DomainAction::run(fn (): Model => $execute(self::user(), $record, (string) $data['reason']));

                Notification::make()->success()->title(__('void.done', ['number' => $voided->getAttribute('number')]))->send();

                if (property_exists($livewire, 'record')) {
                    $livewire->record = $voided->fresh();
                }
            });
    }

    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
