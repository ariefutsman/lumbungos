<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

/**
 * Status baris mutasi bank (PRD 10.2): belum cocok, cocok dengan jurnal yang ada, dibuatkan transaksi baru, atau diabaikan.
 */
enum BankLineStatus: string
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Created = 'created';
    case Ignored = 'ignored';

    public function label(): string
    {
        return __('bank.line_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Unmatched => 'warning',
            self::Matched, self::Created => 'success',
            self::Ignored => 'gray',
        };
    }

    public function isMatched(): bool
    {
        return $this === self::Matched || $this === self::Created;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
