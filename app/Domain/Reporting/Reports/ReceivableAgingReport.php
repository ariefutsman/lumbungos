<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class ReceivableAgingReport extends AgingReport
{
    public function __construct(private readonly ReceivableService $receivables) {}

    public static function key(): string
    {
        return 'umur-piutang';
    }

    public function title(): string
    {
        return __('sales.aging_report.title');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::SalesView->value);
    }

    protected function rows(CarbonImmutable $asOf, ?array $branchIds): Collection
    {
        return $this->receivables->aging($asOf, $branchIds);
    }

    protected function partyLabel(array $row): string
    {
        return (string) $row['customer']?->label();
    }

    protected function partyColumn(): string
    {
        return __('sales.fields.customer');
    }
}
