<?php

declare(strict_types=1);

namespace App\Support\Throttle;

use DomainException;

final class TooManyAttemptsException extends DomainException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(__('app.errors.too_many_attempts', ['seconds' => $retryAfter]));
    }
}
