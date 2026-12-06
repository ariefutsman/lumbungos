<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Actions\ApplyCustomerDepositAction;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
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
 * Aksi "Alokasikan uang muka" (D-059) di halaman penerimaan dan retur penjualan.
 */
final class ApplyDepositAction
{
    public static function make(): Action
    {
        return Action::make('applyDeposit')
            ->label(__('sales.deposit.apply'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (Payment|SalesReturn $record): bool => auth()->user()?->can('applyDeposit', $record) ?? false)
            ->modalHeading(__('sales.deposit.apply_heading'))
            ->modalDescription(fn (Payment|SalesReturn $record): string => __('sales.deposit.apply_description').' '.__('sales.deposit.remaining').': '.Rupiah::display($record->deposit_remaining).'.')
            ->schema(fn (Payment|SalesReturn $record): array => [
                DatePicker::make('date')
                    ->label(__('sales.fields.date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                    ->required(),
                Select::make('sales_invoice_id')
                    ->label(__('sales.fields.invoice'))
                    ->options(fn (): array => SalesOptions::openInvoices($record->customer_id))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state) use ($record): void {
                        $due = blank($state) ? null : SalesInvoice::query()->find((int) $state)?->amount_due;
                        $set('amount', $due === null ? null : ($due->isGreaterThan($record->deposit_remaining) ? $record->deposit_remaining : $due)->toDecimalString());
                    })
                    ->native(false),
                MoneyInput::make('amount')
                    ->label(__('sales.fields.amount'))
                    ->required()
                    ->visible(fn (Get $get): bool => filled($get('sales_invoice_id'))),
            ])
            ->action(function (Payment|SalesReturn $record, array $data, Action $action): void {
                /** @var User $user */
                $user = auth()->user();
                $allocation = DomainAction::run(fn () => app(ApplyCustomerDepositAction::class)->execute($user, $record, $data));

                Notification::make()->success()->title(__('sales.deposit.applied', ['number' => $allocation->invoice?->number]))->send();
                $record->refresh();
            });
    }
}
