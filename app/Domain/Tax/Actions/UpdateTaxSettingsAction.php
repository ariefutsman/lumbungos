<?php

declare(strict_types=1);

namespace App\Domain\Tax\Actions;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\Tax\DTOs\TaxRounding;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Simpan pengaturan pajak perusahaan (PRD 9.1). Perusahaan PKP wajib punya tarif PPN default yang aktif.
 */
final class UpdateTaxSettingsAction
{
    public function __construct(private readonly TaxSettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): TaxSettings
    {
        return DB::transaction(function () use ($data): TaxSettings {
            $isPkp = (bool) ($data['is_pkp'] ?? false);
            $vatRateId = blank($data['default_vat_rate_id'] ?? null) ? null : (int) $data['default_vat_rate_id'];

            if ($vatRateId !== null && TaxRate::query()->ofType(TaxType::Vat)->where('is_active', true)->whereKey($vatRateId)->doesntExist()) {
                throw TaxException::make('default_vat_rate_invalid');
            }

            if ($isPkp && $vatRateId === null) {
                throw TaxException::make('default_vat_rate_required');
            }

            $mode = TaxRoundingMode::tryFrom((string) ($data['rounding_mode'] ?? '')) ?? throw TaxException::make('rounding_invalid');
            $precision = (int) ($data['rounding_precision'] ?? 0);

            if (! in_array($precision, TaxRounding::PRECISIONS, true)) {
                throw TaxException::make('rounding_invalid');
            }

            $settings = new TaxSettings(
                isPkp: $isPkp,
                pricesIncludeVat: (bool) ($data['prices_include_vat'] ?? false),
                pphFinalUmkmEnabled: (bool) ($data['pph_final_umkm_enabled'] ?? false),
                defaultVatRateId: $vatRateId,
                rounding: new TaxRounding($mode, $precision),
            );

            $this->settings->save($settings);

            if (array_key_exists('pph_final_umkm_revenue_account_ids', $data)) {
                $this->settings->savePphFinalUmkmRevenueAccountIds($this->revenueAccounts($data['pph_final_umkm_revenue_account_ids'], $settings->pphFinalUmkmEnabled));
            }

            return $settings;
        });
    }

    /**
     * Akun dasar omzet PPh Final UMKM: akun detail bertipe pendapatan; wajib bila skema aktif.
     *
     * @return list<int>
     */
    private function revenueAccounts(mixed $value, bool $required): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $value, 'is_numeric'))));

        if ($required && $ids === []) {
            throw TaxException::make('pph_final_umkm_accounts_required');
        }

        $valid = Account::query()
            ->whereKey($ids)
            ->where('is_header', false)
            ->where('type', AccountType::Revenue->value)
            ->count();

        if ($valid !== count($ids)) {
            throw TaxException::make('pph_final_umkm_accounts_invalid');
        }

        sort($ids);

        return $ids;
    }
}
