<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan pembelian & utang. Pesan dari `lang/id/purchasing.php` bagian `errors`.
 */
final class PurchasingException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('purchasing.errors.'.$key, $replace));
    }
}
