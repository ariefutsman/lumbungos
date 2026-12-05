<?php

declare(strict_types=1);

use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\DTOs\TaxRateData;
use App\Domain\Tax\DTOs\TaxResult;
use App\Domain\Tax\DTOs\TaxRounding;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Services\TaxCalculator;
use App\Support\Money\Money;
use Tests\TestCase;

/*
 * PRD 9.3 & AC Fase 3: TaxCalculator (inclusive, exclusive, diskon, non-PKP, PPh 23, DPP nilai lain, pembulatan).
 * Memakai TestCase hanya agar pesan galat (lang/id) tersedia; tanpa database.
 */

uses(TestCase::class);

function ppn12(): TaxRateData
{
    return new TaxRateData('PPN12', TaxType::Vat, '12', 11, 12);
}

function ppn12Lux(): TaxRateData
{
    return new TaxRateData('PPN12-LUX', TaxType::Vat, '12');
}

function pph23(): TaxRateData
{
    return new TaxRateData('PPH23-2', TaxType::Pph23, '2');
}

function line(string $amount, string $discount = '0', bool $vat = true, bool $pph = true): TaxLineInput
{
    return new TaxLineInput(Money::of($amount), Money::of($discount), $vat, $pph);
}

/**
 * @param  list<TaxLineInput>  $lines
 */
function calc(array $lines, ?TaxRateData $vat = null, bool $inclusive = false, bool $pkp = true, ?TaxRateData $pph = null, string $documentDiscount = '0', ?TaxRounding $rounding = null): TaxResult
{
    return (new TaxCalculator)->calculate(new TaxDocumentInput(
        lines: $lines,
        pricesIncludeVat: $inclusive,
        chargesVat: $pkp,
        vatRate: $vat,
        withholdingRate: $pph,
        documentDiscount: Money::of($documentDiscount),
        rounding: $rounding,
    ));
}

/**
 * Jumlah rincian per baris harus selalu sama persis dengan total dokumen.
 */
function expectLinesBalance(TaxResult $result): void
{
    $sum = fn (string $field): string => Money::sum(array_map(fn ($line) => $line->{$field}, $result->lines))->toDecimalString();

    expect($sum('dpp'))->toBe($result->dpp->toDecimalString())
        ->and($sum('vat'))->toBe($result->vat->toDecimalString())
        ->and($sum('vatBase'))->toBe($result->vatBase->toDecimalString())
        ->and($sum('withholding'))->toBe($result->withholding->toDecimalString());
}

it('menghitung PPN exclusive dengan DPP nilai lain 11/12', function () {
    $result = calc([line('1000000')], ppn12());

    expect($result->dpp->toDecimalString())->toBe('1000000.00')
        ->and($result->vatBase->toDecimalString())->toBe('916666.67')
        ->and($result->vat->toDecimalString())->toBe('110000.00')
        ->and($result->total()->toDecimalString())->toBe('1110000.00');
    expectLinesBalance($result);
});

it('menghitung PPN exclusive dengan DPP penuh (barang mewah)', function () {
    $result = calc([line('1000000')], ppn12Lux());

    expect($result->vatBase->toDecimalString())->toBe('1000000.00')
        ->and($result->vat->toDecimalString())->toBe('120000.00')
        ->and($result->total()->toDecimalString())->toBe('1120000.00');
});

it('menghitung PPN inclusive dengan DPP nilai lain 11/12', function () {
    $result = calc([line('1110000')], ppn12(), inclusive: true);

    expect($result->dpp->toDecimalString())->toBe('1000000.00')
        ->and($result->vat->toDecimalString())->toBe('110000.00')
        ->and($result->total()->toDecimalString())->toBe('1110000.00');
    expectLinesBalance($result);
});

it('membulatkan DPP inclusive ke rupiah penuh dan PPN = total − DPP', function () {
    // 100.000 / 1,11 = 90.090,09 → DPP 90.090; PPN 9.910.
    $result = calc([line('100000')], ppn12(), inclusive: true);

    expect($result->dpp->toDecimalString())->toBe('90090.00')
        ->and($result->vat->toDecimalString())->toBe('9910.00')
        ->and($result->vatBase->toDecimalString())->toBe('82582.50')
        ->and($result->total()->toDecimalString())->toBe('100000.00');
});

it('menghitung PPN inclusive dengan DPP penuh', function () {
    $result = calc([line('112000')], ppn12Lux(), inclusive: true);

    expect($result->dpp->toDecimalString())->toBe('100000.00')
        ->and($result->vat->toDecimalString())->toBe('12000.00');
});

it('mengurangi diskon baris sebelum menghitung PPN', function () {
    $result = calc([
        TaxLineInput::fromQuantity('3', Money::of('150000'), Money::of('50000')),
        line('200000'),
    ], ppn12());

    expect($result->subtotal->toDecimalString())->toBe('650000.00')
        ->and($result->lineDiscount->toDecimalString())->toBe('50000.00')
        ->and($result->dpp->toDecimalString())->toBe('600000.00')
        ->and($result->vat->toDecimalString())->toBe('66000.00')
        ->and($result->lines[0]->vat->toDecimalString())->toBe('44000.00')
        ->and($result->lines[1]->vat->toDecimalString())->toBe('22000.00');
    expectLinesBalance($result);
});

it('membagi diskon dokumen secara proporsional ke baris', function () {
    $result = calc([line('300000'), line('100000')], ppn12(), documentDiscount: '40000');

    expect($result->documentDiscount->toDecimalString())->toBe('40000.00')
        ->and($result->lines[0]->discount->toDecimalString())->toBe('30000.00')
        ->and($result->lines[1]->discount->toDecimalString())->toBe('10000.00')
        ->and($result->dpp->toDecimalString())->toBe('360000.00')
        ->and($result->vat->toDecimalString())->toBe('39600.00')
        ->and($result->total()->toDecimalString())->toBe('399600.00');
    expectLinesBalance($result);
});

it('menaruh sisa pembulatan diskon dokumen di baris terbesar', function () {
    $result = calc([line('100000'), line('100000'), line('100000')], ppn12(), documentDiscount: '100');

    expect(array_map(fn ($line) => $line->discount->toDecimalString(), $result->lines))
        ->toBe(['33.34', '33.33', '33.33'])
        ->and($result->dpp->toDecimalString())->toBe('299900.00');
    expectLinesBalance($result);
});

it('hanya mengenakan PPN pada baris yang kena PPN', function () {
    $result = calc([line('1000000'), line('500000', vat: false)], ppn12());

    expect($result->dpp->toDecimalString())->toBe('1500000.00')
        ->and($result->vatBase->toDecimalString())->toBe('916666.67')
        ->and($result->vat->toDecimalString())->toBe('110000.00')
        ->and($result->lines[1]->vat->toDecimalString())->toBe('0.00')
        ->and($result->total()->toDecimalString())->toBe('1610000.00');
    expectLinesBalance($result);
});

it('tidak menghitung PPN bila penjual bukan PKP', function (bool $inclusive) {
    $result = calc([line('1000000')], ppn12(), inclusive: $inclusive, pkp: false);

    expect($result->vat->toDecimalString())->toBe('0.00')
        ->and($result->vatBase->toDecimalString())->toBe('0.00')
        ->and($result->dpp->toDecimalString())->toBe('1000000.00')
        ->and($result->total()->toDecimalString())->toBe('1000000.00')
        ->and($result->vatRate)->toBeNull();
})->with(['exclusive' => false, 'inclusive' => true]);

it('menghitung PPN 0% (ekspor/dibebaskan) dengan DPP tetap tercatat', function () {
    $result = calc([line('1000000')], new TaxRateData('PPN0', TaxType::Vat, '0'));

    expect($result->vat->toDecimalString())->toBe('0.00')
        ->and($result->vatBase->toDecimalString())->toBe('1000000.00')
        ->and($result->total()->toDecimalString())->toBe('1000000.00');
});

it('menghitung PPh 23 dari DPP pada harga exclusive', function () {
    $result = calc([line('5000000')], ppn12(), pph: pph23());

    expect($result->vat->toDecimalString())->toBe('550000.00')
        ->and($result->withholdingBase->toDecimalString())->toBe('5000000.00')
        ->and($result->withholding->toDecimalString())->toBe('100000.00')
        ->and($result->total()->toDecimalString())->toBe('5550000.00')
        ->and($result->amountDue()->toDecimalString())->toBe('5450000.00');
    expectLinesBalance($result);
});

it('menghitung PPh 23 dari DPP (bukan dari total) pada harga inclusive', function () {
    $result = calc([line('5550000')], ppn12(), inclusive: true, pph: pph23());

    expect($result->dpp->toDecimalString())->toBe('5000000.00')
        ->and($result->withholding->toDecimalString())->toBe('100000.00')
        ->and($result->amountDue()->toDecimalString())->toBe('5450000.00');
});

it('mengenakan PPh hanya pada baris yang ditandai (mis. jasa)', function () {
    $result = calc([line('1000000', pph: false), line('2000000')], ppn12(), pph: pph23());

    expect($result->withholdingBase->toDecimalString())->toBe('2000000.00')
        ->and($result->withholding->toDecimalString())->toBe('40000.00')
        ->and($result->lines[0]->withholding->toDecimalString())->toBe('0.00')
        ->and($result->lines[1]->withholding->toDecimalString())->toBe('40000.00');
    expectLinesBalance($result);
});

it('menghitung PPh 4 ayat 2 sewa tanpa PPN dari pemilik non-PKP', function () {
    $result = calc([line('10000000')], ppn12(), pkp: false, pph: new TaxRateData('PPH4-2-SEWA', TaxType::Pph42, '10'));

    expect($result->vat->toDecimalString())->toBe('0.00')
        ->and($result->withholding->toDecimalString())->toBe('1000000.00')
        ->and($result->amountDue()->toDecimalString())->toBe('9000000.00');
});

it('membulatkan pajak HALF_UP ke rupiah penuh secara bawaan', function (string $dpp, string $expected) {
    expect(calc([line($dpp)], ppn12())->vat->toDecimalString())->toBe($expected);
})->with([
    // 50 × 11% = 5,5 → 6; 150 × 11% = 16,5 → 17 (bukan pembulatan bankir 16); 140 × 11% = 15,4 → 15.
    ['50', '6.00'],
    ['150', '17.00'],
    ['140', '15.00'],
]);

it('mengikuti aturan pembulatan dari pengaturan', function (TaxRoundingMode $mode, int $precision, string $expected) {
    // 12.345,67 × 11% = 1.358,0237
    $result = calc([line('12345.67')], ppn12(), rounding: new TaxRounding($mode, $precision));

    expect($result->vat->toDecimalString())->toBe($expected);
})->with([
    'half up, rupiah penuh' => [TaxRoundingMode::HalfUp, 0, '1358.00'],
    'ke atas, rupiah penuh' => [TaxRoundingMode::Up, 0, '1359.00'],
    'ke bawah, rupiah penuh' => [TaxRoundingMode::Down, 0, '1358.00'],
    'half up, sen' => [TaxRoundingMode::HalfUp, 2, '1358.02'],
]);

it('menghitung pajak per dokumen, bukan menjumlah pembulatan per baris', function () {
    // 3 × 10.005 = 30.015 × 11% = 3.301,65 → 3.302. Per baris 1.100,55 → 1.101 × 3 = 3.303 (selisih 1).
    $result = calc([line('10005'), line('10005'), line('10005')], ppn12());

    expect($result->vat->toDecimalString())->toBe('3302.00')
        ->and(array_map(fn ($line) => $line->vat->toDecimalString(), $result->lines))->toBe(['1100.00', '1101.00', '1101.00']);
    expectLinesBalance($result);
});

it('menghitung nilai baris dari qty desimal tanpa float', function () {
    $line = TaxLineInput::fromQuantity('2.5000', Money::of('15000.33'));

    expect($line->amount->toDecimalString())->toBe('37500.83');
});

it('menolak input yang tidak valid', function (Closure $run, string $message) {
    expect($run)->toThrow(TaxException::class, $message);
})->with([
    'diskon baris > nilai' => [fn () => calc([line('100', '150')], ppn12()), 'Diskon tidak boleh melebihi nilai transaksi.'],
    'diskon dokumen > nilai' => [fn () => calc([line('100')], ppn12(), documentDiscount: '101'), 'Diskon tidak boleh melebihi nilai transaksi.'],
    'tarif PPN bukan PPN' => [fn () => calc([line('100')], pph23()), 'Tarif PPH23-2 bukan tarif PPN.'],
    'PPh Final UMKM per dokumen' => [fn () => calc([line('100')], pph: new TaxRateData('PPH-FINAL-UMKM', TaxType::PphFinalUmkm, '0.5')), 'Tarif PPH-FINAL-UMKM bukan PPh yang dipotong per dokumen.'],
]);
