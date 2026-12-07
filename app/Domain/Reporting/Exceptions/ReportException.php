<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan laporan/ekspor (PRD 12). Pesan dari `lang/id/reports.php` bagian `errors`.
 */
final class ReportException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('reports.errors.'.$key, $replace));
    }
}
