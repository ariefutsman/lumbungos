<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Period\Services\PphFinalUmkmCalculator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Branch;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal PPh Final UMKM bulanan (PRD 9.3, D-099): draft bertanggal akhir bulan, (D) Beban Pajak (K) Utang PPh Final
 * UMKM per cabang, untuk diperiksa & diposting Akuntan. Satu jurnal per bulan: draft yang sudah ada dihitung ulang,
 * jurnal yang sudah diposting harus di-void dulu.
 */
final class CreatePphFinalUmkmJournalAction
{
    public function __construct(
        private readonly PphFinalUmkmCalculator $calculator,
        private readonly JournalService $journals,
        private readonly AccountMappingService $mappings,
        private readonly TaxSettingsService $taxSettings,
        private readonly PeriodService $periods,
    ) {}

    public function execute(User $actor, Period $period): Journal
    {
        if (! $actor->can(Permission::JournalCreate->value)) {
            throw PeriodException::make('forbidden');
        }

        if (! $this->taxSettings->get()->pphFinalUmkmEnabled) {
            throw PeriodException::make('pph_disabled');
        }

        return DB::transaction(function () use ($period): Journal {
            $open = $this->periods->openPeriodFor($period->ends_on);

            if ($open->id !== $period->id) {
                throw PeriodException::make('pph_period_invalid');
            }

            $existing = Journal::query()
                ->where('origin', JournalOrigin::PphFinalUmkm->value)
                ->whereIn('status', [JournalStatus::Draft->value, JournalStatus::Posted->value])
                ->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
                ->lockForUpdate()
                ->first();

            if ($existing?->isPosted()) {
                throw PeriodException::make('pph_already_posted', ['number' => $existing->number]);
            }

            $result = $this->calculator->calculate($period);

            if ($result->tax->isZero()) {
                throw PeriodException::make('pph_no_revenue', ['period' => $period->label()]);
            }

            $expense = $this->mappings->account(AccountMappingKey::TaxExpense)->id;
            $payable = $this->mappings->account(AccountMappingKey::PphFinalUmkmPayable)->id;
            $branches = Branch::query()->withTrashed()->pluck('name', 'id');
            $lines = [];

            foreach ($result->taxByBranch as $branchId => $tax) {
                $lines[] = JournalLineData::debit($expense, $tax, __('period.pph.line_memo', [
                    'branch' => $branches[$branchId] ?? $branchId,
                    'base' => Rupiah::display($result->baseByBranch[$branchId]),
                ]), $branchId);
            }

            foreach ($result->taxByBranch as $branchId => $tax) {
                $lines[] = JournalLineData::credit($payable, $tax, __('period.pph.line_memo', [
                    'branch' => $branches[$branchId] ?? $branchId,
                    'base' => Rupiah::display($result->baseByBranch[$branchId]),
                ]), $branchId);
            }

            $headerBranch = Branch::query()->where('is_active', true)->orderBy('id')->value('id')
                ?? throw PeriodException::make('no_branch');

            $entry = new JournalEntry(
                date: $period->ends_on,
                branchId: (int) $headerBranch,
                description: __('period.pph.description', [
                    'period' => $period->label(),
                    'base' => Rupiah::display($result->base),
                    'rate' => $result->rate->rateLabel(),
                ]),
                origin: JournalOrigin::PphFinalUmkm,
                lines: $lines,
                reference: __('period.pph.reference', ['period' => $period->starts_on->format('Y-m')]),
            );

            return $existing === null ? $this->journals->createDraft($entry) : $this->journals->updateDraft($existing, $entry);
        });
    }
}
