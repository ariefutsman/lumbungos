<?php

declare(strict_types=1);

namespace App\Domain\Tax\Services;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Membagi satu nilai ke beberapa baris secara proporsional terhadap bobot.
 *
 * Setiap bagian dibulatkan HALF_UP pada skala yang diminta, lalu sisa pembulatan
 * ditaruh di baris dengan bobot terbesar, sehingga jumlah bagian selalu tepat sama dengan total (D-038).
 */
final class ProportionalAllocator
{
    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, BigDecimal>  $weights
     * @return array<TKey, BigDecimal>
     */
    public static function allocate(BigDecimal $total, array $weights, int $scale): array
    {
        if ($weights === []) {
            return [];
        }

        $total = $total->toScale($scale, RoundingMode::Unnecessary);
        $zero = BigDecimal::zero()->toScale($scale);
        $shares = array_map(fn (): BigDecimal => $zero, $weights);
        $sumWeights = BigDecimal::sum(...array_values($weights));
        $largest = self::largestKey($weights);

        if ($total->isZero()) {
            return $shares;
        }

        if ($sumWeights->isZero()) {
            $shares[$largest] = $total;

            return $shares;
        }

        foreach ($weights as $key => $weight) {
            $shares[$key] = BigRational::of($total)
                ->multipliedBy($weight)
                ->dividedBy($sumWeights)
                ->toScale($scale, RoundingMode::HalfUp);
        }

        $residual = $total->minus(BigDecimal::sum(...array_values($shares)));
        $shares[$largest] = $shares[$largest]->plus($residual);

        return $shares;
    }

    /**
     * @param  array<array-key, BigDecimal>  $weights
     */
    private static function largestKey(array $weights): int|string
    {
        $largest = array_key_first($weights);

        foreach ($weights as $key => $weight) {
            if ($weight->isGreaterThan($weights[$largest])) {
                $largest = $key;
            }
        }

        return $largest;
    }
}
