<?php

declare(strict_types=1);

/*
 * Template bagan akun default (PRD 6.2). Disalin ke tabel `accounts` setiap perusahaan saat onboarding;
 * setelah itu perusahaan bebas mengubahnya. Urutan penting: induk harus muncul sebelum anaknya.
 *
 * Kolom: code, name, type, parent (kode induk), header, normal (null = bawaan tipe), cash_bank (null / 'cash' / 'bank').
 * Akun kas/bank sekaligus mendapat detail rekening di `cash_bank_accounts` (D-041).
 * Akun kontra memakai saldo normal kebalikan dari tipenya (asumsi D-028, wajib diverifikasi akuntan).
 */

$account = fn (string $code, string $name, string $type, ?string $parent, bool $header = false, ?string $normal = null, ?string $cashBank = null): array => [
    'code' => $code,
    'name' => $name,
    'type' => $type,
    'parent' => $parent,
    'header' => $header,
    'normal' => $normal,
    'cash_bank' => $cashBank !== null,
    'cash_bank_type' => $cashBank,
];

return [
    $account('1', 'ASET', 'asset', null, header: true),
    $account('1-1', 'Aset Lancar', 'asset', '1', header: true),
    $account('1-1100', 'Kas', 'asset', '1-1', header: true),
    $account('1-1101', 'Kas Besar', 'asset', '1-1100', cashBank: 'cash'),
    $account('1-1102', 'Kas Kecil', 'asset', '1-1100', cashBank: 'cash'),
    $account('1-1200', 'Bank', 'asset', '1-1', header: true),
    $account('1-1201', 'Bank (rekening utama)', 'asset', '1-1200', cashBank: 'bank'),
    $account('1-1300', 'Piutang Usaha', 'asset', '1-1'),
    $account('1-1400', 'Persediaan Barang Dagang', 'asset', '1-1'),
    $account('1-1500', 'PPN Masukan', 'asset', '1-1'),
    $account('1-1600', 'Uang Muka Pembelian', 'asset', '1-1'),
    $account('1-1700', 'Pajak Dibayar di Muka (PPh 23 dipotong pihak lain)', 'asset', '1-1'),
    $account('1-1800', 'Biaya Dibayar di Muka', 'asset', '1-1'),
    $account('1-2', 'Aset Tetap', 'asset', '1', header: true),
    $account('1-2100', 'Peralatan', 'asset', '1-2'),
    $account('1-2200', 'Kendaraan', 'asset', '1-2'),
    $account('1-2300', 'Bangunan', 'asset', '1-2'),
    $account('1-2900', 'Akumulasi Penyusutan', 'asset', '1-2', normal: 'credit'),

    $account('2', 'LIABILITAS', 'liability', null, header: true),
    $account('2-1100', 'Utang Usaha', 'liability', '2'),
    $account('2-1200', 'PPN Keluaran', 'liability', '2'),
    $account('2-1300', 'Utang PPh 21', 'liability', '2'),
    $account('2-1400', 'Utang PPh 23', 'liability', '2'),
    $account('2-1500', 'Utang PPh 4 ayat 2', 'liability', '2'),
    $account('2-1600', 'Utang PPh Final UMKM', 'liability', '2'),
    $account('2-1700', 'Uang Muka Penjualan', 'liability', '2'),
    $account('2-1800', 'Utang Lain-lain', 'liability', '2'),
    $account('2-2100', 'Utang Bank Jangka Panjang', 'liability', '2'),

    $account('3', 'EKUITAS', 'equity', null, header: true),
    $account('3-1000', 'Modal Pemilik', 'equity', '3'),
    $account('3-2000', 'Prive', 'equity', '3', normal: 'debit'),
    $account('3-3000', 'Laba Ditahan', 'equity', '3'),
    $account('3-4000', 'Laba Tahun Berjalan', 'equity', '3'),
    $account('3-9000', 'Saldo Awal Ekuitas', 'equity', '3'),

    $account('4', 'PENDAPATAN', 'revenue', null, header: true),
    $account('4-1000', 'Penjualan', 'revenue', '4'),
    $account('4-1100', 'Retur Penjualan', 'revenue', '4', normal: 'debit'),
    $account('4-1200', 'Diskon Penjualan', 'revenue', '4', normal: 'debit'),
    $account('4-2000', 'Pendapatan Jasa', 'revenue', '4'),
    $account('4-9000', 'Pendapatan Lain-lain', 'revenue', '4'),

    $account('5', 'HARGA POKOK PENJUALAN', 'cogs', null, header: true),
    $account('5-1000', 'HPP Barang Dagang', 'cogs', '5'),
    $account('5-2000', 'Selisih Persediaan (penyesuaian/opname)', 'cogs', '5'),

    $account('6', 'BEBAN OPERASIONAL', 'expense', null, header: true),
    $account('6-1000', 'Beban Gaji', 'expense', '6'),
    $account('6-2000', 'Beban Sewa', 'expense', '6'),
    $account('6-3000', 'Beban Listrik, Air & Internet', 'expense', '6'),
    $account('6-4000', 'Beban Transportasi', 'expense', '6'),
    $account('6-5000', 'Beban Penyusutan', 'expense', '6'),
    $account('6-6000', 'Beban Administrasi Bank', 'expense', '6'),
    $account('6-7000', 'Beban Pajak', 'expense', '6'),
    $account('6-9000', 'Beban Lain-lain', 'expense', '6'),

    // Grup 7 memuat pendapatan lain dan beban lain di bawah satu header (AccountType::canBeChildOf, D-028).
    $account('7', 'PENDAPATAN & BEBAN NON-OPERASIONAL', 'other_income', null, header: true),
    $account('7-1000', 'Pendapatan Bunga', 'other_income', '7'),
    $account('7-2000', 'Beban Bunga', 'other_expense', '7'),
];
