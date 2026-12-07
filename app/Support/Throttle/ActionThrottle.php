<?php

declare(strict_types=1);

namespace App\Support\Throttle;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Batas laju untuk aksi di Livewire/Filament (bukan route), memakai `config/throttle.php`.
 */
final class ActionThrottle
{
    /**
     * Mencatat satu percobaan; gagal bila batas sudah tercapai.
     *
     * @throws TooManyAttemptsException
     */
    public static function hit(string $name, int|string|null $key = null): void
    {
        [$max, $decay] = self::limits($name);
        $limiterKey = self::key($name, $key);

        if (RateLimiter::tooManyAttempts($limiterKey, $max)) {
            throw new TooManyAttemptsException(RateLimiter::availableIn($limiterKey));
        }

        RateLimiter::hit($limiterKey, $decay);
    }

    /**
     * @return array{0: int, 1: int}
     */
    public static function limits(string $name): array
    {
        [$max, $decay] = config("throttle.{$name}");

        return [(int) $max, (int) $decay];
    }

    public static function key(string $name, int|string|null $key = null): string
    {
        return 'lumbungos:'.$name.':'.($key ?? auth()->id() ?? request()->ip());
    }
}
