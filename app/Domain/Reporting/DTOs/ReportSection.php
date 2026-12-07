<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

/**
 * Satu tabel dalam laporan.
 */
final readonly class ReportSection
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  list<ReportRow>  $rows
     */
    public function __construct(
        public ?string $title,
        public array $columns,
        public array $rows,
        public ?string $note = null,
        public ?string $emptyText = null,
    ) {}
}
