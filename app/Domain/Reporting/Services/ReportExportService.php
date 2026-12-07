<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Reporting\Contracts\Report;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Exceptions\ReportException;
use App\Domain\Reporting\Exports\ExcelReportExporter;
use App\Domain\Reporting\Exports\PdfReportExporter;
use App\Domain\Reporting\Jobs\ExportReportJob;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor laporan ke PDF/Excel (PRD 12). Laporan kecil langsung diunduh; di atas ambang baris
 * diproses di antrean dan tautan unduhnya dikirim lewat notifikasi.
 */
final class ReportExportService
{
    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly PdfReportExporter $pdf,
        private readonly ExcelReportExporter $excel,
        private readonly CurrentCompany $currentCompany,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return StreamedResponse|null null = dikirim ke antrean
     */
    public function export(User $user, string $key, array $filters, ExportFormat $format): ?StreamedResponse
    {
        $report = $this->authorized($user, $key);
        $reportFilters = ReportFilters::of($filters);

        if ($this->shouldQueue($report, $reportFilters, $user)) {
            ExportReportJob::dispatch($this->currentCompany->getOrFail()->getKey(), $user->getKey(), $key, $filters, $format);

            return null;
        }

        $document = $report->document($reportFilters, $user);
        $content = $this->render($document, $format);

        return response()->streamDownload(fn () => print ($content), $this->filename($document, $format), ['Content-Type' => $format->mime()]);
    }

    public function authorized(User $user, string $key): Report
    {
        $report = $this->registry->get($key);

        if (! $report->authorize($user)) {
            throw ReportException::make('unauthorized');
        }

        return $report;
    }

    public function shouldQueue(Report $report, ReportFilters $filters, User $user): bool
    {
        return $report->estimateRows($filters, $user) > (int) config('reports.export_queue_threshold');
    }

    public function render(ReportDocument $document, ExportFormat $format): string
    {
        if ($format === ExportFormat::Pdf) {
            return $this->pdf->render($document);
        }

        $path = tempnam(sys_get_temp_dir(), 'lumbung-report-');

        try {
            $this->excel->write($document, $path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    public function filename(ReportDocument $document, ExportFormat $format): string
    {
        return Str::slug($document->title).'-'.now()->format('Ymd-His').'.'.$format->extension();
    }
}
