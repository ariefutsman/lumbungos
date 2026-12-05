<?php

declare(strict_types=1);

use App\Support\Money\Money;
use Brick\Math\RoundingMode;

it('menyimpan nilai dengan skala 2 desimal', function () {
    expect(Money::of('1234567')->toDecimalString())->toBe('1234567.00')
        ->and(Money::of(1500)->toDecimalString())->toBe('1500.00')
        ->and(Money::zero()->toDecimalString())->toBe('0.00');
});

it('membulatkan setengah ke atas secara default', function () {
    expect(Money::of('10.005')->toDecimalString())->toBe('10.01')
        ->and(Money::of('10.004')->toDecimalString())->toBe('10.00')
        ->and(Money::of('-10.005')->toDecimalString())->toBe('-10.01');
});

it('menjumlahkan dan mengurangkan tanpa kehilangan presisi', function () {
    // 0.1 + 0.2 bermasalah pada float, tidak pada Money.
    expect(Money::of('0.1')->plus('0.2')->toDecimalString())->toBe('0.30')
        ->and(Money::of('100000')->minus(Money::of('99999.99'))->toDecimalString())->toBe('0.01');
});

it('menjumlahkan banyak nilai sekaligus', function () {
    expect(Money::sum(['1000.50', 2000, Money::of('0.50')])->toDecimalString())->toBe('3001.00')
        ->and(Money::sum([])->isZero())->toBeTrue();
});

it('mengalikan dan membagi dengan pembulatan HALF_UP', function () {
    expect(Money::of('100000')->multipliedBy('0.11')->toDecimalString())->toBe('11000.00')
        ->and(Money::of('100')->dividedBy(3)->toDecimalString())->toBe('33.33')
        ->and(Money::of('100')->dividedBy(3, RoundingMode::Up)->toDecimalString())->toBe('33.34');
});

it('membulatkan ke rupiah penuh untuk nilai pajak', function () {
    expect(Money::of('10999.50')->roundToWholeRupiah()->toDecimalString())->toBe('11000.00')
        ->and(Money::of('10999.49')->roundToWholeRupiah()->toDecimalString())->toBe('10999.00');
});

it('membandingkan nilai', function () {
    $a = Money::of('500');

    expect($a->isEqualTo('500.00'))->toBeTrue()
        ->and($a->isGreaterThan(499))->toBeTrue()
        ->and($a->isLessThan(Money::of('500.01')))->toBeTrue()
        ->and($a->negated()->isNegative())->toBeTrue()
        ->and($a->negated()->abs()->isEqualTo($a))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue();
});

it('tidak menerima float', function () {
    Money::of(0.1);
})->throws(TypeError::class);

it('bersifat immutable', function () {
    $a = Money::of('100');
    $a->plus('50');

    expect($a->toDecimalString())->toBe('100.00');
});

it('diserialisasi sebagai string desimal', function () {
    expect(json_encode(['total' => Money::of('12.5')]))->toBe('{"total":"12.50"}')
        ->and((string) Money::of(7))->toBe('7.00');
});
