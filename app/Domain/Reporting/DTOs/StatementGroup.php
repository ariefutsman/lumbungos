<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Support\Money\Money;

/**
 * Kelompok akun di laporan keuangan (mis. "Aset Lancar") beserta totalnya.
 */
final readonly class StatementGroup
{
    /**
     * @param  list<StatementLine>  $lines
     */
    public function __construct(
        public ?string $label,
        public array $lines,
        public Money $total,
    ) {}

    /**
     * @param  list<StatementLine>  $lines
     */
    public static function of(?string $label, array $lines): self
    {
        return new self($label, $lines, Money::sum(array_map(fn (StatementLine $line): Money => $line->amount, $lines)));
    }
}
