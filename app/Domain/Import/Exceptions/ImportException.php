<?php

declare(strict_types=1);

namespace App\Domain\Import\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan impor. Pesan dari `lang/id/import.php` bagian `errors`.
 * `column` diisi bila kesalahan berasal dari satu kolom tertentu.
 */
final class ImportException extends DomainException
{
    public ?string $column = null;

    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = [], ?string $column = null): self
    {
        $exception = new self(__('import.errors.'.$key, $replace));
        $exception->column = $column;

        return $exception;
    }
}
