<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts\Schemas;

use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Filament\Resources\Concerns\SalesDocumentInfolist;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ReceiptInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        ...SalesDocumentInfolist::header(),
                        TextEntry::make('branch.name')
                            ->label(__('sales.fields.branch')),
                        TextEntry::make('cashBankAccount.account.name')
                            ->label(__('sales.fields.cash_bank_account')),
                        TextEntry::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->placeholder('–'),
                        ...SalesDocumentInfolist::footer(),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('sales.fields.allocations'))
                            ->columnSpan(['lg' => 3])
                            ->schema([
                                View::make('filament.inventory.document-lines')
                                    ->viewData(fn (Payment $record): array => self::allocationsData($record)),
                            ]),
                        Section::make(__('sales.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (Payment $record): array => ['rows' => self::totals($record)]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function allocationsData(Payment $record): array
    {
        $allocations = $record->allocations()->with('invoice')->get();

        return [
            'compact' => true,
            'columns' => array_filter([
                'date' => ['label' => __('sales.fields.date')],
                'invoice' => ['label' => __('sales.fields.invoice')],
                'kind' => ['label' => __('sales.fields.description')],
                'withholding' => $allocations->contains(fn (PaymentAllocation $allocation): bool => $allocation->withholding->isPositive())
                    ? ['label' => __('sales.fields.allocation_withholding'), 'numeric' => true]
                    : null,
                'amount' => ['label' => __('sales.fields.allocation_amount'), 'numeric' => true],
            ]),
            'rows' => $allocations->map(fn (PaymentAllocation $allocation): array => [
                'date' => $allocation->date->format('d/m/Y'),
                'invoice' => $allocation->invoice?->getAttribute('number'),
                'kind' => __('sales.allocation_kind.'.$allocation->kind->value),
                'withholding' => $allocation->withholding->isZero() ? '–' : Rupiah::display($allocation->withholding),
                'amount' => Rupiah::display($allocation->amount),
            ])->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(Payment $record): array
    {
        $allocations = $record->allocations()->where('kind', AllocationKind::Payment->value)->get();
        $allocated = Money::sum($allocations->map(fn (PaymentAllocation $allocation): Money => $allocation->amount));
        $withholding = Money::sum($allocations->map(fn (PaymentAllocation $allocation): Money => $allocation->withholding));

        $rows = [
            ['label' => __('sales.fields.received_amount'), 'value' => Rupiah::display($record->amount), 'strong' => true],
            ['label' => __('sales.fields.allocated_total'), 'value' => Rupiah::display($allocated)],
        ];

        if ($withholding->isPositive()) {
            $rows[] = ['label' => __('sales.fields.allocation_withholding'), 'value' => Rupiah::display($withholding)];
        }

        $rows[] = ['label' => __('sales.fields.deposit_amount'), 'value' => Rupiah::display($record->amount->minus($allocated->minus($withholding)))];

        if ($record->isPosted() && $record->deposit_amount->isPositive()) {
            $rows[] = ['label' => __('sales.deposit.remaining'), 'value' => Rupiah::display($record->deposit_remaining), 'strong' => true];
        }

        return $rows;
    }
}
