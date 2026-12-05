<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

enum PlanLimit: string
{
    case Branches = 'branches';
    case Warehouses = 'warehouses';
    case Users = 'users';

    public function column(): string
    {
        return 'max_'.$this->value;
    }

    public function label(): string
    {
        return __('app.plan_limits.'.$this->value);
    }
}
