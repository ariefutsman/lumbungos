<?php

declare(strict_types=1);

namespace App\Domain\Sales\Enums;

/**
 * Status dokumen penjualan. Void: dibatalkan dengan jurnal pembalik (PRD 8, D-087).
 */
enum SalesDocumentStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';

    public function label(): string
    {
        return __('sales.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Posted => 'success',
            self::Void => 'danger',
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
