<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Pilihan cabang yang boleh diakses user yang sedang masuk (PRD 5).
 */
final class BranchOptions
{
    /**
     * @return array<int, string>
     */
    public static function forCurrentUser(bool $activeOnly = true): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return Branch::query()
            ->accessibleBy($user)
            ->when($activeOnly, fn ($query) => $query->active())
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Branch $branch): array => [$branch->id => "{$branch->code} · {$branch->name}"])
            ->all();
    }

    /**
     * Cabang pertama yang dibuat (biasanya "Pusat") di antara cabang yang boleh diakses user.
     */
    public static function defaultForCurrentUser(): ?int
    {
        $ids = array_keys(self::forCurrentUser());

        return $ids === [] ? null : (int) min($ids);
    }

    /**
     * Cabang untuk filter laporan: null = semua cabang yang boleh diakses.
     *
     * @return list<int>|null null bila user boleh semua cabang dan tidak memilih cabang
     */
    public static function scopeForReport(mixed $selected): ?array
    {
        /** @var User $user */
        $user = auth()->user();
        $allowed = app(BranchAccess::class)->branchIdsFor($user);

        if (filled($selected)) {
            $id = (int) $selected;

            return $allowed === null || in_array($id, $allowed, true) ? [$id] : [];
        }

        return $allowed;
    }
}
