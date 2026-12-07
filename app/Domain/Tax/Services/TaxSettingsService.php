<?php

declare(strict_types=1);

namespace App\Domain\Tax\Services;

use App\Domain\Tax\DTOs\TaxRounding;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tenancy\Models\CompanySetting;

/**
 * Baca/tulis pengaturan pajak perusahaan aktif (PRD 9.1 & 9.3).
 */
final class TaxSettingsService
{
    public const IS_PKP = 'tax.is_pkp';

    public const PRICES_INCLUDE_VAT = 'tax.prices_include_vat';

    public const PPH_FINAL_UMKM_ENABLED = 'tax.pph_final_umkm_enabled';

    public const DEFAULT_VAT_RATE_ID = 'tax.default_vat_rate_id';

    public const ROUNDING_MODE = 'tax.rounding_mode';

    public const ROUNDING_PRECISION = 'tax.rounding_precision';

    /** Akun pendapatan dasar omzet bruto PPh Final UMKM (D-099). */
    public const PPH_FINAL_UMKM_REVENUE_ACCOUNTS = 'tax.pph_final_umkm_revenue_account_ids';

    public function get(): TaxSettings
    {
        /** @var array<string, mixed> $values */
        $values = CompanySetting::query()
            ->where('key', 'like', 'tax.%')
            ->pluck('value', 'key')
            ->all();

        $precision = (int) ($values[self::ROUNDING_PRECISION] ?? 0);

        return new TaxSettings(
            isPkp: (bool) ($values[self::IS_PKP] ?? false),
            pricesIncludeVat: (bool) ($values[self::PRICES_INCLUDE_VAT] ?? false),
            pphFinalUmkmEnabled: (bool) ($values[self::PPH_FINAL_UMKM_ENABLED] ?? false),
            defaultVatRateId: isset($values[self::DEFAULT_VAT_RATE_ID]) ? (int) $values[self::DEFAULT_VAT_RATE_ID] : null,
            rounding: new TaxRounding(
                TaxRoundingMode::tryFrom((string) ($values[self::ROUNDING_MODE] ?? '')) ?? TaxRoundingMode::HalfUp,
                in_array($precision, TaxRounding::PRECISIONS, true) ? $precision : 0,
            ),
        );
    }

    public function save(TaxSettings $settings): void
    {
        $values = [
            self::IS_PKP => $settings->isPkp,
            self::PRICES_INCLUDE_VAT => $settings->pricesIncludeVat,
            self::PPH_FINAL_UMKM_ENABLED => $settings->pphFinalUmkmEnabled,
            self::DEFAULT_VAT_RATE_ID => $settings->defaultVatRateId,
            self::ROUNDING_MODE => $settings->rounding->mode->value,
            self::ROUNDING_PRECISION => $settings->rounding->precision,
        ];

        foreach ($values as $key => $value) {
            CompanySetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    public function hasSettings(): bool
    {
        return CompanySetting::query()->where('key', self::IS_PKP)->exists();
    }

    /**
     * @return list<int>
     */
    public function pphFinalUmkmRevenueAccountIds(): array
    {
        $value = CompanySetting::query()->where('key', self::PPH_FINAL_UMKM_REVENUE_ACCOUNTS)->value('value');

        return is_array($value) ? array_values(array_map('intval', array_filter($value, 'is_numeric'))) : [];
    }

    public function hasPphFinalUmkmRevenueAccounts(): bool
    {
        return CompanySetting::query()->where('key', self::PPH_FINAL_UMKM_REVENUE_ACCOUNTS)->exists();
    }

    /**
     * @param  list<int>  $accountIds
     */
    public function savePphFinalUmkmRevenueAccountIds(array $accountIds): void
    {
        CompanySetting::query()->updateOrCreate(['key' => self::PPH_FINAL_UMKM_REVENUE_ACCOUNTS], ['value' => array_values($accountIds)]);
    }
}
