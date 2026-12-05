<?php

declare(strict_types=1);

use App\Domain\Inventory\DTOs\StockState;
use App\Domain\Inventory\Services\AverageCost;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;

/*
 * Rumus rata-rata tertimbang bergerak (PRD 7.6, D-043) tanpa float.
 */

it('menghitung rata-rata baru dari nilai lama dan nilai masuk', function () {
    $state = AverageCost::in(StockState::of('10', '10000', '1000'), Decimal::qty('5'), Money::of('6500'));

    expect((string) $state->qty)->toBe('15.0000')
        ->and($state->value->toDecimalString())->toBe('16500.00')
        ->and((string) $state->avgCost)->toBe('1100.000000');
});

it('membulatkan rata-rata ke 6 desimal', function () {
    $state = AverageCost::in(StockState::empty(), Decimal::qty('3'), Money::of('1000'));

    expect((string) $state->avgCost)->toBe('333.333333');
});

it('mengeluarkan barang dengan biaya rata-rata dan menghabiskan sisa nilai', function () {
    [$cost, $next] = AverageCost::out(StockState::of('3', '1000', '333.333333'), Decimal::qty('2'));
    expect($cost->toDecimalString())->toBe('666.67')
        ->and($next->value->toDecimalString())->toBe('333.33');

    [$cost, $next] = AverageCost::out($next, Decimal::qty('1'));
    expect($cost->toDecimalString())->toBe('333.33')
        ->and($next->value->isZero())->toBeTrue()
        ->and((string) $next->avgCost)->toBe('333.333333');
});

it('memakai biaya masuk sebagai rata-rata bila stok masih minus', function () {
    $state = AverageCost::in(StockState::of('-5', '-5000', '1000'), Decimal::qty('2'), Money::of('2400'));

    expect((string) $state->qty)->toBe('-3.0000')
        ->and((string) $state->avgCost)->toBe('1200.000000');
});

it('menolak angka float', function () {
    Decimal::of(1.5);
})->throws(InvalidArgumentException::class);
