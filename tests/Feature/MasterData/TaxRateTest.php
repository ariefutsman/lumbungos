<?php

declare(strict_types=1);

use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Tax\Actions\DeleteTaxRateAction;
use App\Domain\Tax\Actions\SaveTaxRateAction;
use App\Domain\Tax\Actions\UpdateTaxSettingsAction;
use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxCalculator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/*
 * PRD 9.1–9.2: tarif pajak tersimpan di database dan bisa diubah per perusahaan.
 */

beforeEach(function () {
    $this->inCompany($this->createCompany());
    $this->save = app(SaveTaxRateAction::class);
});

function rateData(array $overrides = []): array
{
    return [
        'code' => 'ppn11',
        'name' => 'PPN 11%',
        'type' => 'vat',
        'rate' => '11',
        'dpp_multiplier_numerator' => 1,
        'dpp_multiplier_denominator' => 1,
        'is_active' => true,
        ...$overrides,
    ];
}

it('menyimpan tarif baru dengan kode kapital dan masa berlaku', function () {
    $rate = $this->save->execute(rateData(['valid_from' => '2022-04-01', 'valid_until' => '2024-12-31']));

    expect($rate->code)->toBe('PPN11')
        ->and((string) $rate->rate)->toBe('11.0000')
        ->and($rate->valid_until->toDateString())->toBe('2024-12-31')
        ->and(TaxRate::query()->effectiveOn(CarbonImmutable::parse('2023-06-01'))->where('code', 'PPN11')->exists())->toBeTrue()
        ->and(TaxRate::query()->effectiveOn(CarbonImmutable::parse('2025-01-01'))->where('code', 'PPN11')->exists())->toBeFalse();
});

it('memakai tarif dari database di TaxCalculator', function () {
    $rate = TaxRate::query()->where('code', 'PPN12')->sole();
    $this->save->execute(rateData(['code' => 'PPN12', 'name' => $rate->name, 'rate' => '12', 'dpp_multiplier_numerator' => 11, 'dpp_multiplier_denominator' => 12]), $rate);

    $result = app(TaxCalculator::class)->calculate(new TaxDocumentInput(
        lines: [new TaxLineInput(Money::of('2000000'))],
        vatRate: $rate->fresh()->toData(),
    ));

    expect($result->vat->toDecimalString())->toBe('220000.00');
});

it('menolak tarif yang tidak valid', function (array $overrides, string $exception) {
    if (($overrides['account_id'] ?? null) === 'header') {
        $overrides['account_id'] = $this->accountId('1-1');
    }

    expect(fn () => $this->save->execute(rateData($overrides)))->toThrow($exception);
})->with([
    'tarif > 100' => [['rate' => '100.5'], TaxException::class],
    'tarif negatif' => [['rate' => '-1'], MasterDataException::class],
    'tarif float' => [['rate' => 11.5], MasterDataException::class],
    'pengali 0' => [['dpp_multiplier_denominator' => 0], TaxException::class],
    'masa berlaku terbalik' => [['valid_from' => '2026-01-01', 'valid_until' => '2025-01-01'], TaxException::class],
    'kode ganda' => [['code' => 'ppn12'], MasterDataException::class],
    'akun pajak header' => [['account_id' => 'header'], MasterDataException::class],
]);

it('mengunci tarif PPN default dari penonaktifan dan penghapusan', function () {
    $default = TaxRate::query()->where('code', 'PPN12')->sole();

    expect(fn () => $this->save->execute(rateData(['code' => 'PPN12', 'is_active' => false]), $default))
        ->toThrow(TaxException::class, 'Tarif ini adalah tarif PPN default.')
        ->and(fn () => app(DeleteTaxRateAction::class)->execute($default))
        ->toThrow(TaxException::class);

    app(DeleteTaxRateAction::class)->execute(TaxRate::query()->where('code', 'PPN0')->sole());

    expect(TaxRate::query()->where('code', 'PPN0')->exists())->toBeFalse()
        ->and(TaxRate::withTrashed()->where('code', 'PPN0')->exists())->toBeTrue();
});

it('menyimpan pengaturan pajak perusahaan', function () {
    $lux = TaxRate::query()->where('code', 'PPN12-LUX')->value('id');

    app(UpdateTaxSettingsAction::class)->execute([
        'is_pkp' => true,
        'prices_include_vat' => true,
        'pph_final_umkm_enabled' => true,
        'default_vat_rate_id' => $lux,
        'rounding_mode' => 'down',
        'rounding_precision' => 2,
    ]);

    $settings = app(TaxSettingsService::class)->get();

    expect($settings->isPkp)->toBeTrue()
        ->and($settings->pricesIncludeVat)->toBeTrue()
        ->and($settings->pphFinalUmkmEnabled)->toBeTrue()
        ->and($settings->defaultVatRateId)->toBe($lux)
        ->and($settings->rounding->mode)->toBe(TaxRoundingMode::Down)
        ->and($settings->rounding->precision)->toBe(2);
});

it('mewajibkan tarif PPN default yang valid untuk perusahaan PKP', function (mixed $rateCode, string $message) {
    $id = $rateCode === null ? null : TaxRate::query()->where('code', $rateCode)->value('id');

    expect(fn () => app(UpdateTaxSettingsAction::class)->execute([
        'is_pkp' => true,
        'default_vat_rate_id' => $id,
        'rounding_mode' => 'half_up',
        'rounding_precision' => 0,
    ]))->toThrow(TaxException::class, $message);
})->with([
    'kosong' => [null, 'Perusahaan PKP wajib memilih tarif PPN default.'],
    'bukan PPN' => ['PPH23-2', 'Tarif PPN default harus tarif PPN yang aktif.'],
]);
