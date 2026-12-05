<?php

declare(strict_types=1);

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Brick\Money\Context\CustomContext;
use Brick\Money\Money as BrickMoney;
use JsonSerializable;
use Stringable;

/**
 * Nilai uang Rupiah yang immutable, dengan skala 2 desimal (sama dengan kolom DECIMAL(20,2)).
 *
 * Float sengaja tidak diterima: masukan hanya string, int, BigNumber, atau Money lain.
 * Pembulatan default memakai ROUND_HALF_UP (PRD Bagian 9.3).
 */
final class Money implements JsonSerializable, Stringable
{
    public const CURRENCY = 'IDR';

    public const SCALE = 2;

    private function __construct(private readonly BrickMoney $money) {}

    public static function of(self|BigNumber|int|string $amount, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        if ($amount instanceof self) {
            return $amount;
        }

        return new self(BrickMoney::of($amount, self::CURRENCY, self::context(), $rounding));
    }

    public static function zero(): self
    {
        return self::of(0);
    }

    /**
     * Jumlahkan banyak nilai sekaligus.
     *
     * @param  iterable<self|BigNumber|int|string>  $amounts
     */
    public static function sum(iterable $amounts): self
    {
        $total = self::zero();

        foreach ($amounts as $amount) {
            $total = $total->plus($amount);
        }

        return $total;
    }

    public function plus(self|BigNumber|int|string $that): self
    {
        return new self($this->money->plus(self::toBigDecimal($that), RoundingMode::HalfUp));
    }

    public function minus(self|BigNumber|int|string $that): self
    {
        return new self($this->money->minus(self::toBigDecimal($that), RoundingMode::HalfUp));
    }

    public function multipliedBy(BigNumber|int|string $factor, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        return new self($this->money->multipliedBy($factor, $rounding));
    }

    public function dividedBy(BigNumber|int|string $divisor, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        return new self($this->money->dividedBy($divisor, $rounding));
    }

    /**
     * Bulatkan ke rupiah penuh (0 desimal), mis. untuk nilai pajak (PRD 9.3).
     */
    public function roundToWholeRupiah(RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        $rounded = $this->money->getAmount()->toScale(0, $rounding);

        return self::of($rounded);
    }

    public function negated(): self
    {
        return new self($this->money->negated());
    }

    public function abs(): self
    {
        return new self($this->money->abs());
    }

    public function isZero(): bool
    {
        return $this->money->isZero();
    }

    public function isPositive(): bool
    {
        return $this->money->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->money->isNegative();
    }

    public function compareTo(self|BigNumber|int|string $that): int
    {
        return $this->money->compareTo(self::toBigDecimal($that));
    }

    public function isEqualTo(self|BigNumber|int|string $that): bool
    {
        return $this->compareTo($that) === 0;
    }

    public function isGreaterThan(self|BigNumber|int|string $that): bool
    {
        return $this->compareTo($that) > 0;
    }

    public function isLessThan(self|BigNumber|int|string $that): bool
    {
        return $this->compareTo($that) < 0;
    }

    public function getAmount(): BigDecimal
    {
        return $this->money->getAmount();
    }

    /**
     * Nilai untuk disimpan ke kolom DECIMAL(20,2), mis. "1234567.50".
     */
    public function toDecimalString(): string
    {
        return (string) $this->money->getAmount();
    }

    public function toBrick(): BrickMoney
    {
        return $this->money;
    }

    public function jsonSerialize(): string
    {
        return $this->toDecimalString();
    }

    public function __toString(): string
    {
        return $this->toDecimalString();
    }

    private static function context(): CustomContext
    {
        return new CustomContext(self::SCALE);
    }

    private static function toBigDecimal(self|BigNumber|int|string $value): BigDecimal
    {
        if ($value instanceof self) {
            return $value->getAmount();
        }

        return BigDecimal::of($value)->toScale(self::SCALE, RoundingMode::HalfUp);
    }
}
