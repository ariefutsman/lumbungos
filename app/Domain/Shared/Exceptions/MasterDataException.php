<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan master data. Pesan dari `lang/id/master.php` bagian `errors`.
 */
final class MasterDataException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('master.errors.'.$key, $replace));
    }
}
