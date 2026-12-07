<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Period\DTOs\ChecklistItem;
use App\Domain\Period\DTOs\PeriodChecklist;
use App\Domain\Period\Enums\ChecklistSeverity;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Formatting\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Checklist sebelum tutup bulan (PRD 11.2, D-097).
 *
 * 🔒 Memblokir: periode sebelumnya belum ditutup, periode belum berakhir, dokumen/jurnal draft, jurnal tidak seimbang,
 * hitung ulang biaya rata-rata yang belum selesai.
 * ⚠️ Peringatan: hitung ulang yang gagal, rekonsiliasi bank belum selesai, jurnal PPh Final UMKM belum dibuat.
 */
final class PeriodChecklistService
{
    /**
     * Dokumen yang bisa berstatus draft, dengan kunci label di `period.document_types`.
     *
     * @var array<string, class-string<Model>>
     */
    private const DRAFT_SOURCES = [
        'sales_invoice' => SalesInvoice::class,
        'sales_return' => SalesReturn::class,
        'receipt' => Payment::class,
        'purchase_invoice' => PurchaseInvoice::class,
        'purchase_return' => PurchaseReturn::class,
        'supplier_payment' => SupplierPayment::class,
        'cash_in' => CashIn::class,
        'cash_out' => CashOut::class,
        'cash_transfer' => CashTransfer::class,
        'stock_adjustment' => StockAdjustment::class,
        'stock_transfer' => StockTransfer::class,
        'stock_opname' => StockOpname::class,
        'journal' => Journal::class,
    ];

    public function __construct(
        private readonly PeriodService $periods,
        private readonly LedgerService $ledger,
        private readonly TaxSettingsService $taxSettings,
    ) {}

    public function check(Period $period): PeriodChecklist
    {
        return new PeriodChecklist($period, [
            $this->sequence($period),
            $this->ended($period),
            $this->drafts($period),
            $this->integrity($period),
            $this->recalculations($period),
            $this->failedRecalculations($period),
            $this->bank($period),
            ...$this->pphFinalUmkm($period),
        ]);
    }

    /**
     * Periode terbuka paling awal = periode berikutnya yang harus ditutup.
     */
    public function nextToClose(): ?Period
    {
        return Period::query()->with('fiscalYear')->where('status', PeriodStatus::Open->value)->orderBy('starts_on')->first();
    }

    private function sequence(Period $period): ChecklistItem
    {
        $earlier = Period::query()
            ->where('starts_on', '<', $period->starts_on->toDateString())
            ->where('status', PeriodStatus::Open->value)
            ->orderBy('starts_on')
            ->first();

        return new ChecklistItem(
            'sequence',
            ChecklistSeverity::Blocker,
            $earlier === null,
            $earlier === null ? __('period.checklist.sequence.ok') : __('period.checklist.sequence.fail', ['period' => $earlier->label()]),
        );
    }

    private function ended(Period $period): ChecklistItem
    {
        $ended = $period->ends_on->lessThan($this->periods->today());

        return new ChecklistItem(
            'ended',
            ChecklistSeverity::Blocker,
            $ended,
            $ended ? __('period.checklist.ended.ok') : __('period.checklist.ended.fail', ['date' => $period->ends_on->format('d/m/Y')]),
        );
    }

    private function drafts(Period $period): ChecklistItem
    {
        $details = [];

        foreach (self::DRAFT_SOURCES as $type => $class) {
            /** @var Builder<Model> $query */
            $query = $class::query();

            if ($class === Payment::class) {
                $query->where('type', PaymentType::Receive->value);
            }

            $query->where('status', JournalStatus::Draft->value)
                ->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
                ->orderBy('date')
                ->orderBy('id')
                ->each(function (Model $model) use (&$details, $type): void {
                    $number = method_exists($model, 'displayNumber') ? $model->displayNumber() : __('sales.draft_number', ['id' => $model->getKey()]);

                    $details[] = [
                        'label' => __('period.document_types.'.$type).' · '.$number,
                        'date' => $model->getAttribute('date'),
                        'model' => $model,
                    ];
                });
        }

        return new ChecklistItem(
            'drafts',
            ChecklistSeverity::Blocker,
            $details === [],
            $details === [] ? __('period.checklist.drafts.ok') : __('period.checklist.drafts.fail', ['count' => count($details)]),
            $details,
        );
    }

    private function integrity(Period $period): ChecklistItem
    {
        $unbalanced = JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->whereBetween('journals.date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
            ->groupBy('journal_lines.journal_id')
            ->havingRaw('SUM(journal_lines.debit) <> SUM(journal_lines.credit)')
            ->pluck('journal_lines.journal_id');

        $details = Journal::query()->whereKey($unbalanced->all())->orderBy('date')->get()
            ->map(fn (Journal $journal): array => [
                'label' => __('period.document_types.journal').' · '.($journal->number ?? $journal->id),
                'date' => $journal->date,
                'model' => $journal,
            ])
            ->values()
            ->all();

        $trialBalance = $this->ledger->trialBalance($period->ends_on);
        $balanced = $trialBalance->isBalanced();
        $passed = $details === [] && $balanced;

        return new ChecklistItem(
            'integrity',
            ChecklistSeverity::Blocker,
            $passed,
            match (true) {
                $passed => __('period.checklist.integrity.ok'),
                $details !== [] => __('period.checklist.integrity.fail_journals', ['count' => count($details)]),
                default => __('period.checklist.integrity.fail_trial_balance', [
                    'debit' => Rupiah::display($trialBalance->totalDebit),
                    'credit' => Rupiah::display($trialBalance->totalCredit),
                ]),
            },
            $details,
        );
    }

    private function recalculations(Period $period): ChecklistItem
    {
        $count = InventoryRecalculation::query()
            ->whereIn('status', [RecalculationStatus::Pending->value, RecalculationStatus::Running->value])
            ->where('from_date', '<=', $period->ends_on->toDateString())
            ->count();

        return new ChecklistItem(
            'recalculation',
            ChecklistSeverity::Blocker,
            $count === 0,
            $count === 0 ? __('period.checklist.recalculation.ok') : __('period.checklist.recalculation.fail', ['count' => $count]),
        );
    }

    private function failedRecalculations(Period $period): ChecklistItem
    {
        $count = InventoryRecalculation::query()
            ->where('status', RecalculationStatus::Failed->value)
            ->where('from_date', '<=', $period->ends_on->toDateString())
            ->count();

        return new ChecklistItem(
            'recalculation_failed',
            ChecklistSeverity::Warning,
            $count === 0,
            $count === 0 ? __('period.checklist.recalculation_failed.ok') : __('period.checklist.recalculation_failed.fail', ['count' => $count]),
        );
    }

    /**
     * Rekening bank yang punya mutasi impor: belum direkonsiliasi di bulan itu, atau masih ada mutasi belum cocok
     * sampai akhir bulan (PRD 11.2 ⚠️).
     */
    private function bank(Period $period): ChecklistItem
    {
        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();
        $details = [];

        $accountIds = BankStatement::query()->where('period_start', '<=', $to)->distinct()->pluck('cash_bank_account_id');

        CashBankAccount::query()->whereKey($accountIds->all())->with('account')->orderBy('id')->each(function (CashBankAccount $cashBank) use ($from, $to, &$details): void {
            $unmatched = BankStatementLine::query()
                ->where('cash_bank_account_id', $cashBank->id)
                ->where('status', BankLineStatus::Unmatched->value)
                ->where('date', '<=', $to)
                ->count();
            $reconciled = BankReconciliation::query()
                ->where('cash_bank_account_id', $cashBank->id)
                ->whereBetween('date', [$from, $to])
                ->exists();

            if ($unmatched > 0 || ! $reconciled) {
                $details[] = [
                    'label' => $cashBank->label().' · '.implode(', ', array_filter([
                        $unmatched > 0 ? __('period.checklist.bank.unmatched', ['count' => $unmatched]) : null,
                        $reconciled ? null : __('period.checklist.bank.not_reconciled'),
                    ])),
                    'date' => null,
                    'model' => $cashBank,
                ];
            }
        });

        return new ChecklistItem(
            'bank',
            ChecklistSeverity::Warning,
            $details === [],
            $details === [] ? __('period.checklist.bank.ok') : __('period.checklist.bank.fail', ['count' => count($details)]),
            $details,
        );
    }

    /**
     * @return list<ChecklistItem>
     */
    private function pphFinalUmkm(Period $period): array
    {
        if (! $this->taxSettings->get()->pphFinalUmkmEnabled) {
            return [];
        }

        $exists = Journal::query()
            ->where('origin', JournalOrigin::PphFinalUmkm->value)
            ->whereIn('status', [JournalStatus::Draft->value, JournalStatus::Posted->value])
            ->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
            ->exists();

        return [new ChecklistItem(
            'pph_final_umkm',
            ChecklistSeverity::Warning,
            $exists,
            $exists ? __('period.checklist.pph_final_umkm.ok') : __('period.checklist.pph_final_umkm.fail'),
        )];
    }

    /**
     * Semua periode sesudah periode ini yang masih tertutup (urut naik).
     *
     * @return Collection<int, Period>
     */
    public function closedAfter(Period $period): Collection
    {
        return Period::query()
            ->with('fiscalYear')
            ->where('starts_on', '>', $period->starts_on->toDateString())
            ->where('status', PeriodStatus::Closed->value)
            ->orderBy('starts_on')
            ->get();
    }
}
