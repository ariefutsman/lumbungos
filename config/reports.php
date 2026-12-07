<?php

declare(strict_types=1);

return [
    // Ekspor di atas jumlah baris ini diproses di antrean dan dikirim lewat notifikasi (PRD 12).
    'export_queue_threshold' => (int) env('REPORT_EXPORT_QUEUE_THRESHOLD', 10000),

    // Baris maksimum per tabel yang ditampilkan di layar; data lengkap lewat ekspor.
    'display_row_limit' => 1000,

    // Masa berlaku tautan unduh hasil ekspor di antrean (hari).
    'download_link_days' => 7,

    // Cache widget dasbor (detik); dibatalkan saat jurnal diposting/di-void.
    'dashboard_cache_seconds' => 300,
];
