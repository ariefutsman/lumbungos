<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Support\DomainAction;
use Filament\Support\Exceptions\Halt;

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
        return DomainAction::run($callback);
    }
}
