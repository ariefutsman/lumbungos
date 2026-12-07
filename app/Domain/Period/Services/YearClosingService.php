<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Period\DTOs\YearClosingPreview;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/**
 * Perhitungan tutup tahun (PRD 11.3, D-098).
 *
 * Jurnal penutup bertanggal hari terakhir tahun buku: saldo kumulatif setiap akun pendapatan, HPP, beban,
 * dan pendapatan/beban lain-lain per cabang dinolkan, lawannya Laba Ditahan di cabang yang sama.
 * Bila pengaturan aktif, saldo Prive juga ditutup ke Modal per cabang.
 */
final class YearClosingService
{
    /** @var list<AccountType> */
    public const NOMINAL_TYPES = [
        AccountType::Revenue,
        AccountType::Cogs,
        AccountType::Expense,
        AccountType::OtherIncome,
        AccountType::OtherExpense,
    ];

    public function __construct(
        private readonly AccountMappingService $mappings,
        private readonly ClosingSettings $settings,
    ) {}

    public function preview(FiscalYear $fiscalYear): YearClosingPreview
    {
        $blockers = $this->blockers($fiscalYear);
        $retainedEarnings = $this->mapped(AccountMappingKey::RetainedEarnings, $blockers);
        $closeDrawing = $this->settings->closeDrawingToCapital();
        $drawingAccount = $closeDrawing ? $this->mapped(AccountMappingKey::OwnerDrawing, $blockers) : null;
        $capitalAccount = $closeDrawing ? $this->mapped(AccountMappingKey::OwnerCapital, $blockers) : null;

        $lines = [];
        $netIncome = Money::zero();
        $drawingTotal = Money::zero();
        $branchNames = Branch::query()->withTrashed()->pluck('name', 'id');

        $nominalIds = Account::query()->withTrashed()
            ->whereIn('type', array_map(fn (AccountType $type): string => $type->value, self::NOMINAL_TYPES))
            ->pluck('id')
            ->all();

        $balances = $this->balances($fiscalYear, $nominalIds);

        foreach ($balances->groupBy('branch_id') as $branchId => $rows) {
            $branchNet = Money::zero();
            $memo = __('period.year.closing_memo', ['branch' => $branchNames[$branchId] ?? $branchId]);

            foreach ($rows as $row) {
                /** @var Money $balance */
                $balance = $row['balance'];
                $branchNet = $branchNet->plus($balance);
                $lines[] = $this->offset((int) $row['account_id'], $balance, $memo, (int) $branchId);
            }

            // Saldo debit bersih = rugi; saldo kredit bersih = laba.
            $netIncome = $netIncome->minus($branchNet);

            if (! $branchNet->isZero() && $retainedEarnings !== null) {
                $lines[] = $branchNet->isPositive()
                    ? JournalLineData::debit($retainedEarnings, $branchNet, $memo, (int) $branchId)
                    : JournalLineData::credit($retainedEarnings, $branchNet->negated(), $memo, (int) $branchId);
            }
        }

        if ($drawingAccount !== null && $capitalAccount !== null) {
            foreach ($this->balances($fiscalYear, [$drawingAccount]) as $row) {
                /** @var Money $balance */
                $balance = $row['balance'];
                $branchId = (int) $row['branch_id'];
                $memo = __('period.year.drawing_memo', ['branch' => $branchNames[$branchId] ?? $branchId]);
                $drawingTotal = $drawingTotal->plus($balance);
                $lines[] = $this->offset($drawingAccount, $balance, $memo, $branchId);
                $lines[] = $balance->isPositive()
                    ? JournalLineData::debit($capitalAccount, $balance, $memo, $branchId)
                    : JournalLineData::credit($capitalAccount, $balance->negated(), $memo, $branchId);
            }
        }

        return new YearClosingPreview($fiscalYear, $netIncome, $drawingTotal, $lines, $blockers);
    }

    /**
     * @return list<string>
     */
    public function blockers(FiscalYear $fiscalYear): array
    {
        $blockers = [];

        if ($fiscalYear->status === PeriodStatus::Closed) {
            $blockers[] = __('period.errors.year_already_closed', ['year' => $fiscalYear->name]);
        }

        $open = $fiscalYear->periods()->where('status', PeriodStatus::Open->value)->count();

        if ($open > 0) {
            $blockers[] = __('period.errors.year_periods_open', ['count' => $open]);
        }

        $previousOpen = FiscalYear::query()
            ->where('starts_on', '<', $fiscalYear->starts_on->toDateString())
            ->where('status', PeriodStatus::Open->value)
            ->orderBy('starts_on')
            ->first();

        if ($previousOpen !== null) {
            $blockers[] = __('period.errors.previous_year_open', ['year' => $previousOpen->name]);
        }

        return $blockers;
    }

    /**
     * Saldo kumulatif (debit − kredit) per cabang per akun sampai akhir tahun buku, hanya yang tidak nol.
     *
     * @param  list<int>  $accountIds
     * @return Collection<int, array{branch_id: int, account_id: int, balance: Money}>
     */
    private function balances(FiscalYear $fiscalYear, array $accountIds): Collection
    {
        if ($accountIds === []) {
            return collect();
        }

        return JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('journals.status', JournalStatus::ledgerValues())
            ->whereIn('journal_lines.account_id', $accountIds)
            ->where('journal_lines.date', '<=', $fiscalYear->ends_on->toDateString())
            ->groupBy('journal_lines.branch_id', 'journal_lines.account_id', 'accounts.code')
            ->orderBy('journal_lines.branch_id')
            ->orderBy('accounts.code')
            ->selectRaw('journal_lines.branch_id, journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'branch_id' => (int) $row->branch_id,
                'account_id' => (int) $row->account_id,
                'balance' => Money::of((string) $row->balance),
            ])
            ->filter(fn (array $row): bool => ! $row['balance']->isZero())
            ->values();
    }

    /**
     * Baris yang menolkan saldo: saldo debit dikreditkan, saldo kredit didebitkan.
     */
    private function offset(int $accountId, Money $balance, string $memo, int $branchId): JournalLineData
    {
        return $balance->isPositive()
            ? JournalLineData::credit($accountId, $balance, $memo, $branchId)
            : JournalLineData::debit($accountId, $balance->negated(), $memo, $branchId);
    }

    /**
     * @param  list<string>  $blockers
     */
    private function mapped(AccountMappingKey $key, array &$blockers): ?int
    {
        try {
            return $this->mappings->account($key)->id;
        } catch (AccountingException $exception) {
            $blockers[] = $exception->getMessage();

            return null;
        }
    }
}
