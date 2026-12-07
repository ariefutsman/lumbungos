<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Contracts;

use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Satu laporan (PRD 12): satu sumber data untuk tampilan, PDF, dan Excel.
 * Filter berupa array sederhana agar bisa dikirim ke antrean ekspor.
 */
interface Report
{
    /** Kunci unik di registri (dipakai di URL cetak dan job ekspor). */
    public static function key(): string;

    public function title(): string;

    public function authorize(User $user): bool;

    public function document(ReportFilters $filters, User $user): ReportDocument;

    /** Perkiraan jumlah baris tanpa membangun laporan; > ambang → ekspor lewat antrean. */
    public function estimateRows(ReportFilters $filters, User $user): int;
}
