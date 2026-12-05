<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

/**
 * Status dokumen persediaan. Void ditambahkan di Fase 8 (D-045).
 */
enum StockDocumentStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';

    public function label(): string
    {
        return __('inventory.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Posted => 'success',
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
