<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Support;

use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Filter laporan yang aman dibaca: nilai kosong/tidak valid jatuh ke default.
 * Cabang selalu dibatasi ke cabang yang boleh diakses user (PRD 5).
 */
final readonly class ReportFilters
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(public array $values = []) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public static function of(array $values): self
    {
        return new self($values);
    }

    public function date(string $key, CarbonImmutable $default): CarbonImmutable
    {
        $value = $this->values[$key] ?? null;

        if (! is_string($value) || $value === '') {
            return $default;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return $default;
        }
    }

    public function int(string $key): ?int
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function string(string $key, ?string $default = null): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    public function bool(string $key): bool
    {
        return filter_var($this->values[$key] ?? false, FILTER_VALIDATE_BOOL);
    }

    /**
     * @return list<int>|null null = semua cabang; [] = tidak ada cabang yang boleh
     */
    public function branchScope(User $user, string $key = 'branch_id'): ?array
    {
        $allowed = app(BranchAccess::class)->branchIdsFor($user);
        $selected = $this->int($key);

        if ($selected !== null) {
            return $allowed === null || in_array($selected, $allowed, true) ? [$selected] : [];
        }

        return $allowed;
    }

    public function branchLabel(User $user, string $key = 'branch_id'): string
    {
        $scope = $this->branchScope($user, $key);

        if ($scope === null) {
            return __('accounting.reports.all_branches');
        }

        if ($this->int($key) === null) {
            return __('reports.accessible_branches');
        }

        $branch = $scope === [] ? null : Branch::query()->find($scope[0]);

        return $branch === null ? '' : "{$branch->code} · {$branch->name}";
    }
}
