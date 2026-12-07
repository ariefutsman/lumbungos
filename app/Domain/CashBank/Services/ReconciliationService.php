<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\DTOs\ReconciliationReport;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rekonsiliasi bank (PRD 10.2, D-096).
 *
 * - Saldo bank: saldo baris mutasi terakhir s.d. tanggal (bila file punya kolom saldo), atau diisi manual.
 * - Saldo buku: saldo akun COA rekening di buku besar, semua cabang.
 * - Hanya di bank: baris mutasi s.d. tanggal yang belum cocok (yang diabaikan tidak dihitung).
 * - Hanya di buku: baris jurnal kandidat yang belum cocok, sejak tanggal mutasi pertama rekening itu s.d. tanggal.
 */
final class ReconciliationService
{
    public function __construct(
        private readonly BankMatcher $matcher,
        private readonly CurrentCompany $company,
    ) {}

    public function report(CashBankAccount $cashBank, CarbonImmutable $date, Money|string|null $manualBankBalance = null): ReconciliationReport
    {
        $this->matcher->releaseStale($cashBank->id);
        $asOf = $date->toDateString();

        $lines = BankStatementLine::query()->where('cash_bank_account_id', $cashBank->id);
        $first = (clone $lines)->min('date');
        $firstDate = $first === null ? null : CarbonImmutable::parse($first);

        $bankOnly = (clone $lines)
            ->where('date', '<=', $asOf)
            ->where('status', BankLineStatus::Unmatched->value)
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $bookOnly = $firstDate === null || $firstDate->greaterThan($date)
            ? collect()
            : $this->matcher->candidateQuery($cashBank->account_id)
                ->whereBetween('journal_lines.date', [$firstDate->toDateString(), $asOf])
                ->orderBy('journal_lines.date')
                ->orderBy('journal_lines.id')
                ->with('journal')
                ->get();

        $statementBalance = $this->statementBalance($cashBank->id, $date);
        $manual = blank($manualBankBalance) ? null : Money::of($manualBankBalance);

        return new ReconciliationReport(
            cashBank: $cashBank,
            date: $date,
            bankBalance: $manual ?? $statementBalance,
            bankBalanceFromStatement: $manual === null && $statementBalance !== null,
            bookBalance: $this->bookBalance($cashBank->account_id, $date),
            bankOnly: $bankOnly,
            bookOnly: $bookOnly,
            bankOnlyIn: Money::sum($bankOnly->map(fn (BankStatementLine $line): Money => $line->amount_in)),
            bankOnlyOut: Money::sum($bankOnly->map(fn (BankStatementLine $line): Money => $line->amount_out)),
            bookOnlyIn: Money::sum($bookOnly->map(fn (JournalLine $line): Money => $line->debit)),
            bookOnlyOut: Money::sum($bookOnly->map(fn (JournalLine $line): Money => $line->credit)),
            firstStatementDate: $firstDate,
        );
    }

    public function bookBalance(int $accountId, CarbonImmutable $date): Money
    {
        $sum = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.company_id', $this->company->getOrFail()->getKey())
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->where('journal_lines.account_id', $accountId)
            ->where('journal_lines.date', '<=', $date->toDateString())
            ->value(DB::raw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0)'));

        return Money::of((string) $sum);
    }

    /**
     * Saldo akhir menurut bank pada tanggal terakhir yang punya mutasi bersaldo. Dalam satu tanggal, baris akhirnya
     * adalah baris yang saldonya tidak menjadi saldo-sebelum baris lain (urutan file bisa naik atau turun).
     */
    public function statementBalance(int $cashBankAccountId, CarbonImmutable $date): ?Money
    {
        $lastDate = BankStatementLine::query()
            ->where('cash_bank_account_id', $cashBankAccountId)
            ->whereNotNull('balance')
            ->where('date', '<=', $date->toDateString())
            ->max('date');

        if ($lastDate === null) {
            return null;
        }

        $lines = BankStatementLine::query()
            ->where('cash_bank_account_id', $cashBankAccountId)
            ->whereNotNull('balance')
            ->whereDate('date', $lastDate)
            ->orderByDesc('bank_statement_id')
            ->orderByDesc('row_number')
            ->get();

        $previous = $lines->map(fn (BankStatementLine $line): string => $line->balance->minus($line->amount_in)->plus($line->amount_out)->toDecimalString());
        $last = $lines->first(fn (BankStatementLine $line): bool => ! $previous->contains($line->balance->toDecimalString()))
            ?? $lines->first();

        return $last->balance;
    }
}
