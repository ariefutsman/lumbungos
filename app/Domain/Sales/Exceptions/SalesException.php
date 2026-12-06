<?php

declare(strict_types=1);

namespace App\Domain\Sales\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan penjualan & piutang. Pesan dari `lang/id/sales.php` bagian `errors`.
 */
final class SalesException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('sales.errors.'.$key, $replace));
    }
}
