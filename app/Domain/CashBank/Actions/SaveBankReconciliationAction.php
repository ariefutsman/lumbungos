<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\ReconciliationService;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Simpan rekonsiliasi bank (D-096): dihitung ulang di server dan hanya disimpan bila selisihnya nol.
 */
final class SaveBankReconciliationAction
{
    public function __construct(private readonly ReconciliationService $service) {}

    public function execute(User $actor, int $cashBankAccountId, string $date, Money|string|null $bankBalance = null, ?string $notes = null): BankReconciliation
    {
        if (! $actor->can(Permission::BankReconcile->value)) {
            throw BankException::make('forbidden');
        }

        $cashBank = CashBankAccount::query()->accessibleBy($actor)->find($cashBankAccountId) ?? throw BankException::make('bank_account_invalid');

        try {
            $day = CarbonImmutable::parse($date)->startOfDay();
        } catch (Throwable) {
            throw BankException::make('date_invalid');
        }

        return DB::transaction(function () use ($cashBank, $day, $bankBalance, $notes): BankReconciliation {
            CashBankAccount::query()->whereKey($cashBank->id)->lockForUpdate()->first();

            $report = $this->service->report($cashBank, $day, $bankBalance);

            if ($report->bankBalance === null) {
                throw BankException::make('bank_balance_required');
            }

            if (! $report->isBalanced()) {
                throw BankException::make('not_balanced', ['difference' => $report->difference()?->toDecimalString()]);
            }

            if (BankReconciliation::query()->where('cash_bank_account_id', $cashBank->id)->whereDate('date', $day)->exists()) {
                throw BankException::make('already_reconciled');
            }

            return BankReconciliation::query()->create([
                'cash_bank_account_id' => $cashBank->id,
                'date' => $day,
                'bank_balance' => $report->bankBalance,
                'book_balance' => $report->bookBalance,
                'bank_only_in' => $report->bankOnlyIn,
                'bank_only_out' => $report->bankOnlyOut,
                'book_only_in' => $report->bookOnlyIn,
                'book_only_out' => $report->bookOnlyOut,
                'difference' => Money::zero(),
                'notes' => filled($notes) ? mb_substr($notes, 0, 500) : null,
            ]);
        });
    }
}
