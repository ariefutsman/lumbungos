<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan pembelian (PRD 12.2): per hari/bulan, supplier, produk. Hak akses mengikuti modul pembelian.
 */
final class PurchaseReport extends GroupedDocumentReport
{
    public static function key(): string
    {
        return 'pembelian';
    }

    public function title(): string
    {
        return __('reports.titles.purchases');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::PurchaseView->value);
    }

    public function groups(): array
    {
        return [
            'daily' => __('reports.groups.daily'),
            'monthly' => __('reports.groups.monthly'),
            'supplier' => __('reports.groups.supplier'),
            'product' => __('reports.groups.product'),
        ];
    }

    protected function documentLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder
    {
        return PurchaseInvoiceLine::query()
            ->join('purchase_invoices as d', 'd.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
            ->where('d.status', 'posted')
            ->where('d.kind', '!=', PurchaseInvoiceKind::Opening->value)
            ->whereBetween('d.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('d.branch_id', $branchIds));
    }

    protected function returnLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder
    {
        return PurchaseReturnLine::query()
            ->join('purchase_returns as d', 'd.id', '=', 'purchase_return_lines.purchase_return_id')
            ->where('d.status', 'posted')
            ->whereBetween('d.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('d.branch_id', $branchIds));
    }

    protected function groupExpression(string $group, string $lineTable): string
    {
        return 'd.supplier_id';
    }

    protected function partyLabels(string $group, array $keys): array
    {
        return Supplier::query()->withTrashed()->whereKey($keys)->get()->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => "{$supplier->code} · {$supplier->name}"])->all();
    }

    protected function documentCountLabel(): string
    {
        return __('reports.columns.invoices');
    }

    protected function amountLabel(): string
    {
        return __('reports.columns.purchases');
    }
}
