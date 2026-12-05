<?php

declare(strict_types=1);

namespace App\Domain\Tax\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan pajak. Pesan dari `lang/id/tax.php` bagian `errors`.
 */
final class TaxException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('tax.errors.'.$key, $replace));
    }
}
