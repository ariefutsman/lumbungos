<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\DTOs\JournalLineData;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Penyusun baris jurnal dokumen: nilai digabung per akun, cabang, dan partner; debit lebih dulu.
 */
final class JournalLines
{
    /** @var array<string, array{account: int, branch: int|null, partner: Model|null, memo: string|null, amount: Money}> */
    private array $lines = [];

    public function debit(int $accountId, Money $amount, ?int $branchId = null, ?Model $partner = null, ?string $memo = null): self
    {
        return $this->push($accountId, $amount, $branchId, $partner, $memo);
    }

    public function credit(int $accountId, Money $amount, ?int $branchId = null, ?Model $partner = null, ?string $memo = null): self
    {
        return $this->push($accountId, $amount->negated(), $branchId, $partner, $memo);
    }

    /**
     * @param  list<JournalLineData>  $lines
     */
    public function merge(array $lines): self
    {
        foreach ($lines as $line) {
            $this->push($line->accountId, $line->debit->minus($line->credit), $line->branchId, $line->partner, $line->memo);
        }

        return $this;
    }

    /**
     * @return list<JournalLineData>
     */
    public function toArray(): array
    {
        $result = [];

        foreach ($this->lines as $line) {
            if ($line['amount']->isZero()) {
                continue;
            }

            $result[] = $line['amount']->isPositive()
                ? new JournalLineData($line['account'], $line['amount'], Money::zero(), $line['memo'], $line['partner'], $line['branch'])
                : new JournalLineData($line['account'], Money::zero(), $line['amount']->abs(), $line['memo'], $line['partner'], $line['branch']);
        }

        usort($result, fn (JournalLineData $a, JournalLineData $b): int => (int) $b->debit->isPositive() <=> (int) $a->debit->isPositive());

        return $result;
    }

    private function push(int $accountId, Money $amount, ?int $branchId, ?Model $partner, ?string $memo): self
    {
        if ($amount->isZero()) {
            return $this;
        }

        $key = implode(':', [$accountId, $branchId ?? '-', $partner?->getMorphClass() ?? '-', $partner?->getKey() ?? '-']);
        $this->lines[$key] ??= ['account' => $accountId, 'branch' => $branchId, 'partner' => $partner, 'memo' => $memo, 'amount' => Money::zero()];
        $this->lines[$key]['amount'] = $this->lines[$key]['amount']->plus($amount);

        return $this;
    }
}
