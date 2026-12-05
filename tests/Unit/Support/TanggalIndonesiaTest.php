<?php

declare(strict_types=1);

use App\Support\Formatting\TanggalIndonesia;
use Carbon\CarbonImmutable;

it('memformat tanggal untuk tabel (d/m/Y)', function () {
    expect(TanggalIndonesia::table('2026-12-08'))->toBe('08/12/2026');
});

it('memformat tanggal untuk teks', function () {
    expect(TanggalIndonesia::short('2026-12-08'))->toBe('8 Des 2026')
        ->and(TanggalIndonesia::short(CarbonImmutable::create(2026, 5, 1)))->toBe('1 Mei 2026')
        ->and(TanggalIndonesia::long('2026-08-17'))->toBe('17 Agustus 2026')
        ->and(TanggalIndonesia::period('2026-12-31'))->toBe('Desember 2026');
});

it('memakai singkatan bulan Indonesia', function () {
    $short = array_map(TanggalIndonesia::monthShort(...), range(1, 12));

    expect($short)->toBe(['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']);
});

it('menolak nomor bulan yang tidak valid', function () {
    TanggalIndonesia::monthName(13);
})->throws(InvalidArgumentException::class);
