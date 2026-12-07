<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class PayableAgingReport extends AgingReport
{
    public function __construct(private readonly PayableService $payables) {}

    public static function key(): string
    {
        return 'umur-utang';
    }

    public function title(): string
    {
        return __('purchasing.aging_report.title');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::PurchaseView->value);
    }

    protected function rows(CarbonImmutable $asOf, ?array $branchIds): Collection
    {
        return $this->payables->aging($asOf, $branchIds);
    }

    protected function partyLabel(array $row): string
    {
        return (string) $row['supplier']?->label();
    }

    protected function partyColumn(): string
    {
        return __('purchasing.fields.supplier');
    }
}
