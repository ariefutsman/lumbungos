<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Actions\VoidDepositAllocationAction as VoidDepositAllocation;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Void alokasi uang muka" (D-089) di penerimaan, retur penjualan, pembayaran supplier, dan retur pembelian.
 */
final class VoidDepositAllocationAction
{
    public static function make(): Action
    {
        return Action::make('voidDeposit')
            ->label(__('void.deposit.action'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->outlined()
            ->visible(fn (Payment|SalesReturn|PurchaseReturn $record): bool => auth()->user()?->can('voidDeposit', $record) ?? false)
            ->modalHeading(__('void.deposit.heading'))
            ->modalDescription(__('void.deposit.description'))
            ->modalSubmitActionLabel(__('void.action'))
            ->schema(fn (Payment|SalesReturn|PurchaseReturn $record): array => [
                Select::make('allocation_id')
                    ->label(__('void.deposit.allocation'))
                    ->options(fn (): array => $record->depositAllocations()->with('invoice')->get()
                        ->mapWithKeys(fn (PaymentAllocation $allocation): array => [$allocation->id => __('void.deposit.option', [
                            'invoice' => $allocation->invoice?->getAttribute('number'),
                            'date' => $allocation->date->format('d/m/Y'),
                            'amount' => Rupiah::display($allocation->amount),
                        ])])
                        ->all())
                    ->required()
                    ->native(false),
                Textarea::make('reason')
                    ->label(__('void.reason'))
                    ->required()
                    ->maxLength(DocumentVoider::REASON_MAX),
            ])
            ->action(function (Payment|SalesReturn|PurchaseReturn $record, array $data): void {
                /** @var User $user */
                $user = auth()->user();
                $allocation = $record->depositAllocations()->findOrFail((int) $data['allocation_id']);
                $voided = DomainAction::run(fn () => app(VoidDepositAllocation::class)->execute($user, $allocation, (string) $data['reason']));

                Notification::make()->success()->title(__('void.deposit.done', ['invoice' => $voided->invoice?->getAttribute('number')]))->send();
                $record->refresh();
            });
    }
}
