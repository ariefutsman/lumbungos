<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pencocokan baris mutasi bank dengan baris jurnal di akun bank (D-095).
 *
 * - Kandidat: baris jurnal berstatus posted (bukan pembalik, bukan saldo awal) pada akun COA rekening itu,
 *   nominal & arah sama (uang masuk = debit), dan belum dicocokkan ke baris mutasi lain.
 * - Otomatis: selisih tanggal maksimal 3 hari, tanggal terdekat; bila dua kandidat sama dekat, dibiarkan untuk manual.
 * - Kecocokan dengan jurnal yang kemudian di-void dilepas kembali (status belum cocok).
 */
final class BankMatcher
{
    public const AUTO_DAYS = 3;

    /**
     * Kandidat jurnal untuk satu baris mutasi, urut tanggal terdekat.
     *
     * @return Collection<int, JournalLine>
     */
    public function candidates(BankStatementLine $line, ?int $days = null, int $limit = 50): Collection
    {
        $accountId = (int) CashBankAccount::withTrashed()->whereKey($line->cash_bank_account_id)->value('account_id');
        $date = $line->date->toDateString();

        return $this->candidateQuery($accountId)
            ->where($line->isIncoming() ? 'journal_lines.debit' : 'journal_lines.credit', $line->amount()->toDecimalString())
            ->when($days !== null, fn (Builder $query) => $query->whereBetween('journal_lines.date', [
                $line->date->subDays($days)->toDateString(),
                $line->date->addDays($days)->toDateString(),
            ]))
            ->orderByRaw('ABS(journal_lines.date - ?::date), journal_lines.id', [$date])
            ->limit($limit)
            ->with('journal')
            ->get();
    }

    /**
     * Baris jurnal yang bisa dicocokkan pada akun COA tertentu.
     *
     * @return Builder<JournalLine>
     */
    public function candidateQuery(int $accountId): Builder
    {
        return JournalLine::query()
            ->select('journal_lines.*')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.account_id', $accountId)
            ->where('journals.status', JournalStatus::Posted->value)
            ->whereNotIn('journals.origin', [JournalOrigin::Reversal->value, JournalOrigin::OpeningBalance->value])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('bank_statement_lines')
                ->whereColumn('bank_statement_lines.journal_line_id', 'journal_lines.id'));
    }

    /**
     * Cocokkan otomatis semua baris yang belum cocok pada satu rekening.
     *
     * @return int jumlah baris yang berhasil dicocokkan
     */
    public function autoMatch(CashBankAccount $cashBank): int
    {
        return DB::transaction(function () use ($cashBank): int {
            $this->releaseStale($cashBank->id);

            $matched = 0;
            $lines = BankStatementLine::query()
                ->where('cash_bank_account_id', $cashBank->id)
                ->where('status', BankLineStatus::Unmatched->value)
                ->orderBy('date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lines as $line) {
                $candidates = $this->candidates($line, self::AUTO_DAYS, 2);
                $first = $candidates->first();

                if ($first === null) {
                    continue;
                }

                $second = $candidates->get(1);

                if ($second !== null && abs($second->date->diffInDays($line->date)) === abs($first->date->diffInDays($line->date))) {
                    continue;
                }

                $this->attach($line, $first, BankLineStatus::Matched, null);
                $matched++;
            }

            $this->refreshStatements($cashBank->id);

            return $matched;
        });
    }

    /**
     * Cocokkan manual satu baris mutasi dengan satu baris jurnal (tanggal boleh berbeda, nominal & arah harus sama).
     */
    public function match(User $actor, BankStatementLine $line, int $journalLineId): BankStatementLine
    {
        return DB::transaction(function () use ($actor, $line, $journalLineId): BankStatementLine {
            $line = $this->lockUnmatched($line);
            $journalLine = $this->candidates($line, limit: 1000)->firstWhere('id', $journalLineId)
                ?? throw BankException::make('candidate_invalid');

            $this->attach($line, $journalLine, BankLineStatus::Matched, $actor);
            $this->refreshStatements($line->cash_bank_account_id);

            return $line;
        });
    }

    public function attach(BankStatementLine $line, JournalLine $journalLine, BankLineStatus $status, ?User $actor): void
    {
        $journal = $journalLine->journal;

        $line->forceFill([
            'status' => $status,
            'journal_line_id' => $journalLine->id,
            'source_type' => $journal?->source_type ?? $journal?->getMorphClass(),
            'source_id' => $journal?->source_id ?? $journal?->getKey(),
            'matched_by' => $actor?->getKey(),
            'matched_at' => now(),
        ])->save();
    }

    public function unmatch(BankStatementLine $line): BankStatementLine
    {
        return DB::transaction(function () use ($line): BankStatementLine {
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->getKey());

            if (! $line->status->isMatched()) {
                throw BankException::make('not_matched');
            }

            $this->detach($line);
            $this->refreshStatements($line->cash_bank_account_id);

            return $line;
        });
    }

    public function ignore(BankStatementLine $line, bool $ignore): BankStatementLine
    {
        return DB::transaction(function () use ($line, $ignore): BankStatementLine {
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->getKey());

            if ($ignore) {
                $line = $this->lockUnmatched($line);
                $line->forceFill(['status' => BankLineStatus::Ignored, 'matched_at' => now(), 'matched_by' => auth()->id()])->save();
            } elseif ($line->status === BankLineStatus::Ignored) {
                $this->detach($line);
            }

            return $line;
        });
    }

    /**
     * Lepaskan kecocokan dengan jurnal yang sudah tidak posted (dokumennya di-void).
     */
    public function releaseStale(int $cashBankAccountId): int
    {
        $stale = BankStatementLine::query()
            ->where('cash_bank_account_id', $cashBankAccountId)
            ->whereNotNull('journal_line_id')
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('journal_lines')
                ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                ->whereColumn('journal_lines.id', 'bank_statement_lines.journal_line_id')
                ->where('journals.status', '!=', JournalStatus::Posted->value))
            ->lockForUpdate()
            ->get();

        foreach ($stale as $line) {
            $this->detach($line);
        }

        if ($stale->isNotEmpty()) {
            $this->refreshStatements($cashBankAccountId);
        }

        return $stale->count();
    }

    public function lockUnmatched(BankStatementLine $line): BankStatementLine
    {
        $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->getKey());

        if ($line->status !== BankLineStatus::Unmatched) {
            throw BankException::make('line_not_unmatched');
        }

        return $line;
    }

    private function detach(BankStatementLine $line): void
    {
        $line->forceFill([
            'status' => BankLineStatus::Unmatched,
            'journal_line_id' => null,
            'source_type' => null,
            'source_id' => null,
            'matched_by' => null,
            'matched_at' => null,
        ])->save();
    }

    private function refreshStatements(int $cashBankAccountId): void
    {
        BankStatement::query()
            ->where('cash_bank_account_id', $cashBankAccountId)
            ->get()
            ->each(fn (BankStatement $statement) => $statement->refreshCounts());
    }
}
