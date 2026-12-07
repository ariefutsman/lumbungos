<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Exceptions\ReportException;
use App\Domain\Reporting\Jobs\ExportReportJob;
use App\Domain\Reporting\Services\ReportExportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cetak laporan (PDF dibuka di tab baru) dan unduh hasil ekspor dari antrean.
 * Keduanya di dalam panel perusahaan, jadi tenant & keanggotaan sudah diperiksa middleware panel.
 */
final class ReportFileController
{
    public function print(Request $request, ReportExportService $exports, string $tenant, string $report): Response
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $instance = $exports->authorized($user, $report);
        } catch (ReportException) {
            abort(403);
        }

        $filters = ReportFilters::of((array) $request->query('filters', []));

        if ($exports->shouldQueue($instance, $filters, $user)) {
            return response(__('reports.errors.too_large_to_print'), 422);
        }

        $document = $instance->document($filters, $user);

        return response($exports->render($document, ExportFormat::Pdf), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$exports->filename($document, ExportFormat::Pdf).'"',
        ]);
    }

    public function download(Request $request, CurrentCompany $currentCompany): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        /** @var User $user */
        $user = $request->user();
        $company = $currentCompany->getOrFail();
        abort_unless((int) $request->query('company') === $company->getKey(), 403);

        $file = (string) $request->query('file');
        abort_unless(preg_match('/^[0-9a-f-]{36}\.(pdf|xlsx)$/', $file) === 1, 404);

        $path = ExportReportJob::path($company->getKey(), $user->getKey(), $file);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, (string) $request->query('name', $file));
    }
}
