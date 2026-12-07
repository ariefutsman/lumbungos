<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Models\PeriodBalance;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Saldo dan mutasi akun untuk laporan keuangan (PRD 12.1).
 *
 * Saldo per tanggal = snapshot periode tertutup terakhir (`period_balances`, Fase 10) + baris jurnal sesudahnya,
 * agar laporan tidak selalu menjumlah seluruh riwayat. Hasilnya identik dengan menjumlah `journal_lines` langsung.
 * Nilai saldo = debit − kredit. Jurnal yang dihitung: posted dan void (void dinetralkan pembaliknya, D-027).
 */
final class AccountBalanceService
{
    /**
     * Saldo semua akun per tanggal (akhir hari).
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, Money> account_id → saldo (debit − kredit), hanya yang tidak nol
     */
    public function balancesAsOf(CarbonImmutable $asOf, ?array $branchIds = null, bool $useSnapshot = true): array
    {
        $snapshot = $useSnapshot ? $this->snapshotPeriod($asOf) : null;
        $sums = [];

        if ($snapshot !== null) {
            PeriodBalance::query()
                ->where('period_id', $snapshot->getKey())
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
                ->groupBy('account_id')
                ->selectRaw('account_id, SUM(closing_balance) AS balance')
                ->toBase()
                ->get()
                ->each(function (object $row) use (&$sums): void {
                    $sums[(int) $row->account_id] = Money::of((string) $row->balance);
                });
        }

        $this->lines($branchIds)
            ->when($snapshot !== null, fn ($query) => $query->where('journal_lines.date', '>', $snapshot->ends_on->toDateString()))
            ->where('journal_lines.date', '<=', $asOf->toDateString())
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$sums): void {
                $id = (int) $row->account_id;
                $sums[$id] = ($sums[$id] ?? Money::zero())->plus((string) $row->balance);
            });

        return array_filter($sums, fn (Money $balance): bool => ! $balance->isZero());
    }

    /**
     * Mutasi (debit − kredit) per akun dalam rentang tanggal.
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, Money>
     */
    public function movements(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null, bool $excludeClosing = false): array
    {
        $sums = [];

        $this->lines($branchIds)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()])
            ->when($excludeClosing, fn ($query) => $this->withoutClosing($query))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$sums): void {
                $balance = Money::of((string) $row->balance);

                if (! $balance->isZero()) {
                    $sums[(int) $row->account_id] = $balance;
                }
            });

        return $sums;
    }

    /**
     * Mutasi jurnal penutup tahun (dan pembaliknya) dalam rentang tanggal: dikeluarkan dari laporan
     * agar laba tahun berjalan tidak hilang di tanggal tutup tahun (D-098, D-100).
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, Money>
     */
    public function closingMovements(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null): array
    {
        $sums = [];

        $this->lines($branchIds)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($query) => $this->closingOnly($query))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$sums): void {
                $sums[(int) $row->account_id] = Money::of((string) $row->balance);
            });

        return $sums;
    }

    /**
     * Periode tertutup terakhir yang berakhir paling lambat pada tanggal itu (snapshot-nya selalu sinkron:
     * periode tertutup terkunci, dibuka kembali → snapshot dihapus, tutup tahun → snapshot diperbarui).
     */
    public function snapshotPeriod(CarbonImmutable $asOf): ?Period
    {
        return Period::query()
            ->where('status', PeriodStatus::Closed->value)
            ->where('ends_on', '<=', $asOf->toDateString())
            ->orderByDesc('ends_on')
            ->first();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return Builder<JournalLine>
     */
    public function lines(?array $branchIds): Builder
    {
        return JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->when($branchIds !== null, fn ($query) => $query->whereIn('journal_lines.branch_id', $branchIds));
    }

    /**
     * @param  Builder<JournalLine>|QueryBuilder  $query
     */
    public function withoutClosing(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        return $query->where('journals.origin', '!=', JournalOrigin::Closing->value)
            ->where(fn ($query) => $query->whereNull('journals.reversed_journal_id')
                ->orWhereNotIn('journals.reversed_journal_id', $this->closingJournalIds()));
    }

    /**
     * @param  Builder<JournalLine>|QueryBuilder  $query
     */
    private function closingOnly(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        return $query->where('journals.origin', JournalOrigin::Closing->value)
            ->orWhereIn('journals.reversed_journal_id', $this->closingJournalIds());
    }

    private function closingJournalIds(): QueryBuilder
    {
        return Journal::query()->where('origin', JournalOrigin::Closing->value)->select('id')->toBase();
    }
}
