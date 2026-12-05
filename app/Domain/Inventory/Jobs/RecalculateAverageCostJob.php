<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Jobs;

use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Services\AverageCostRecalculator;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Menjalankan hitung ulang biaya rata-rata di antrean (PRD 7.6). Konteks perusahaan diset ulang karena job berjalan di luar request.
 */
class RecalculateAverageCostJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $companyId,
        public readonly int $recalculationId,
    ) {}

    public function handle(CurrentCompany $currentCompany, AverageCostRecalculator $recalculator): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $currentCompany->run($company, function () use ($recalculator): void {
            $recalculation = InventoryRecalculation::query()->find($this->recalculationId);

            if ($recalculation === null || $recalculation->status !== RecalculationStatus::Pending) {
                return;
            }

            $recalculator->run($recalculation);
        });
    }
}
