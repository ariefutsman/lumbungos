<?php

declare(strict_types=1);

namespace App\Domain\Tax\Actions;

use App\Domain\Shared\Support\AccountChoice;
use App\Domain\Shared\Support\MasterCode;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/mengubah tarif pajak (PRD 9.2).
 *
 * - Tarif 0–100 persen, maksimal 4 desimal. Pengali DPP berupa pecahan bilangan bulat positif (mis. 11/12).
 * - Tarif PPN default perusahaan harus tetap aktif dan berjenis PPN.
 */
final class SaveTaxRateAction
{
    public function __construct(private readonly TaxSettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?TaxRate $rate = null): TaxRate
    {
        return DB::transaction(function () use ($data, $rate): TaxRate {
            $rate ??= new TaxRate;

            $type = TaxType::tryFrom((string) ($data['type'] ?? '')) ?? throw TaxException::make('type_required');
            $value = NumberInput::decimal($data['rate'] ?? '', 4);

            if ($value->isGreaterThan(100)) {
                throw TaxException::make('rate_invalid');
            }

            $numerator = $this->positiveInt($data['dpp_multiplier_numerator'] ?? 1);
            $denominator = $this->positiveInt($data['dpp_multiplier_denominator'] ?? 1);
            $validFrom = blank($data['valid_from'] ?? null) ? null : CarbonImmutable::parse((string) $data['valid_from'])->startOfDay();
            $validUntil = blank($data['valid_until'] ?? null) ? null : CarbonImmutable::parse((string) $data['valid_until'])->startOfDay();

            if ($validFrom !== null && $validUntil !== null && $validUntil->lessThan($validFrom)) {
                throw TaxException::make('validity_invalid');
            }

            $isActive = (bool) ($data['is_active'] ?? true);

            if ($rate->exists && $this->isDefaultVatRate($rate) && (! $isActive || $type !== TaxType::Vat)) {
                throw TaxException::make('default_vat_rate_locked');
            }

            $rate->fill([
                'code' => MasterCode::unique(TaxRate::class, $data['code'] ?? null, $rate),
                'name' => MasterCode::required($data['name'] ?? null),
                'type' => $type,
                'rate' => (string) $value,
                'dpp_multiplier_numerator' => $numerator,
                'dpp_multiplier_denominator' => $denominator,
                'account_id' => AccountChoice::validated('tax_account_id', $data['account_id'] ?? null),
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'is_active' => $isActive,
                'description' => MasterCode::text($data['description'] ?? null),
            ])->save();

            return $rate;
        });
    }

    public function isDefaultVatRate(TaxRate $rate): bool
    {
        return $this->settings->get()->defaultVatRateId === $rate->id;
    }

    private function positiveInt(mixed $value): int
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit(trim($value)))) {
            throw TaxException::make('multiplier_invalid');
        }

        $int = (int) $value;

        if ($int < 1 || $int > 1000) {
            throw TaxException::make('multiplier_invalid');
        }

        return $int;
    }
}
