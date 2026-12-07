<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Models\PeriodBalance;
use App\Support\Money\Money;

/**
 * Snapshot saldo per akun per cabang saat periode ditutup (PRD 11.2) untuk mempercepat laporan Fase 11:
 * mutasi debit/kredit periode itu dan saldo akhir kumulatif (debit − kredit) sampai akhir periode.
 * Akun/cabang tanpa mutasi dan bersaldo nol tidak disimpan.
 */
final class PeriodBalanceSnapshot
{
    public function take(Period $period): int
    {
        $this->forget($period);

        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();

        $rows = JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->where('journal_lines.date', '<=', $to)
            ->groupBy('journal_lines.branch_id', 'journal_lines.account_id')
            ->selectRaw('journal_lines.branch_id, journal_lines.account_id')
            ->selectRaw('SUM(CASE WHEN journal_lines.date >= ? THEN journal_lines.debit ELSE 0 END) AS period_debit', [$from])
            ->selectRaw('SUM(CASE WHEN journal_lines.date >= ? THEN journal_lines.credit ELSE 0 END) AS period_credit', [$from])
            ->selectRaw('SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->get();

        $now = now();
        $insert = [];

        foreach ($rows as $row) {
            if (Money::of((string) $row->period_debit)->isZero() && Money::of((string) $row->period_credit)->isZero() && Money::of((string) $row->balance)->isZero()) {
                continue;
            }

            $insert[] = [
                'company_id' => $period->company_id,
                'period_id' => $period->id,
                'branch_id' => (int) $row->branch_id,
                'account_id' => (int) $row->account_id,
                'debit' => (string) $row->period_debit,
                'credit' => (string) $row->period_credit,
                'closing_balance' => (string) $row->balance,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            PeriodBalance::query()->insert($chunk);
        }

        return count($insert);
    }

    public function forget(Period $period): void
    {
        PeriodBalance::query()->where('period_id', $period->id)->delete();
    }
}
