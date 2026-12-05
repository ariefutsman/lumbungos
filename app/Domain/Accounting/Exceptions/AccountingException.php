<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan akuntansi (jurnal, akun, periode, penomoran). Pesan dari `lang/id/accounting.php` bagian `errors`.
 */
final class AccountingException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('accounting.errors.'.$key, $replace));
    }
}
