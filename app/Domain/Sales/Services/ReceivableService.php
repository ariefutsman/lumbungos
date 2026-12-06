<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Piutang pelanggan (PRD 7.7): saldo faktur, kartu piutang (dari buku besar), dan umur piutang.
 */
final class ReceivableService
{
    public const AGING_BUCKETS = ['current', 'd1_30', 'd31_60', 'd61_90', 'over_90'];

    public function __construct(private readonly AccountMappingService $mappings) {}

    /**
     * Hitung ulang dibayar/diretur/sisa/status bayar faktur dari alokasi & retur yang sudah diposting.
     */
    public function refresh(SalesInvoice $invoice): SalesInvoice
    {
        $allocated = Money::sum(PaymentAllocation::query()
            ->where('invoice_type', $invoice->getMorphClass())
            ->where('invoice_id', $invoice->id)
            ->where('is_posted', true)
            ->get()
            ->map(fn (PaymentAllocation $allocation): Money => $allocation->amount));

        $returned = Money::sum(SalesReturn::query()
            ->where('sales_invoice_id', $invoice->id)
            ->where('status', SalesDocumentStatus::Posted->value)
            ->get()
            ->map(fn (SalesReturn $return): Money => $return->credited_to_invoice));

        $paid = $invoice->kind === SalesInvoiceKind::Cash ? $invoice->total->plus($allocated) : $allocated;
        $due = $invoice->total->minus($paid)->minus($returned);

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
     * Sisa piutang pelanggan saat ini (faktur posted).
     */
    public function outstanding(Customer $customer): Money
    {
        return Money::of((string) (SalesInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', SalesDocumentStatus::Posted->value)
            ->sum('amount_due') ?: '0'));
    }

    /**
     * Akun piutang yang dipakai perusahaan (default + override pelanggan).
     *
     * @return list<int>
     */
    public function receivableAccountIds(): array
    {
        return Customer::query()->withTrashed()->whereNotNull('receivable_account_id')->distinct()->pluck('receivable_account_id')
            ->push($this->mappings->accountId(AccountMappingKey::AccountsReceivable))
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kartu piutang per pelanggan dari baris jurnal akun piutang yang bertanda pelanggan itu, sehingga selalu cocok dengan buku besar.
     *
     * @param  list<int>|null  $branchIds
     * @return array{opening: Money, rows: Collection<int, object>, closing: Money, debit: Money, credit: Money}
     */
    public function card(Customer $customer, CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds = null): array
    {
        $base = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.company_id', $customer->company_id)
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->whereIn('journal_lines.account_id', $this->receivableAccountIds())
            ->where('journal_lines.partner_type', $customer->getMorphClass())
            ->where('journal_lines.partner_id', $customer->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('journal_lines.branch_id', $branchIds));

        $opening = (clone $base)->where('journal_lines.date', '<', $from->toDateString())
            ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) AS balance')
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
            $balance = $balance->plus($row->debit)->minus($row->credit);
            $row->balance = $balance;
            $debit = $debit->plus($row->debit);
            $credit = $credit->plus($row->credit);
        }

        return ['opening' => Money::of((string) $opening), 'rows' => $rows, 'closing' => $balance, 'debit' => $debit, 'credit' => $credit];
    }

    /**
     * Sisa piutang per faktur pada tanggal tertentu: total − alokasi s.d. tanggal itu − retur s.d. tanggal itu.
     *
     * @param  list<int>|null  $branchIds
     * @return Collection<int, object{id: int, number: string, customer_id: int, date: string, due_date: string, outstanding: Money, days: int}>
     */
    public function openInvoices(CarbonImmutable $asOf, ?array $branchIds = null, ?int $customerId = null): Collection
    {
        $day = $asOf->toDateString();
        $morph = (new SalesInvoice)->getMorphClass();

        $allocations = DB::table('payment_allocations')
            ->selectRaw('invoice_id, SUM(amount) AS amount')
            ->where('invoice_type', $morph)
            ->where('is_posted', true)
            ->where('date', '<=', $day)
            ->groupBy('invoice_id');

        $returns = DB::table('sales_returns')
            ->selectRaw('sales_invoice_id, SUM(credited_to_invoice) AS amount')
            ->where('status', SalesDocumentStatus::Posted->value)
            ->where('date', '<=', $day)
            ->groupBy('sales_invoice_id');

        return SalesInvoice::query()
            ->toBase()
            ->leftJoinSub($allocations, 'alloc', 'alloc.invoice_id', '=', 'sales_invoices.id')
            ->leftJoinSub($returns, 'ret', 'ret.sales_invoice_id', '=', 'sales_invoices.id')
            ->where('sales_invoices.status', SalesDocumentStatus::Posted->value)
            ->where('sales_invoices.kind', '!=', SalesInvoiceKind::Cash->value)
            ->where('sales_invoices.date', '<=', $day)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('sales_invoices.branch_id', $branchIds))
            ->when($customerId !== null, fn ($query) => $query->where('sales_invoices.customer_id', $customerId))
            ->whereRaw('sales_invoices.total - COALESCE(alloc.amount, 0) - COALESCE(ret.amount, 0) > 0')
            ->orderBy('sales_invoices.due_date')
            ->orderBy('sales_invoices.id')
            ->get([
                'sales_invoices.id',
                'sales_invoices.number',
                'sales_invoices.customer_id',
                'sales_invoices.date',
                'sales_invoices.due_date',
                DB::raw('sales_invoices.total - COALESCE(alloc.amount, 0) - COALESCE(ret.amount, 0) AS outstanding'),
            ])
            ->map(function (object $row) use ($asOf): object {
                $row->outstanding = Money::of((string) $row->outstanding);
                $row->days = (int) CarbonImmutable::parse($row->due_date)->diffInDays($asOf, false);

                return $row;
            });
    }

    /**
     * Umur piutang per pelanggan (PRD 7.7): belum jatuh tempo, 1–30, 31–60, 61–90, > 90 hari lewat jatuh tempo.
     *
     * @param  list<int>|null  $branchIds
     * @return Collection<int, array{customer: Customer|null, buckets: array<string, Money>, total: Money}>
     */
    public function aging(CarbonImmutable $asOf, ?array $branchIds = null): Collection
    {
        $customers = Customer::query()->withTrashed()->get()->keyBy('id');

        return $this->openInvoices($asOf, $branchIds)
            ->groupBy('customer_id')
            ->map(function (Collection $invoices, int $customerId) use ($customers): array {
                $buckets = array_fill_keys(self::AGING_BUCKETS, Money::zero());

                foreach ($invoices as $invoice) {
                    $key = self::bucket($invoice->days);
                    $buckets[$key] = $buckets[$key]->plus($invoice->outstanding);
                }

                return ['customer' => $customers->get($customerId), 'buckets' => $buckets, 'total' => Money::sum($buckets)];
            })
            ->sortBy(fn (array $row): string => (string) $row['customer']?->name)
            ->values();
    }

    public static function bucket(int $daysOverdue): string
    {
        return match (true) {
            $daysOverdue <= 0 => 'current',
            $daysOverdue <= 30 => 'd1_30',
            $daysOverdue <= 60 => 'd31_60',
            $daysOverdue <= 90 => 'd61_90',
            default => 'over_90',
        };
    }
}
