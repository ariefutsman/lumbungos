<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Period\DTOs\PphFinalUmkmResult;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\Period;
use App\Domain\Tax\DTOs\TaxRateData;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\ProportionalAllocator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/**
 * PPh Final UMKM bulanan (PRD 9.3, D-099).
 *
 * Omzet bruto = total kredit akun pendapatan yang dipilih di Pengaturan Pajak pada jurnal **posted** bertanggal di bulan
 * itu (tanpa PPN, tidak dikurangi retur/diskon). Jurnal yang di-void, jurnal pembalik, saldo awal, dan jurnal penutup
 * tidak dihitung. Pajak = omzet × tarif berlaku di akhir bulan, dibulatkan sesuai pengaturan pajak, lalu dibagi ke
 * cabang secara proporsional terhadap omzet cabang.
 */
final class PphFinalUmkmCalculator
{
    public function __construct(private readonly TaxSettingsService $settings) {}

    public function calculate(Period $period): PphFinalUmkmResult
    {
        $accountIds = $this->settings->pphFinalUmkmRevenueAccountIds();

        if ($accountIds === []) {
            throw PeriodException::make('pph_accounts_missing');
        }

        $rate = TaxRate::query()
            ->ofType(TaxType::PphFinalUmkm)
            ->effectiveOn($period->ends_on)
            ->orderBy('id')
            ->first() ?? throw PeriodException::make('pph_rate_missing', ['date' => $period->ends_on->format('d/m/Y')]);

        $rows = JournalLine::query()
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.status', JournalStatus::Posted->value)
            ->whereNotIn('journals.origin', [
                JournalOrigin::Reversal->value,
                JournalOrigin::OpeningBalance->value,
                JournalOrigin::Closing->value,
            ])
            ->whereIn('journal_lines.account_id', $accountIds)
            ->whereBetween('journal_lines.date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
            ->groupBy('journal_lines.branch_id')
            ->orderBy('journal_lines.branch_id')
            ->selectRaw('journal_lines.branch_id, SUM(journal_lines.credit) AS base')
            ->toBase()
            ->get();

        /** @var array<int, BigDecimal> $weights */
        $weights = [];

        foreach ($rows as $row) {
            $base = BigDecimal::of((string) $row->base);

            if ($base->isPositive()) {
                $weights[(int) $row->branch_id] = $base;
            }
        }

        $total = $weights === [] ? BigDecimal::zero() : BigDecimal::sum(...array_values($weights));
        $rounding = $this->settings->get()->rounding;
        $tax = $rounding->apply(BigRational::of($total)->multipliedBy(TaxRateData::fromModel($rate)->effectiveFactor()));
        $taxByBranch = $tax->isZero() ? [] : ProportionalAllocator::allocate($tax, $weights, $rounding->precision);

        return new PphFinalUmkmResult(
            period: $period,
            rate: $rate,
            base: Money::of($total),
            tax: Money::of($tax),
            baseByBranch: array_map(fn (BigDecimal $amount): Money => Money::of($amount), $weights),
            taxByBranch: array_map(fn (BigDecimal $amount): Money => Money::of($amount), $taxByBranch),
        );
    }
}
