<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\CashBank\Actions\RefundDepositAction as RefundDeposit;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesReturn;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Kembalikan uang muka" (D-085) di penerimaan, retur penjualan, pembayaran supplier, dan retur pembelian.
 */
final class RefundDepositAction
{
    public static function make(): Action
    {
        return Action::make('refundDeposit')
            ->label(__('cash.refund.action'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('gray')
            ->visible(fn (Payment|SalesReturn|PurchaseReturn $record): bool => auth()->user()?->can('refundDeposit', [CashTransaction::class, $record]) ?? false)
            ->modalHeading(__('cash.refund.heading'))
            ->modalDescription(fn (Payment|SalesReturn|PurchaseReturn $record): string => __(
                self::fromSupplier($record) ? 'cash.refund.description_supplier' : 'cash.refund.description_customer',
                ['remaining' => Rupiah::display($record->deposit_remaining)],
            ))
            ->fillForm(fn (Payment|SalesReturn|PurchaseReturn $record): array => [
                'date' => app(PeriodService::class)->today()->toDateString(),
                'amount' => $record->deposit_remaining->toDecimalString(),
            ])
            ->schema(fn (Payment|SalesReturn|PurchaseReturn $record): array => [
                DatePicker::make('date')
                    ->label(__('sales.fields.date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required(),
                Select::make('cash_bank_account_id')
                    ->label(__('cash.fields.cash_bank_account'))
                    ->options(fn (): array => SalesOptions::cashAccounts($record->branch_id))
                    ->required()
                    ->native(false),
                MoneyInput::make('amount')
                    ->label(__('cash.fields.amount'))
                    ->required(),
                Textarea::make('notes')
                    ->label(__('sales.fields.notes'))
                    ->rows(2)
                    ->maxLength(1000),
            ])
            ->action(function (Payment|SalesReturn|PurchaseReturn $record, array $data): void {
                /** @var User $user */
                $user = auth()->user();
                $refund = DomainAction::run(fn () => app(RefundDeposit::class)->execute($user, $record, $data));

                Notification::make()->success()->title(__('cash.refund.done', ['number' => $refund->number]))->send();
                $record->refresh();
            });
    }

    private static function fromSupplier(Payment|SalesReturn|PurchaseReturn $record): bool
    {
        return $record instanceof SupplierPayment || $record instanceof PurchaseReturn;
    }
}
