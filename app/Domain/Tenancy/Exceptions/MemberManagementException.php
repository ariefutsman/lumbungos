<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use DomainException;

final class MemberManagementException extends DomainException
{
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('app.errors.members.'.$key, $replace));
    }
}
