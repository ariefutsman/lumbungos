<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * Info void di halaman lihat dokumen: alasan, waktu, dan user (PRD 8). Hanya tampil untuk dokumen void.
 */
final class VoidInfoEntries
{
    /**
     * @return list<TextEntry>
     */
    public static function make(): array
    {
        $visible = fn (Model $record): bool => $record->getAttribute('status')?->value === 'void';

        return [
            TextEntry::make('void_reason')
                ->label(__('void.info.reason'))
                ->color('danger')
                ->columnSpan(2)
                ->visible($visible),
            TextEntry::make('voided_at')
                ->label(__('void.info.voided_at'))
                ->dateTime('d/m/Y H:i')
                ->visible($visible),
            TextEntry::make('voider.name')
                ->label(__('void.info.voided_by'))
                ->visible($visible),
        ];
    }
}
