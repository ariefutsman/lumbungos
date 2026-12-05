<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Exceptions\PlanLimitExceeded;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use InvalidArgumentException;

/**
 * Mengubah pengecualian aturan bisnis menjadi notifikasi berbahasa Indonesia dan menghentikan aksi Filament.
 */
trait HandlesDomainExceptions
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws Halt
     */
    protected function runDomainAction(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (AccountingException|PlanLimitExceeded|MemberManagementException|InvalidArgumentException $exception) {
            Notification::make()
                ->danger()
                ->title($exception->getMessage())
                ->persistent()
                ->send();

            throw new Halt;
        }
    }
}
