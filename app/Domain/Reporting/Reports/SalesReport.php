<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan penjualan (PRD 12.2): per hari/bulan, pelanggan, produk, cabang, kasir (= pembuat faktur).
 * User tanpa hak laporan keuangan (Kasir) hanya melihat transaksi buatannya sendiri di cabangnya (D-103).
 */
final class SalesReport extends GroupedDocumentReport
{
    public static function key(): string
    {
        return 'penjualan';
    }

    public function title(): string
    {
        return __('reports.titles.sales');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::ReportSalesDaily->value);
    }

    public function groups(): array
    {
        return [
            'daily' => __('reports.groups.daily'),
            'monthly' => __('reports.groups.monthly'),
            'customer' => __('reports.groups.customer'),
            'product' => __('reports.groups.product'),
            'branch' => __('reports.groups.branch'),
            'cashier' => __('reports.groups.cashier'),
        ];
    }

    public static function ownTransactionsOnly(User $user): bool
    {
        return ! $user->can(Permission::ReportFinancialView->value);
    }

    protected function extraSubtitle(User $user): array
    {
        return self::ownTransactionsOnly($user) ? [__('reports.own_transactions', ['name' => $user->name])] : [];
    }

    protected function documentLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder
    {
        return SalesInvoiceLine::query()
            ->join('sales_invoices as d', 'd.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('d.status', 'posted')
            ->where('d.kind', '!=', SalesInvoiceKind::Opening->value)
            ->whereBetween('d.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('d.branch_id', $branchIds))
            ->when(self::ownTransactionsOnly($user), fn ($query) => $query->where('d.created_by', $user->getKey()));
    }

    protected function returnLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder
    {
        return SalesReturnLine::query()
            ->join('sales_returns as d', 'd.id', '=', 'sales_return_lines.sales_return_id')
            ->where('d.status', 'posted')
            ->whereBetween('d.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('d.branch_id', $branchIds))
            ->when(self::ownTransactionsOnly($user), fn ($query) => $query->where('d.created_by', $user->getKey()));
    }

    protected function groupExpression(string $group, string $lineTable): string
    {
        return $group === 'customer' ? 'd.customer_id' : 'd.created_by';
    }

    protected function partyLabels(string $group, array $keys): array
    {
        if ($group === 'customer') {
            return Customer::query()->withTrashed()->whereKey($keys)->get()->mapWithKeys(fn (Customer $customer): array => [$customer->id => "{$customer->code} · {$customer->name}"])->all();
        }

        return User::query()->whereKey(array_filter($keys))->pluck('name', 'id')->all() + ['' => __('reports.unknown_user')];
    }

    protected function documentCountLabel(): string
    {
        return __('reports.columns.invoices');
    }

    protected function amountLabel(): string
    {
        return __('reports.columns.sales');
    }
}
