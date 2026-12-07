<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Kelompok arus kas akun lawan (PRD 12.1 Arus Kas metode langsung, D-100).
 */
enum CashFlowCategory: string
{
    case Operating = 'operating';
    case Investing = 'investing';
    case Financing = 'financing';

    public function label(): string
    {
        return __('accounting.cash_flow_category.'.$this->value);
    }

    /**
     * Bawaan untuk akun baru: aset tetap (kode 1-2…) → investasi, ekuitas & utang jangka panjang (kode 2-2…) →
     * pendanaan; selain itu ikut induknya, atau operasi bila tanpa induk.
     */
    public static function defaultFor(string $code, AccountType $type, ?self $parent = null): self
    {
        return match (true) {
            str_starts_with($code, '1-2') => self::Investing,
            $type === AccountType::Equity, str_starts_with($code, '2-2') => self::Financing,
            default => $parent ?? self::Operating,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
