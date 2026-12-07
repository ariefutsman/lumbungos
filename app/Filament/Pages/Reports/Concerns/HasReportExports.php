<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports\Concerns;

use App\Domain\Reporting\Contracts\Report;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Services\ReportExportService;
use App\Filament\Support\DomainAction;
use App\Models\User;
use App\Support\Throttle\ActionThrottle;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tombol Cetak (PDF di tab baru) dan Ekspor PDF/Excel untuk halaman laporan (PRD 12).
 * Isi ekspor dibangun dari kelas laporan yang sama dengan filter halaman saat ini.
 */
trait HasReportExports
{
    /**
     * @return class-string<Report>
     */
    abstract public static function reportClass(): string;

    /**
     * @return array<string, mixed>
     */
    protected function reportFilterValues(): array
    {
        return $this->filters;
    }

    /**
     * @return list<Action|ActionGroup>
     */
    protected function reportActions(): array
    {
        return [
            Action::make('print')
                ->label(__('reports.actions.print'))
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('filament.app.reports.print', [
                    'tenant' => Filament::getTenant(),
                    'report' => static::reportClass()::key(),
                    'filters' => array_filter($this->reportFilterValues(), fn ($value): bool => $value !== null && $value !== ''),
                ]), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('exportPdf')
                    ->label(__('reports.actions.export_pdf'))
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(fn (): ?StreamedResponse => $this->exportReport(ExportFormat::Pdf)),
                Action::make('exportExcel')
                    ->label(__('reports.actions.export_excel'))
                    ->icon(Heroicon::OutlinedTableCells)
                    ->action(fn (): ?StreamedResponse => $this->exportReport(ExportFormat::Excel)),
            ])
                ->label(__('reports.actions.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->button()
                ->color('gray'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return $this->reportActions();
    }

    protected function exportReport(ExportFormat $format): ?StreamedResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $response = DomainAction::run(function () use ($user, $format): ?StreamedResponse {
            ActionThrottle::hit('report_exports', $user->id);

            return app(ReportExportService::class)
                ->export($user, static::reportClass()::key(), $this->reportFilterValues(), $format);
        });

        if ($response === null) {
            Notification::make()
                ->info()
                ->title(__('reports.export.queued_title'))
                ->body(__('reports.export.queued_body'))
                ->send();
        }

        return $response;
    }
}
