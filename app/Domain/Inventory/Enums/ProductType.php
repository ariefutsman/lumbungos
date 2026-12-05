<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

/**
 * Tipe produk (PRD 7.1). Hanya `stock` yang tercatat di kartu stok dan memakai HPP.
 */
enum ProductType: string
{
    case Stock = 'stock';
    case NonStock = 'non_stock';
    case Service = 'service';

    public function label(): string
    {
        return __('master.product_type.'.$this->value);
    }

    public function tracksStock(): bool
    {
        return $this === self::Stock;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
