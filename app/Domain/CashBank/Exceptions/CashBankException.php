<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan kas & bank. Pesan dari `lang/id/cash.php` bagian `errors`.
 */
final class CashBankException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('cash.errors.'.$key, $replace));
    }
}
