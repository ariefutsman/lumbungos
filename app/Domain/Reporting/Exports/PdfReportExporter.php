<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exports;

use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * PDF laporan (DESIGN 8): kop perusahaan, judul, keterangan filter, tabel dengan garis header hijau tua.
 * Halaman mendatar bila ada tabel dengan lebih dari 6 kolom.
 */
final class PdfReportExporter
{
    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function render(ReportDocument $document): string
    {
        $company = $this->currentCompany->getOrFail();
        $wide = array_filter($document->sections, fn (ReportSection $section): bool => count($section->columns) > 6) !== [];

        return Pdf::loadView('pdf.report', [
            'document' => $document,
            'company' => $company,
            'logo' => $this->logo($company),
            'printedAt' => now()->timezone($company->timezone ?: config('app.timezone')),
        ])->setPaper('a4', $wide ? 'landscape' : 'portrait')->output();
    }

    private function logo(Company $company): string
    {
        $path = filled($company->logo_path) && Storage::disk('public')->exists((string) $company->logo_path)
            ? Storage::disk('public')->path((string) $company->logo_path)
            : public_path('images/brand/logo-mark-mono.svg');

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
