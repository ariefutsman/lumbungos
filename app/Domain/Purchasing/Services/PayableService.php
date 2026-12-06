<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Services\ReceivableService;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Utang supplier (PRD 7.7): saldo faktur, kartu utang (dari buku besar), dan umur utang.
 */
final class PayableService
{
    public function __construct(private readonly AccountMappingService $mappings) {}

    /**
     * Hitung ulang dibayar/diretur/sisa/status bayar faktur dari alokasi & retur yang sudah diposting.
     */
    public function refresh(PurchaseInvoice $invoice): PurchaseInvoice
    {
        $paid = Money::sum(PaymentAllocation::query()
            ->where('invoice_type', $invoice->getMorphClass())
            ->where('invoice_id', $invoice->id)
            ->where('is_posted', true)
            ->get()
            ->map(fn (PaymentAllocation $allocation): Money => $allocation->amount));

        $returned = Money::sum(PurchaseReturn::query()
            ->where('purchase_invoice_id', $invoice->id)
            ->where('status', SalesDocumentStatus::Posted->value)
            ->get()
            ->map(fn (PurchaseReturn $return): Money => $return->debited_to_invoice));

        $due = $invoice->payable->minus($paid)->minus($returned);

        $invoice->forceFill([
            'amount_paid' => $paid,
            'amount_returned' => $returned,
            'amount_due' => $due->isNegative() ? Money::zero() : $due,
            'payment_status' => match (true) {
                ! $due->isPositive() => PaymentStatus::Paid,
                $paid->isPositive() => PaymentStatus::Partial,
                default => PaymentStatus::Unpaid,
            },
        ])->save();

        return $invoice;
    }

    /**
     * Sisa utang ke supplier saat ini (faktur posted).
     */
    public function outstanding(Supplier $supplier): Money
    {
        return Money::of((string) (PurchaseInvoice::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', SalesDocumentStatus::Posted->value)
            ->sum('amount_due') ?: '0'));
    }

    /**
     * Kartu utang per supplier dari baris jurnal akun utang usaha yang bertanda supplier itu, sehingga selalu cocok dengan buku besar.
     * Saldo bernilai positif = utang (kredit − debit).
     *
     * @param  list<int>|null  $branchIds
     * @return array{opening: Money, rows: Collection<int, object>, closing: Money, debit: Money, credit: Money}
     */
    public function card(Supplier $supplier, CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds = null): array
    {
        $base = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.company_id', $supplier->company_id)
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->where('journal_lines.account_id', $this->mappings->accountId(AccountMappingKey::AccountsPayable))
            ->where('journal_lines.partner_type', $supplier->getMorphClass())
            ->where('journal_lines.partner_id', $supplier->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('journal_lines.branch_id', $branchIds));

        $opening = (clone $base)->where('journal_lines.date', '<', $from->toDateString())
            ->selectRaw('COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0) AS balance')
            ->value('balance');

        $rows = (clone $base)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $until->toDateString()])
            ->orderBy('journal_lines.date')
            ->orderBy('journals.id')
            ->orderBy('journal_lines.id')
            ->get(['journal_lines.date', 'journals.id AS journal_id', 'journals.number', 'journals.reference', 'journals.description', 'journals.source_type', 'journals.source_id', 'journal_lines.debit', 'journal_lines.credit']);

        $balance = Money::of((string) $opening);
        $debit = Money::zero();
        $credit = Money::zero();

        foreach ($rows as $row) {
            $row->debit = Money::of((string) $row->debit);
            $row->credit = Money::of((string) $row->credit);
            $row->date = CarbonImmutable::parse($row->date);
            $balance = $balance->plus($row->credit)->minus($row->debit);
            $row->balance = $balance;
            $debit = $debit->plus($row->debit);
            $credit = $credit->plus($row->credit);
        }

        return ['opening' => Money::of((string) $opening), 'rows' => $rows, 'closing' => $balance, 'debit' => $debit, 'credit' => $credit];
    }

    /**
     * Sisa utang per faktur pada tanggal tertentu: utang − pembayaran s.d. tanggal itu − retur s.d. tanggal itu.
     *
     * @param  list<int>|null  $branchIds
     * @return Collection<int, object{id: int, number: string, supplier_id: int, date: string, due_date: string, outstanding: Money, days: int}>
     */
    public function openInvoices(CarbonImmutable $asOf, ?array $branchIds = null, ?int $supplierId = null): Collection
    {
        $day = $asOf->toDateString();

        $allocations = DB::table('payment_allocations')
            ->selectRaw('invoice_id, SUM(amount) AS amount')
            ->where('invoice_type', (new PurchaseInvoice)->getMorphClass())
            ->where('is_posted', true)
            ->where('date', '<=', $day)
            ->groupBy('invoice_id');

        $returns = DB::table('purchase_returns')
            ->selectRaw('purchase_invoice_id, SUM(debited_to_invoice) AS amount')
            ->where('status', SalesDocumentStatus::Posted->value)
            ->where('date', '<=', $day)
            ->groupBy('purchase_invoice_id');

        return PurchaseInvoice::query()
            ->toBase()
            ->leftJoinSub($allocations, 'alloc', 'alloc.invoice_id', '=', 'purchase_invoices.id')
            ->leftJoinSub($returns, 'ret', 'ret.purchase_invoice_id', '=', 'purchase_invoices.id')
            ->where('purchase_invoices.status', SalesDocumentStatus::Posted->value)
            ->where('purchase_invoices.date', '<=', $day)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('purchase_invoices.branch_id', $branchIds))
            ->when($supplierId !== null, fn ($query) => $query->where('purchase_invoices.supplier_id', $supplierId))
            ->whereRaw('purchase_invoices.payable - COALESCE(alloc.amount, 0) - COALESCE(ret.amount, 0) > 0')
            ->orderBy('purchase_invoices.due_date')
            ->orderBy('purchase_invoices.id')
            ->get([
                'purchase_invoices.id',
                'purchase_invoices.number',
                'purchase_invoices.supplier_id',
                'purchase_invoices.date',
                'purchase_invoices.due_date',
                DB::raw('purchase_invoices.payable - COALESCE(alloc.amount, 0) - COALESCE(ret.amount, 0) AS outstanding'),
            ])
            ->map(function (object $row) use ($asOf): object {
                $row->outstanding = Money::of((string) $row->outstanding);
                $row->days = (int) CarbonImmutable::parse($row->due_date)->diffInDays($asOf, false);

                return $row;
            });
    }

    /**
     * Umur utang per supplier (PRD 7.7): kolom sama dengan umur piutang.
     *
     * @param  list<int>|null  $branchIds
     * @return Collection<int, array{supplier: Supplier|null, buckets: array<string, Money>, total: Money}>
     */
    public function aging(CarbonImmutable $asOf, ?array $branchIds = null): Collection
    {
        $suppliers = Supplier::query()->withTrashed()->get()->keyBy('id');

        return $this->openInvoices($asOf, $branchIds)
            ->groupBy('supplier_id')
            ->map(function (Collection $invoices, int $supplierId) use ($suppliers): array {
                $buckets = array_fill_keys(ReceivableService::AGING_BUCKETS, Money::zero());

                foreach ($invoices as $invoice) {
                    $key = ReceivableService::bucket($invoice->days);
                    $buckets[$key] = $buckets[$key]->plus($invoice->outstanding);
                }

                return ['supplier' => $suppliers->get($supplierId), 'buckets' => $buckets, 'total' => Money::sum($buckets)];
            })
            ->sortBy(fn (array $row): string => (string) $row['supplier']?->name)
            ->values();
    }
}
