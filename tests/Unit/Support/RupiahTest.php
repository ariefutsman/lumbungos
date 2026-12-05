<?php

declare(strict_types=1);

use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;

it('memformat Rupiah lengkap dengan 2 desimal', function (string $input, string $expected) {
    expect(Rupiah::format($input))->toBe($expected);
})->with([
    ['1234567', 'Rp 1.234.567,00'],
    ['1234567.5', 'Rp 1.234.567,50'],
    ['0', 'Rp 0,00'],
    ['999', 'Rp 999,00'],
    ['1000', 'Rp 1.000,00'],
    ['-2500000.75', '-Rp 2.500.000,75'],
    ['1000000000000', 'Rp 1.000.000.000.000,00'],
]);

it('menampilkan desimal hanya bila tidak nol', function (string $input, string $expected) {
    expect(Rupiah::display($input))->toBe($expected);
})->with([
    ['1234567', 'Rp 1.234.567'],
    ['1234567.00', 'Rp 1.234.567'],
    ['1234567.05', 'Rp 1.234.567,05'],
    ['-15000', '-Rp 15.000'],
]);

it('memformat nilai ringkas untuk dasbor', function (string $input, string $expected) {
    expect(Rupiah::compact($input))->toBe($expected);
})->with([
    ['248700000', 'Rp 248,7 jt'],
    ['1200000000', 'Rp 1,2 M'],
    ['850000', 'Rp 850 rb'],
    ['5000000', 'Rp 5 jt'],
    ['999950000', 'Rp 1 M'],
    ['750', 'Rp 750'],
    ['2500000000000', 'Rp 2,5 T'],
    ['-3400000', '-Rp 3,4 jt'],
]);

it('menerima objek Money', function () {
    expect(Rupiah::format(Money::of('42000')))->toBe('Rp 42.000,00');
});

it('memformat angka tanpa awalan Rp', function () {
    expect(Rupiah::number('1234567.891'))->toBe('1.234.567,89')
        ->and(Rupiah::number('1234567', 0))->toBe('1.234.567')
        ->and(Rupiah::number('-12.5', 4))->toBe('-12,5000');
});
