<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransactionLine;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\SalesDocumentLinks;
use App\Filament\Support\VoidInfoEntries;
use App\Support\Formatting\Rupiah;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Halaman lihat kas masuk, kas keluar, dan transfer.
 */
final class CashTransactionInfolist
{
    public static function configure(Schema $schema, CashTransactionType $type): Schema
    {
        $transfer = $type === CashTransactionType::Transfer;

        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('number')
                            ->label(__('sales.fields.number'))
                            ->state(fn (CashTransaction $record): string => $record->displayNumber()),
                        TextEntry::make('date')
                            ->label(__('sales.fields.date'))
                            ->date('d/m/Y'),
                        TextEntry::make('status')
                            ->label(__('sales.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                            ->color(fn (SalesDocumentStatus $state): string => $state->color()),
                        TextEntry::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->placeholder('–'),
                        TextEntry::make('branch.name')
                            ->label(__($transfer ? 'cash.fields.from_branch' : 'sales.fields.branch')),
                        TextEntry::make('cashBankAccount.account.name')
                            ->label(__($transfer ? 'cash.fields.from_account' : 'cash.fields.cash_bank_account')),
                        ...($transfer ? [
                            TextEntry::make('toBranch.name')
                                ->label(__('cash.fields.to_branch')),
                            TextEntry::make('toCashBankAccount.account.name')
                                ->label(__('cash.fields.to_account')),
                        ] : [
                            TextEntry::make('counterparty')
                                ->label(__('cash.fields.counterparty'))
                                ->state(fn (CashTransaction $record): ?string => $record->counterpartyName())
                                ->placeholder('–'),
                            TextEntry::make('source')
                                ->label(__('cash.refund.source'))
                                ->state(fn (CashTransaction $record): ?string => $record->source?->getAttribute('number'))
                                ->url(fn (CashTransaction $record): ?string => SalesDocumentLinks::url($record->source))
                                ->visible(fn (CashTransaction $record): bool => $record->isRefund()),
                        ]),
                        TextEntry::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->placeholder('–')
                            ->columnSpan(2),
                        TextEntry::make('journal.number')
                            ->label(__('sales.fields.journal'))
                            ->url(fn (CashTransaction $record): ?string => $record->journal_id !== null && (auth()->user()?->can(Permission::JournalView->value) ?? false)
                                ? JournalResource::getUrl('view', ['record' => $record->journal_id])
                                : null)
                            ->visible(fn (CashTransaction $record): bool => ! $record->isDraft()),
                        TextEntry::make('poster.name')
                            ->label(__('sales.fields.posted_by'))
                            ->visible(fn (CashTransaction $record): bool => ! $record->isDraft()),
                        ...VoidInfoEntries::make(),
                    ]),
                Section::make(__('cash.fields.lines'))
                    ->columnSpanFull()
                    ->visible(! $transfer)
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (CashTransaction $record): array => self::linesData($record)),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('cash.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->columnStart(['lg' => 4])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (CashTransaction $record): array => ['rows' => self::totals($record)]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(CashTransaction $record): array
    {
        $out = $record->type === CashTransactionType::Out;
        $taxed = $out && ($record->vat_rate_id !== null || $record->withholding_rate_id !== null);

        return [
            'compact' => true,
            'columns' => array_filter([
                'account' => ['label' => __('cash.fields.account')],
                'description' => ['label' => __('cash.fields.description')],
                'amount' => ['label' => __('cash.fields.amount'), 'numeric' => true],
                'vat' => $taxed && $record->vat_rate_id !== null ? ['label' => __('cash.fields.vat'), 'numeric' => true] : null,
                'withholding' => $taxed && $record->withholding_rate_id !== null ? ['label' => __('cash.fields.withholding'), 'numeric' => true] : null,
            ]),
            'rows' => $record->lines()->with('account')->get()->map(fn (CashTransactionLine $line): array => [
                'account' => $line->account->label(),
                'description' => $line->description,
                'amount' => Rupiah::display($line->amount),
                'vat' => $line->is_vat_applicable ? Rupiah::display($line->vat) : '–',
                'withholding' => $line->is_withholding_applicable ? Rupiah::display($line->withholding) : '–',
            ])->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(CashTransaction $record): array
    {
        if ($record->type === CashTransactionType::Transfer) {
            $rows = [['label' => __('cash.fields.transfer_amount'), 'value' => Rupiah::display($record->amount), 'strong' => true]];

            if ($record->fee->isPositive()) {
                $rows[] = ['label' => __('cash.fields.fee'), 'value' => Rupiah::display($record->fee)];
                $rows[] = ['label' => __('cash.fields.total_out'), 'value' => Rupiah::display($record->amount->plus($record->fee))];
            }

            return $rows;
        }

        return CashTransactionForm::summary(
            $record->type,
            ['dpp' => $record->dpp, 'vat' => $record->vat, 'withholding' => $record->withholding, 'amount' => $record->amount],
            $record->vat_rate_id !== null ? $record->vatRate?->effectiveRateLabel() : null,
            $record->withholding_rate_id !== null ? $record->withholdingRate?->effectiveRateLabel() : null,
        );
    }
}
