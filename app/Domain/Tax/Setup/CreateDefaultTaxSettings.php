<?php

declare(strict_types=1);

namespace App\Domain\Tax\Setup;

use App\Domain\Accounting\Models\Account;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * PRD 4 langkah 3: tarif pajak default (PRD 9.2, wajib diverifikasi konsultan pajak) dan pengaturan pajak default.
 *
 * Idempoten: tarif dengan kode yang sudah ada dan pengaturan yang sudah tersimpan tidak ditimpa.
 */
final class CreateDefaultTaxSettings implements CompanySetupStep
{
    /** @var list<string> */
    public const PPH_FINAL_UMKM_REVENUE_CODES = ['4-1000', '4-2000'];

    public function __construct(private readonly TaxSettingsService $settings) {}

    public function run(Company $company, User $owner): void
    {
        foreach (self::defaultRates() as $rate) {
            TaxRate::query()->firstOrCreate(['code' => $rate['code']], $rate);
        }

        if (! $this->settings->hasSettings()) {
            $this->settings->save(new TaxSettings(
                defaultVatRateId: TaxRate::query()->where('code', 'PPN12')->value('id'),
            ));
        }

        // Dasar omzet PPh Final UMKM bawaan: Penjualan & Pendapatan Jasa dari template COA (D-099).
        if (! $this->settings->hasPphFinalUmkmRevenueAccounts()) {
            $this->settings->savePphFinalUmkmRevenueAccountIds(Account::query()
                ->whereIn('code', self::PPH_FINAL_UMKM_REVENUE_CODES)
                ->where('is_header', false)
                ->orderBy('code')
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all());
        }
    }

    /**
     * @return list<array{code: string, name: string, type: string, rate: string, dpp_multiplier_numerator: int, dpp_multiplier_denominator: int, description: string}>
     */
    public static function defaultRates(): array
    {
        $rate = fn (string $code, string $type, string $rate, int $numerator, int $denominator): array => [
            'code' => $code,
            'name' => __("tax.defaults.{$code}.name"),
            'type' => $type,
            'rate' => $rate,
            'dpp_multiplier_numerator' => $numerator,
            'dpp_multiplier_denominator' => $denominator,
            'description' => __("tax.defaults.{$code}.description"),
        ];

        return [
            $rate('PPN12', 'vat', '12', 11, 12),
            $rate('PPN12-LUX', 'vat', '12', 1, 1),
            $rate('PPN0', 'vat', '0', 1, 1),
            $rate('PPH23-2', 'pph23', '2', 1, 1),
            $rate('PPH23-15', 'pph23', '15', 1, 1),
            $rate('PPH4-2-SEWA', 'pph4_2', '10', 1, 1),
            $rate('PPH-FINAL-UMKM', 'pph_final_umkm', '0.5', 1, 1),
        ];
    }
}
