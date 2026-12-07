<?php

declare(strict_types=1);

namespace App\Domain\Period\DTOs;

use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Period\Models\FiscalYear;
use App\Support\Money\Money;

/**
 * Pratinjau tutup tahun (PRD 11.3): laba bersih, baris jurnal penutup, dan alasan yang memblokir.
 */
final readonly class YearClosingPreview
{
    /**
     * @param  list<JournalLineData>  $lines
     * @param  list<string>  $blockers  pesan berbahasa Indonesia
     */
    public function __construct(
        public FiscalYear $fiscalYear,
        public Money $netIncome,
        public Money $drawing,
        public array $lines,
        public array $blockers,
    ) {}

    public function canClose(): bool
    {
        return $this->blockers === [];
    }

    public function totalDebit(): Money
    {
        return Money::sum(array_map(fn (JournalLineData $line): Money => $line->debit, $this->lines));
    }

    public function totalCredit(): Money
    {
        return Money::sum(array_map(fn (JournalLineData $line): Money => $line->credit, $this->lines));
    }
}
