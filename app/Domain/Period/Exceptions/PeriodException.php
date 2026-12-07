<?php

declare(strict_types=1);

namespace App\Domain\Period\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan tutup buku (PRD 11). Pesan dari `lang/id/period.php` bagian `errors`.
 */
final class PeriodException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('period.errors.'.$key, $replace));
    }
}
