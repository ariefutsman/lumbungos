<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Saldo awal akun neraca per cabang (PRD 7.8 bagian 1, D-032).
 *
 * Selisih debit/kredit otomatis ke akun mapping `opening_balance_equity`. Satu jurnal saldo awal per cabang:
 * menyimpan ulang membalik jurnal lama lalu membuat jurnal baru.
 */
final class SaveOpeningBalancesAction
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly AccountMappingService $mappings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, branch_id, lines[account_id, debit, credit]
     * @return Journal|null jurnal saldo awal baru (null bila semua saldo nol)
     */
    public function execute(User $actor, array $data): ?Journal
    {
        $branchId = (int) ($data['branch_id'] ?? 0);

        if (! app(BranchAccess::class)->canAccessBranch($actor, $branchId)) {
            throw AccountingException::make('invalid_branch');
        }

        try {
            $date = CarbonImmutable::parse((string) ($data['date'] ?? ''))->startOfDay();
        } catch (Throwable) {
            throw AccountingException::make('invalid_date');
        }

        $lines = $this->lines($data['lines'] ?? []);
        $equity = $this->mappings->account(AccountMappingKey::OpeningBalanceEquity);

        return DB::transaction(function () use ($actor, $branchId, $date, $lines, $equity): ?Journal {
            $existing = Journal::query()
                ->where('origin', JournalOrigin::OpeningBalance->value)
                ->where('branch_id', $branchId)
                ->where('status', JournalStatus::Posted->value)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $this->journals->reverse($existing, __('accounting.opening_balance.replaced'), $actor);
            }

            if ($lines === []) {
                return null;
            }

            $difference = Money::sum(array_map(fn (JournalLineData $line): Money => $line->debit, $lines))
                ->minus(Money::sum(array_map(fn (JournalLineData $line): Money => $line->credit, $lines)));

            if ($difference->isPositive()) {
                $lines[] = JournalLineData::credit($equity->id, $difference, __('accounting.opening_balance.difference'));
            } elseif ($difference->isNegative()) {
                $lines[] = JournalLineData::debit($equity->id, $difference->abs(), __('accounting.opening_balance.difference'));
            }

            return $this->journals->record(new JournalEntry(
                date: $date,
                branchId: $branchId,
                description: __('accounting.opening_balance.description'),
                origin: JournalOrigin::OpeningBalance,
                lines: $lines,
            ), $actor);
        });
    }

    /**
     * Hanya akun neraca detail; akun Saldo Awal Ekuitas diisi otomatis. Baris bernilai nol diabaikan.
     *
     * @return list<JournalLineData>
     */
    private function lines(mixed $rows): array
    {
        $lines = [];
        $seen = [];
        $equityId = $this->mappings->accountId(AccountMappingKey::OpeningBalanceEquity);

        foreach (array_values(array_filter((array) $rows, 'is_array')) as $index => $row) {
            $line = JournalLineData::fromArray($row);

            if ($line->debit->isZero() && $line->credit->isZero()) {
                continue;
            }

            $account = Account::query()->find($line->accountId);

            if ($account === null || ! $account->type->isBalanceSheet() || $account->id === $equityId) {
                throw AccountingException::make('opening_balance_account', ['line' => $index + 1]);
            }

            if (isset($seen[$account->id])) {
                throw AccountingException::make('opening_balance_duplicate', ['account' => $account->label()]);
            }

            $seen[$account->id] = true;
            $lines[] = $line;
        }

        return $lines;
    }
}
