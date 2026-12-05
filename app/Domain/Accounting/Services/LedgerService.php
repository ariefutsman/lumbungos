<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\DTOs\LedgerResult;
use App\Domain\Accounting\DTOs\LedgerRow;
use App\Domain\Accounting\DTOs\TrialBalance;
use App\Domain\Accounting\DTOs\TrialBalanceRow;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Laporan dasar dari `journal_lines` (PRD 6.1, 12.1): Jurnal Umum, Buku Besar, Neraca Saldo.
 *
 * Yang dihitung: jurnal posted dan void (void selalu dinetralkan oleh jurnal pembaliknya, D-027).
 * `$branchIds` null berarti semua cabang; array berarti hanya cabang tersebut.
 */
final class LedgerService
{
    /**
     * @param  list<int>|null  $branchIds
     */
    public function trialBalance(CarbonImmutable $asOf, ?array $branchIds = null, bool $includeZero = false): TrialBalance
    {
        $sums = $this->lines($branchIds)
            ->where('journal_lines.date', '<=', $asOf->toDateString())
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->pluck('balance', 'account_id');

        $accounts = Account::query()
            ->withTrashed()
            ->where('is_header', false)
            ->when(! $includeZero, fn ($query) => $query->whereKey($sums->keys()->all()))
            ->when($includeZero, fn ($query) => $query->where(fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $sums->keys()->all())))
            ->orderBy('code')
            ->get();

        $rows = [];
        $debit = Money::zero();
        $credit = Money::zero();

        foreach ($accounts as $account) {
            $balance = Money::of((string) ($sums[$account->id] ?? '0'));

            if ($balance->isZero() && ! $includeZero) {
                continue;
            }

            $row = new TrialBalanceRow($account, $balance);
            $debit = $debit->plus($row->debit());
            $credit = $credit->plus($row->credit());
            $rows[] = $row;
        }

        return new TrialBalance($rows, $debit, $credit);
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public function ledger(Account $account, CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null, int $perPage = 50, int $page = 1): LedgerResult
    {
        $opening = Money::of((string) ($this->lines($branchIds)
            ->where('journal_lines.account_id', $account->id)
            ->where('journal_lines.date', '<', $from->toDateString())
            ->toBase()
            ->selectRaw('COALESCE(SUM(journal_lines.debit) - SUM(journal_lines.credit), 0) AS balance')
            ->value('balance') ?? '0'));

        $range = $this->lines($branchIds)
            ->where('journal_lines.account_id', $account->id)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()]);

        $totals = (clone $range)->toBase()
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS debit, COALESCE(SUM(journal_lines.credit), 0) AS credit')
            ->first();

        // Saldo berjalan dihitung dengan window function sebelum paginasi, jadi tetap benar di halaman mana pun.
        $order = 'journal_lines.date, journal_lines.journal_id, journal_lines.line_no, journal_lines.id';
        $inner = (clone $range)
            ->select([
                'journal_lines.id',
                'journal_lines.journal_id',
                'journal_lines.date',
                'journal_lines.line_no',
                'journal_lines.memo',
                'journal_lines.debit',
                'journal_lines.credit',
                'journals.number',
                'journals.description',
            ])
            ->selectRaw("SUM(journal_lines.debit - journal_lines.credit) OVER (ORDER BY {$order}) AS running")
            ->toBase();

        /** @var LengthAwarePaginator<int, object> $paginator */
        $paginator = DB::query()
            ->fromSub($inner, 'ledger')
            ->orderBy('date')
            ->orderBy('journal_id')
            ->orderBy('line_no')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->setCollection($paginator->getCollection()->map(fn (object $row): LedgerRow => new LedgerRow(
            journalId: (int) $row->journal_id,
            date: CarbonImmutable::parse($row->date),
            number: (string) $row->number,
            description: (string) $row->description,
            memo: $row->memo,
            debit: Money::of((string) $row->debit),
            credit: Money::of((string) $row->credit),
            balance: $opening->plus((string) $row->running),
        )));

        $totalDebit = Money::of((string) $totals->debit);
        $totalCredit = Money::of((string) $totals->credit);

        return new LedgerResult(
            account: $account,
            opening: $opening,
            rows: $paginator,
            totalDebit: $totalDebit,
            totalCredit: $totalCredit,
            closing: $opening->plus($totalDebit)->minus($totalCredit),
        );
    }

    /**
     * Jurnal (dengan barisnya) dalam rentang tanggal, untuk laporan Jurnal Umum.
     *
     * @param  list<int>|null  $branchIds
     * @return LengthAwarePaginator<int, Journal>
     */
    public function journals(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null, int $perPage = 25, int $page = 1): LengthAwarePaginator
    {
        return Journal::query()
            ->inLedger()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->with(['lines.account', 'branch'])
            ->orderBy('date')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{debit: Money, credit: Money}
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null): array
    {
        $totals = $this->lines($branchIds)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()])
            ->toBase()
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS debit, COALESCE(SUM(journal_lines.credit), 0) AS credit')
            ->first();

        return [
            'debit' => Money::of((string) $totals->debit),
            'credit' => Money::of((string) $totals->credit),
        ];
    }

    /**
     * Baris jurnal yang masuk buku besar, tersaring perusahaan aktif (global scope) dan cabang.
     *
     * @param  list<int>|null  $branchIds
     * @return Builder<JournalLine>
     */
    private function lines(?array $branchIds): Builder
    {
        return JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->when($branchIds !== null, fn ($query) => $query->whereIn('journal_lines.branch_id', $branchIds));
    }
}
