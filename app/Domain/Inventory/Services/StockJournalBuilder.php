<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Inventory\Models\StockMovement;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Menyusun jurnal dari mutasi stok (PRD 7.6, D-047).
 *
 * Barang masuk: (D) Persediaan, (K) akun lawan. Barang keluar: (D) akun lawan, (K) Persediaan.
 * Mutasi tanpa akun lawan (transfer satu cabang) tidak dijurnal. Baris digabung per akun & cabang.
 */
final class StockJournalBuilder
{
    /** @var array<string, array{account: int, branch: int, amount: Money}> */
    private array $lines = [];

    public function __construct(private readonly JournalService $journals) {}

    public static function make(): self
    {
        return app(self::class);
    }

    /**
     * Tambahkan nilai mutasi. `amount` positif = arah asli mutasi; negatif = arah sebaliknya (koreksi biaya).
     */
    public function add(StockMovement $movement, Money $amount): self
    {
        if ($movement->counter_account_id === null || $movement->inventory_account_id === null || $amount->isZero()) {
            return $this;
        }

        $signed = $movement->isIncoming() ? $amount : $amount->negated();

        // Positif = debit Persediaan.
        $this->push($movement->inventory_account_id, $movement->branch_id, $signed);
        $this->push($movement->counter_account_id, $movement->counter_branch_id ?? $movement->branch_id, $signed->negated());

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->entries() === [];
    }

    /**
     * Posting jurnal dokumen bila ada baris bernilai; null bila tidak ada yang dijurnal.
     */
    public function record(CarbonImmutable $date, int $branchId, string $description, Model $source, ?string $reference): ?Journal
    {
        $lines = $this->entries();

        if ($lines === []) {
            return null;
        }

        return $this->journals->record(new JournalEntry(
            date: $date,
            branchId: $branchId,
            description: $description,
            origin: JournalOrigin::Document,
            lines: $lines,
            reference: $reference,
            source: $source,
        ));
    }

    /**
     * @return list<JournalLineData>
     */
    public function entries(): array
    {
        $result = [];

        foreach ($this->lines as $line) {
            if ($line['amount']->isZero()) {
                continue;
            }

            $result[] = $line['amount']->isPositive()
                ? JournalLineData::debit($line['account'], $line['amount'], branchId: $line['branch'])
                : JournalLineData::credit($line['account'], $line['amount']->abs(), branchId: $line['branch']);
        }

        // Debit lebih dulu agar jurnal mudah dibaca.
        usort($result, fn (JournalLineData $a, JournalLineData $b): int => (int) $b->debit->isPositive() <=> (int) $a->debit->isPositive());

        return $result;
    }

    private function push(int $accountId, int $branchId, Money $amount): void
    {
        $key = $accountId.':'.$branchId;
        $this->lines[$key] ??= ['account' => $accountId, 'branch' => $branchId, 'amount' => Money::zero()];
        $this->lines[$key]['amount'] = $this->lines[$key]['amount']->plus($amount);
    }
}
