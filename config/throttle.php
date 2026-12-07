<?php

declare(strict_types=1);

/*
 * Batas laju permintaan (PRD 16). Login, reset kata sandi, dan verifikasi email memakai batas bawaan Filament.
 * Format: [jumlah maksimum, rentang dalam detik].
 */
return [
    // Cetak & unduh laporan (route), per user.
    'report_files' => [30, 60],

    // Ekspor laporan PDF/Excel, per user.
    'report_exports' => [10, 60],

    // Unggah impor Excel dan mutasi bank, per user.
    'imports' => [10, 60],

    // Pendaftaran perusahaan baru yang berhasil, per alamat IP.
    'registrations' => [3, 3600],
];
