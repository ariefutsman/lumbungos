<?php

declare(strict_types=1);

namespace App\Domain\CashBank\DTOs;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Satu baris mutasi hasil uraian file bank. Tepat satu dari `in` / `out` bernilai positif.
 */
final readonly class ParsedStatementLine
{
    public function __construct(
        public int $row,
        public CarbonImmutable $date,
        public string $description,
        public Money $in,
        public Money $out,
        public ?Money $balance,
    ) {}

    /**
     * Kunci duplikat (D-094): tanggal + nominal + keterangan + saldo. Ordinal ditambahkan pemanggil.
     */
    public function key(): string
    {
        return implode('|', [
            $this->date->toDateString(),
            $this->in->toDecimalString(),
            $this->out->toDecimalString(),
            mb_strtoupper((string) preg_replace('/\s+/', ' ', $this->description)),
            $this->balance?->toDecimalString() ?? '',
        ]);
    }
}
