<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Inventory\Models\Product;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Models\Branch;
use App\Models\User;
use App\Support\Formatting\TanggalIndonesia;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ringkasan dokumen posted (penjualan/pembelian) per kelompok: DPP setelah diskon, tanpa PPN,
 * dikurangi retur pada tanggal returnya (D-103). Dokumen saldo awal tidak dihitung.
 */
abstract class GroupedDocumentReport extends AbstractReport
{
    /**
     * @return array<string, string> kunci kelompok → label
     */
    abstract public function groups(): array;

    /**
     * Baris dokumen + header beralias `d` dalam rentang & cakupan filter.
     *
     * @param  list<int>|null  $branchIds
     * @return Builder<Model>
     */
    abstract protected function documentLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder;

    /**
     * @param  list<int>|null  $branchIds
     * @return Builder<Model>
     */
    abstract protected function returnLines(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, User $user): Builder;

    /** Kolom/ekspresi pengelompokan untuk kelompok non-standar (pihak, kasir). */
    abstract protected function groupExpression(string $group, string $lineTable): string;

    /**
     * @param  list<int|string>  $keys
     * @return array<int|string, string>
     */
    abstract protected function partyLabels(string $group, array $keys): array;

    abstract protected function documentCountLabel(): string;

    abstract protected function amountLabel(): string;

    /**
     * @return list<string>
     */
    protected function extraSubtitle(User $user): array
    {
        return [];
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $group = array_key_exists((string) $filters->string('group'), $this->groups()) ? (string) $filters->string('group') : array_key_first($this->groups());
        $branchIds = $filters->branchScope($user);
        $isProduct = $group === 'product';

        $documents = $this->documentLines($from, $until, $branchIds, $user);
        $lineTable = $documents->getModel()->getTable();
        $sales = $documents
            ->groupByRaw($this->expression($group, $lineTable))
            ->selectRaw($this->expression($group, $lineTable).' AS group_key')
            ->selectRaw('COUNT(DISTINCT d.id) AS documents, SUM('.$lineTable.'.dpp) AS amount, SUM('.$lineTable.'.base_quantity) AS quantity')
            ->toBase()
            ->get()
            ->keyBy('group_key');

        $returns = $this->returnLines($from, $until, $branchIds, $user);
        $returnTable = $returns->getModel()->getTable();
        $returned = $returns
            ->groupByRaw($this->expression($group, $returnTable))
            ->selectRaw($this->expression($group, $returnTable).' AS group_key')
            ->selectRaw('SUM('.$returnTable.'.dpp) AS amount, SUM('.$returnTable.'.base_quantity) AS quantity')
            ->toBase()
            ->get()
            ->keyBy('group_key');

        $keys = array_values(array_unique([...$sales->keys()->all(), ...$returned->keys()->all()]));
        $labels = $this->labels($group, $keys);
        $rows = [];
        $totals = ['documents' => 0, 'amount' => Money::zero(), 'returns' => Money::zero(), 'net' => Money::zero()];

        foreach ($keys as $key) {
            $amount = Money::of((string) ($sales[$key]->amount ?? '0'));
            $returnAmount = Money::of((string) ($returned[$key]->amount ?? '0'));
            $net = $amount->minus($returnAmount);
            $count = (int) ($sales[$key]->documents ?? 0);
            $quantity = BigDecimal::of((string) ($sales[$key]->quantity ?? '0'))->minus((string) ($returned[$key]->quantity ?? '0'));

            $cells = [$labels[$key] ?? (string) $key, $count];

            if ($isProduct) {
                $cells[] = Decimal::display($quantity).' '.($labels['unit:'.$key] ?? '');
            }

            $rows[] = ['sort' => in_array($group, ['daily', 'monthly'], true) ? (string) $key : $net->negated()->toDecimalString(), 'cells' => [...$cells, $amount, $returnAmount, $net]];
            $totals['documents'] += $count;
            $totals['amount'] = $totals['amount']->plus($amount);
            $totals['returns'] = $totals['returns']->plus($returnAmount);
            $totals['net'] = $totals['net']->plus($net);
        }

        usort($rows, fn (array $a, array $b): int => in_array($group, ['daily', 'monthly'], true)
            ? strcmp($a['sort'], $b['sort'])
            : (BigDecimal::of($a['sort'])->compareTo($b['sort']) ?: strcmp((string) $a['cells'][0], (string) $b['cells'][0])));

        $columns = [ReportColumn::text($this->groups()[$group]), ReportColumn::integer($this->documentCountLabel())];

        if ($isProduct) {
            $columns[] = ReportColumn::text(__('reports.columns.net_quantity'));
        }

        $columns = [...$columns, ReportColumn::money($this->amountLabel()), ReportColumn::money(__('reports.columns.returns')), ReportColumn::money(__('reports.columns.net'))];
        $reportRows = array_map(fn (array $row): ReportRow => new ReportRow($row['cells']), $rows);

        if ($rows !== []) {
            $reportRows[] = ReportRow::total([__('accounting.reports.total'), $totals['documents'], ...($isProduct ? [null] : []), $totals['amount'], $totals['returns'], $totals['net']]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user), __('reports.grouped_by', ['group' => mb_strtolower($this->groups()[$group])]), ...$this->extraSubtitle($user)],
            sections: [new ReportSection(null, $columns, $reportRows, note: __('reports.document_basis_note'))],
        );
    }

    /**
     * @param  list<int|string>  $keys
     * @return array<int|string, string> id → label, 'unit:id' → kode satuan dasar
     */
    private function productLabels(array $keys): array
    {
        $labels = [];

        foreach (Product::query()->withTrashed()->with('baseUnit')->whereKey($keys)->get() as $product) {
            $labels[$product->id] = $product->label();
            $labels['unit:'.$product->id] = (string) $product->baseUnit?->code;
        }

        return $labels;
    }

    private function expression(string $group, string $lineTable): string
    {
        return match ($group) {
            'daily' => 'd.date',
            'monthly' => "to_char(d.date, 'YYYY-MM')",
            'product' => $lineTable.'.product_id',
            'branch' => 'd.branch_id',
            default => $this->groupExpression($group, $lineTable),
        };
    }

    /**
     * @param  list<int|string>  $keys
     * @return array<int|string, string>
     */
    private function labels(string $group, array $keys): array
    {
        return match ($group) {
            'daily' => collect($keys)->mapWithKeys(fn ($key): array => [$key => CarbonImmutable::parse((string) $key)->format('d/m/Y')])->all(),
            'monthly' => collect($keys)->mapWithKeys(fn ($key): array => [$key => TanggalIndonesia::period(CarbonImmutable::parse($key.'-01'))])->all(),
            'branch' => Branch::query()->whereKey($keys)->get()->mapWithKeys(fn (Branch $branch): array => [$branch->id => "{$branch->code} · {$branch->name}"])->all(),
            'product' => $this->productLabels($keys),
            default => $this->partyLabels($group, $keys),
        };
    }
}
