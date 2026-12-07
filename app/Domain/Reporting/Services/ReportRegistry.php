<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Reporting\Contracts\Report;
use App\Domain\Reporting\Exceptions\ReportException;

/**
 * Daftar laporan yang bisa dicetak/diekspor, dicari dari kuncinya.
 */
final class ReportRegistry
{
    /**
     * @param  list<class-string<Report>>  $reports
     */
    public function __construct(private readonly array $reports) {}

    public function get(string $key): Report
    {
        foreach ($this->reports as $class) {
            if ($class::key() === $key) {
                return app($class);
            }
        }

        throw ReportException::make('unknown_report');
    }

    /**
     * @return list<class-string<Report>>
     */
    public function all(): array
    {
        return $this->reports;
    }
}
