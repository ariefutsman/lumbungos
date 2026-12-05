<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use RuntimeException;

final class MissingCompanyContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Konteks perusahaan belum ditetapkan. Gunakan CurrentCompany::run() atau set().');
    }
}
