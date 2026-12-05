<?php

declare(strict_types=1);

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\CurrentCompany;

/*
 * PRD 4 langkah 3 & PRD 9.2: onboarding menyiapkan tarif & pengaturan pajak, satuan, dan rekening kas/bank bawaan.
 */

it('membuat tarif pajak default sesuai PRD 9.2', function () {
    $this->inCompany($this->createCompany());

    $rates = TaxRate::query()->orderBy('id')->get()->map(fn (TaxRate $rate): array => [
        $rate->code, $rate->type, (string) $rate->rate, $rate->multiplierLabel(), $rate->account_id, $rate->is_active,
    ])->all();

    expect($rates)->toBe([
        ['PPN12', TaxType::Vat, '12.0000', '11/12', null, true],
        ['PPN12-LUX', TaxType::Vat, '12.0000', '1', null, true],
        ['PPN0', TaxType::Vat, '0.0000', '1', null, true],
        ['PPH23-2', TaxType::Pph23, '2.0000', '1', null, true],
        ['PPH23-15', TaxType::Pph23, '15.0000', '1', null, true],
        ['PPH4-2-SEWA', TaxType::Pph42, '10.0000', '1', null, true],
        ['PPH-FINAL-UMKM', TaxType::PphFinalUmkm, '0.5000', '1', null, true],
    ])->and(TaxRate::query()->where('code', 'PPN12')->sole()->effectiveRateLabel())->toBe('11%');
});

it('membuat pengaturan pajak default yang paling aman', function () {
    $this->inCompany($this->createCompany());

    $settings = app(TaxSettingsService::class)->get();

    expect($settings->isPkp)->toBeFalse()
        ->and($settings->pricesIncludeVat)->toBeFalse()
        ->and($settings->pphFinalUmkmEnabled)->toBeFalse()
        ->and($settings->defaultVatRateId)->toBe(TaxRate::query()->where('code', 'PPN12')->value('id'))
        ->and($settings->rounding->mode)->toBe(TaxRoundingMode::HalfUp)
        ->and($settings->rounding->precision)->toBe(0);
});

it('membuat satuan bawaan dan detail rekening kas/bank dari template COA', function () {
    $this->inCompany($this->createCompany());

    expect(Unit::query()->orderBy('id')->pluck('code')->all())->toBe(['PCS', 'BOX', 'KG', 'LTR', 'UNIT', 'JAM']);

    $details = CashBankAccount::query()->with('account')->get()
        ->mapWithKeys(fn (CashBankAccount $row): array => [$row->account->code => $row->type])
        ->all();

    expect($details)->toBe([
        '1-1101' => CashBankType::Cash,
        '1-1102' => CashBankType::Cash,
        '1-1201' => CashBankType::Bank,
    ]);
});

it('memisahkan master data antar perusahaan', function () {
    $a = $this->createCompany();
    $b = $this->createCompany();

    $countA = app(CurrentCompany::class)->run($a, fn () => TaxRate::query()->count());
    app(CurrentCompany::class)->run($b, fn () => TaxRate::query()->where('code', 'PPN0')->delete());

    expect(app(CurrentCompany::class)->run($a, fn () => TaxRate::query()->count()))->toBe($countA)
        ->and(app(CurrentCompany::class)->run($b, fn () => TaxRate::query()->count()))->toBe($countA - 1);
});

it('melengkapi data bawaan perusahaan lama lewat perintah sinkronisasi secara idempoten', function () {
    $company = $this->createCompany();

    app(CurrentCompany::class)->run($company, function () {
        TaxRate::query()->forceDelete();
        CompanySetting::query()->where('key', 'like', 'tax.%')->delete();
        CashBankAccount::query()->forceDelete();
        Unit::query()->forceDelete();
    });

    $this->artisan('lumbungos:sync-company-defaults')->assertSuccessful();
    $this->artisan('lumbungos:sync-company-defaults')->assertSuccessful();

    app(CurrentCompany::class)->run($company, function () {
        expect(TaxRate::query()->count())->toBe(7)
            ->and(Unit::query()->count())->toBe(6)
            ->and(CashBankAccount::query()->count())->toBe(3)
            ->and(app(TaxSettingsService::class)->get()->defaultVatRateId)->toBe(TaxRate::query()->where('code', 'PPN12')->value('id'))
            ->and(Account::query()->where('is_cash_bank', true)->count())->toBe(3);
    });
});
