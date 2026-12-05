<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\DocumentNumberFormatter;

/*
 * PRD 6.4: format penomoran dokumen (D-030).
 */

beforeEach(function () {
    $this->formatter = new DocumentNumberFormatter;
});

it('membentuk nomor dari token', function (string $format, string $expected) {
    expect($this->formatter->render($format, 'PST', new DateTimeImmutable('2026-12-08'), 7))->toBe($expected);
})->with([
    ['INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}', 'INV/PST/2026/12/00007'],
    ['JU-{YY}{MM}-{SEQ:3}', 'JU-2612-007'],
    ['KW{SEQ:1}', 'KW7'],
]);

it('menentukan cakupan urutan dari token', function () {
    expect($this->formatter->usesBranch('A/{BRANCH}/{SEQ:3}'))->toBeTrue()
        ->and($this->formatter->usesBranch('A/{SEQ:3}'))->toBeFalse()
        ->and($this->formatter->resetsMonthly('A/{YYYY}/{MM}/{SEQ:3}'))->toBeTrue()
        ->and($this->formatter->resetsYearly('A/{YY}/{SEQ:3}'))->toBeTrue()
        ->and($this->formatter->resetsMonthly('A/{YY}/{SEQ:3}'))->toBeFalse();
});

it('menerima format yang valid', function (string $format) {
    expect($this->formatter->validate($format))->toBeNull();
})->with([
    'INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}',
    'JV-{SEQ:10}',
    'kw.{YY}_{SEQ:4}',
]);

it('menolak format yang tidak valid', function (string $format, string $error) {
    expect($this->formatter->validate($format))->toBe($error);
})->with([
    'kosong' => ['  ', 'empty'],
    'tanpa SEQ' => ['INV/{YYYY}', 'sequence_required'],
    'dua SEQ' => ['{SEQ:2}{SEQ:3}', 'sequence_required'],
    'digit nol' => ['A{SEQ:0}', 'sequence_digits'],
    'digit 11' => ['A{SEQ:11}', 'sequence_digits'],
    'token asing' => ['A/{DATE}/{SEQ:3}', 'unknown_token'],
    'kurung lepas' => ['A/{SEQ:3}}', 'unknown_token'],
    'spasi' => ['A B/{SEQ:3}', 'characters'],
    'terlalu panjang' => [str_repeat('A', 45).'/{BRANCH}/{SEQ:3}', 'too_long'],
]);
