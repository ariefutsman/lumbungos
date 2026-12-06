<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Saldo kas & bank real-time per rekening dan cabang (PRD 7.4), dibaca dari buku besar (jurnal posted/void).
 */
final class CashBalanceService
{
    public function __construct(private readonly BranchAccess $branchAccess) {}

    /**
     * @param  int|null  $branchId  saring satu cabang; null = semua cabang yang boleh diakses
     * @return array{rows: list<array{cash_bank_account_id: int, account_id: int, code: string, name: string, type: string, branch_id: int|null, branch: string|null, balance: Money}>, total: Money}
     */
    public function balances(User $user, CarbonImmutable $asOf, ?int $branchId = null): array
    {
        $allowed = $this->branchAccess->branchIdsFor($user);
        $branchIds = $branchId !== null ? [$branchId] : $allowed;

        if ($branchId !== null && $allowed !== null && ! in_array($branchId, $allowed, true)) {
            return ['rows' => [], 'total' => Money::zero()];
        }

        $accounts = CashBankAccount::query()
            ->accessibleBy($user)
            ->when($branchId !== null, fn ($query) => $query->where(fn ($inner) => $inner->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->with('account')
            ->get()
            ->filter(fn (CashBankAccount $cash): bool => $cash->account !== null)
            ->sortBy(fn (CashBankAccount $cash): string => $cash->account->code)
            ->values();

        $sums = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->whereIn('journal_lines.account_id', $accounts->pluck('account_id')->all())
            ->where('journal_lines.date', '<=', $asOf->toDateString())
            ->when($branchIds !== null, fn ($query) => $query->whereIn('journal_lines.branch_id', $branchIds))
            ->groupBy('journal_lines.account_id', 'journal_lines.branch_id')
            ->get(['journal_lines.account_id', 'journal_lines.branch_id', DB::raw('SUM(journal_lines.debit - journal_lines.credit) AS balance')])
            ->groupBy('account_id');

        $branches = Branch::query()->pluck('name', 'id');
        $rows = [];
        $total = Money::zero();

        foreach ($accounts as $cash) {
            $lines = $sums->get($cash->account_id, collect())->sortBy(fn (object $row): int => (int) $row->branch_id);

            if ($lines->isEmpty()) {
                $lines = collect([(object) ['branch_id' => $cash->branch_id, 'balance' => '0']]);
            }

            foreach ($lines as $line) {
                $balance = Money::of((string) $line->balance);
                $total = $total->plus($balance);
                $rows[] = [
                    'cash_bank_account_id' => $cash->id,
                    'account_id' => $cash->account_id,
                    'code' => $cash->account->code,
                    'name' => $cash->account->name,
                    'type' => $cash->type->label(),
                    'branch_id' => $line->branch_id === null ? null : (int) $line->branch_id,
                    'branch' => $line->branch_id === null ? null : $branches->get($line->branch_id),
                    'balance' => $balance,
                ];
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Saldo satu rekening di satu cabang (untuk info di form).
     */
    public function balanceOf(int $accountId, ?int $branchId, CarbonImmutable $asOf): Money
    {
        $value = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->where('journal_lines.account_id', $accountId)
            ->where('journal_lines.date', '<=', $asOf->toDateString())
            ->when($branchId !== null, fn ($query) => $query->where('journal_lines.branch_id', $branchId))
            ->value(DB::raw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0)'));

        return Money::of((string) $value);
    }
}
