<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Domain\Reporting\Enums\RowStyle;

/**
 * Satu baris laporan. Sel bernilai string, Money, angka desimal (string), tanggal, atau null (kosong).
 * `url` opsional untuk tautan di tampilan (tidak ikut diekspor).
 */
final readonly class ReportRow
{
    /**
     * @param  list<mixed>  $cells
     */
    public function __construct(
        public array $cells,
        public RowStyle $style = RowStyle::Normal,
        public int $indent = 0,
        public ?string $url = null,
    ) {}

    /**
     * @param  list<mixed>  $cells
     */
    public static function heading(array $cells): self
    {
        return new self($cells, RowStyle::Heading);
    }

    /**
     * @param  list<mixed>  $cells
     */
    public static function subtotal(array $cells, int $indent = 0): self
    {
        return new self($cells, RowStyle::Subtotal, $indent);
    }

    /**
     * @param  list<mixed>  $cells
     */
    public static function total(array $cells): self
    {
        return new self($cells, RowStyle::Total);
    }
}
