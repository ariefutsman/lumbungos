<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Actions\ApplySupplierDepositAction as ApplySupplierDeposit;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Alokasikan uang muka" pembelian di halaman pembayaran supplier dan retur pembelian.
 */
final class ApplySupplierDepositAction
{
    public static function make(): Action
    {
        return Action::make('applySupplierDeposit')
            ->label(__('purchasing.deposit.apply'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (SupplierPayment|PurchaseReturn $record): bool => auth()->user()?->can('applyDeposit', $record) ?? false)
            ->modalHeading(__('purchasing.deposit.apply_heading'))
            ->modalDescription(fn (SupplierPayment|PurchaseReturn $record): string => __('purchasing.deposit.apply_description').' '.__('purchasing.deposit.remaining').': '.Rupiah::display($record->deposit_remaining).'.')
            ->schema(fn (SupplierPayment|PurchaseReturn $record): array => [
                DatePicker::make('date')
                    ->label(__('sales.fields.date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                    ->required(),
                Select::make('purchase_invoice_id')
                    ->label(__('sales.fields.invoice'))
                    ->options(fn (): array => PurchaseOptions::openInvoices($record->supplier_id))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state) use ($record): void {
                        $due = blank($state) ? null : PurchaseInvoice::query()->find((int) $state)?->amount_due;
                        $set('amount', $due === null ? null : ($due->isGreaterThan($record->deposit_remaining) ? $record->deposit_remaining : $due)->toDecimalString());
                    })
                    ->native(false),
                MoneyInput::make('amount')
                    ->label(__('sales.fields.amount'))
                    ->required()
                    ->visible(fn (Get $get): bool => filled($get('purchase_invoice_id'))),
            ])
            ->action(function (SupplierPayment|PurchaseReturn $record, array $data, Action $action): void {
                /** @var User $user */
                $user = auth()->user();
                $allocation = DomainAction::run(fn () => app(ApplySupplierDeposit::class)->execute($user, $record, $data));

                Notification::make()->success()->title(__('purchasing.deposit.applied', ['number' => $allocation->invoice?->number]))->send();
                $record->refresh();
            });
    }
}
