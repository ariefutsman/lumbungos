<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

/**
 * Status langganan yang disimpan. "Kedaluwarsa" tidak disimpan: dihitung dari tanggal `ends_on`.
 */
enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('app.subscription_status.'.$this->value);
    }

    public function grantsAccess(): bool
    {
        return $this !== self::Cancelled;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
