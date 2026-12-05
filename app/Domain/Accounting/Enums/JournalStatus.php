<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

enum JournalStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';

    public function label(): string
    {
        return __('accounting.journal_status.'.$this->value);
    }

    /**
     * Warna badge (DESIGN 7): Draft abu, Posted hijau, Void merah.
     */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Posted => 'success',
            self::Void => 'danger',
        };
    }

    /**
     * Status yang masuk ke buku besar. Jurnal void tetap dihitung karena dinetralkan oleh jurnal pembaliknya (D-027).
     *
     * @return list<string>
     */
    public static function ledgerValues(): array
    {
        return [self::Posted->value, self::Void->value];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
