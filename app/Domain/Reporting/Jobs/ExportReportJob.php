<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Jobs;

use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Services\ReportExportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ekspor laporan besar di antrean atas nama user peminta, dalam konteks perusahaannya.
 * File disimpan di disk lokal; tautan unduh bertanda tangan dikirim lewat notifikasi database.
 */
class ExportReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public readonly int $companyId,
        public readonly int $userId,
        public readonly string $reportKey,
        public readonly array $filters,
        public readonly ExportFormat $format,
    ) {}

    public function handle(CurrentCompany $currentCompany, ReportExportService $exports): void
    {
        $company = Company::query()->find($this->companyId);
        $user = User::query()->find($this->userId);

        if ($company === null || $user === null) {
            return;
        }

        $currentCompany->run($company, function () use ($company, $user, $exports): void {
            $previous = Auth::user();
            Auth::setUser($user);

            try {
                $report = $exports->authorized($user, $this->reportKey);
                $document = $report->document(ReportFilters::of($this->filters), $user);
                $file = Str::uuid()->toString().'.'.$this->format->extension();
                $path = self::path($company->getKey(), $user->getKey(), $file);

                Storage::disk('local')->put($path, $exports->render($document, $this->format));

                $url = URL::temporarySignedRoute('filament.app.reports.download', now()->addDays((int) config('reports.download_link_days')), [
                    'tenant' => $company->slug,
                    'company' => $company->getKey(),
                    'file' => $file,
                    'name' => $exports->filename($document, $this->format),
                ]);

                Notification::make()
                    ->success()
                    ->title(__('reports.export.ready_title'))
                    ->body(__('reports.export.ready_body', ['report' => $document->title, 'format' => $this->format->label()]))
                    ->actions([Action::make('download')->label(__('reports.export.download'))->url($url, shouldOpenInNewTab: true)])
                    ->sendToDatabase($user);
            } catch (Throwable $exception) {
                if (! $exception instanceof DomainException) {
                    report($exception);
                }

                Notification::make()
                    ->danger()
                    ->title(__('reports.export.failed_title'))
                    ->body($exception instanceof DomainException ? $exception->getMessage() : __('reports.export.failed_body'))
                    ->sendToDatabase($user);
            } finally {
                $previous === null ? Auth::forgetUser() : Auth::setUser($previous);
            }
        });
    }

    public static function path(int $companyId, int $userId, string $file): string
    {
        return "exports/{$companyId}/{$userId}/{$file}";
    }
}
