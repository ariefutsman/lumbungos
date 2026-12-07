<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

/**
 * Laporan siap tampil/ekspor (PRD 12): judul, keterangan filter, ringkasan, dan satu atau lebih tabel.
 * Dipakai bersama oleh halaman laporan, ekspor PDF, dan ekspor Excel agar isinya selalu sama.
 */
final readonly class ReportDocument
{
    /**
     * @param  list<string>  $subtitle  keterangan filter (periode, cabang, ...)
     * @param  list<ReportSection>  $sections
     * @param  array<string, string>  $badges  label → warna (success, danger, warning) di kanan judul
     */
    public function __construct(
        public string $title,
        public array $subtitle,
        public array $sections,
        public array $badges = [],
    ) {}

    public function rowCount(): int
    {
        return array_sum(array_map(fn (ReportSection $section): int => count($section->rows), $this->sections));
    }
}
