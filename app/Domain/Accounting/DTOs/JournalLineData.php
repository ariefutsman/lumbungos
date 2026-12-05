<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Satu baris jurnal: tepat satu sisi (debit atau kredit) bernilai positif.
 *
 * `branchId` kosong = cabang header jurnal. Diisi hanya untuk jurnal lintas cabang (mis. transfer stok antar cabang, D-047).
 */
final readonly class JournalLineData
{
    public function __construct(
        public int $accountId,
        public Money $debit,
        public Money $credit,
        public ?string $memo = null,
        public ?Model $partner = null,
        public ?int $branchId = null,
    ) {}

    public static function debit(int $accountId, Money $amount, ?string $memo = null, ?int $branchId = null): self
    {
        return new self($accountId, $amount, Money::zero(), $memo, branchId: $branchId);
    }

    public static function credit(int $accountId, Money $amount, ?string $memo = null, ?int $branchId = null): self
    {
        return new self($accountId, Money::zero(), $amount, $memo, branchId: $branchId);
    }

    /**
     * Dari input form: `account_id`, `debit`, `credit` (string desimal), `memo`.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            accountId: (int) ($row['account_id'] ?? 0),
            debit: self::amount($row['debit'] ?? null),
            credit: self::amount($row['credit'] ?? null),
            memo: filled($row['memo'] ?? null) ? trim((string) $row['memo']) : null,
        );
    }

    public function swapped(): self
    {
        return new self($this->accountId, $this->credit, $this->debit, $this->memo, $this->partner, $this->branchId);
    }

    private static function amount(mixed $value): Money
    {
        if ($value === null || $value === '') {
            return Money::zero();
        }

        if ($value instanceof Money) {
            return $value;
        }

        if (! is_string($value) && ! is_int($value)) {
            throw AccountingException::make('invalid_amount');
        }

        try {
            return Money::of($value);
        } catch (Throwable) {
            throw AccountingException::make('invalid_amount');
        }
    }
}
