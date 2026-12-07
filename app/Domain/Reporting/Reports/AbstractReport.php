<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Contracts\Report;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\StatementGroup;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Dasar laporan: hak akses laporan keuangan, tanggal bawaan, dan pembantu baris.
 */
abstract class AbstractReport implements Report
{
    public function authorize(User $user): bool
    {
        return $user->can(Permission::ReportFinancialView->value);
    }

    public function estimateRows(ReportFilters $filters, User $user): int
    {
        return 0;
    }

    protected function today(): CarbonImmutable
    {
        return app(PeriodService::class)->today();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function range(ReportFilters $filters, ?CarbonImmutable $defaultFrom = null): array
    {
        $today = $this->today();
        $from = $filters->date('from', $defaultFrom ?? $today->startOfMonth());
        $until = $filters->date('until', $today);

        return $from->greaterThan($until) ? [$until, $from] : [$from, $until];
    }

    protected function periodLabel(CarbonImmutable $from, CarbonImmutable $until): string
    {
        return __('accounting.reports.period_label', ['from' => $from->format('d/m/Y'), 'until' => $until->format('d/m/Y')]);
    }

    protected function asOfLabel(CarbonImmutable $date): string
    {
        return __('accounting.reports.as_of_label', ['date' => $date->format('d/m/Y')]);
    }

    /**
     * Baris akun dalam kelompok, diikuti subtotal.
     *
     * @return list<ReportRow>
     */
    protected function groupRows(StatementGroup $group, string $totalLabel, int $indent = 1): array
    {
        $rows = [];

        foreach ($group->lines as $line) {
            $rows[] = new ReportRow(["{$line->account->code} · {$line->account->name}", $line->amount], indent: $indent);
        }

        $rows[] = ReportRow::subtotal([$totalLabel, $group->total], max(0, $indent - 1));

        return $rows;
    }
}
