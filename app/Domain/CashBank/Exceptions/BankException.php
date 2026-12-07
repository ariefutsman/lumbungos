<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan mutasi bank & rekonsiliasi. Pesan dari `lang/id/bank.php` bagian `errors`.
 */
final class BankException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('bank.errors.'.$key, $replace));
    }
}
