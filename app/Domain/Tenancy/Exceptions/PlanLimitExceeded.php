<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use App\Domain\Tenancy\Enums\PlanLimit;
use DomainException;

final class PlanLimitExceeded extends DomainException
{
    public static function for(PlanLimit $limit, int $max, string $planName): self
    {
        return new self(__('app.errors.plan_limit', [
            'resource' => $limit->label(),
            'max' => $max,
            'plan' => $planName,
        ]));
    }
}
