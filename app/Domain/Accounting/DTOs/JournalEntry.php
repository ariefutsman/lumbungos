<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Data jurnal yang akan dibuat lewat JournalService.
 */
final readonly class JournalEntry
{
    /**
     * @param  list<JournalLineData>  $lines
     */
    public function __construct(
        public CarbonImmutable $date,
        public int $branchId,
        public string $description,
        public JournalOrigin $origin,
        public array $lines,
        public ?string $reference = null,
        public ?Model $source = null,
        public ?int $reversedJournalId = null,
    ) {}

    public function totalDebit(): Money
    {
        return Money::sum(array_map(fn (JournalLineData $line): Money => $line->debit, $this->lines));
    }

    public function totalCredit(): Money
    {
        return Money::sum(array_map(fn (JournalLineData $line): Money => $line->credit, $this->lines));
    }
}
