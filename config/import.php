<?php

declare(strict_types=1);

/*
 * Impor Excel & mutasi bank (PRD 10, D-092).
 */
return [
    // Disk privat tempat file unggahan & file error disimpan (per perusahaan).
    'disk' => env('IMPORT_DISK', 'local'),

    // Batas ukuran file (KB) dan jumlah baris data per file.
    'max_file_kb' => (int) env('IMPORT_MAX_FILE_KB', 10240),
    'max_rows' => (int) env('IMPORT_MAX_ROWS', 5000),
];
