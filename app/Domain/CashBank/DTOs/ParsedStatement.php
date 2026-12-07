<?php

declare(strict_types=1);

namespace App\Domain\CashBank\DTOs;

/**
 * Hasil uraian file mutasi: baris transaksi dan nomor baris yang dilewati (tanpa tanggal valid atau bernominal nol,
 * mis. judul, saldo awal/akhir, dan baris total).
 */
final readonly class ParsedStatement
{
    /**
     * @param  list<ParsedStatementLine>  $lines
     * @param  list<int>  $skippedRows
     */
    public function __construct(
        public array $lines,
        public array $skippedRows,
    ) {}
}
