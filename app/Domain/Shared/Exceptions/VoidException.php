<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan void dokumen (PRD 8). Pesan dari `lang/id/void.php` bagian `errors`.
 */
final class VoidException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('void.errors.'.$key, $replace));
    }
}
