<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use RuntimeException;

final class CompanyOwnershipViolation extends RuntimeException
{
    public static function cannotMove(string $model): self
    {
        return new self("Data {$model} tidak boleh dipindahkan ke perusahaan lain.");
    }

    public static function foreignCompany(string $model): self
    {
        return new self("Data {$model} milik perusahaan lain tidak boleh dibuat dari konteks perusahaan ini.");
    }
}
