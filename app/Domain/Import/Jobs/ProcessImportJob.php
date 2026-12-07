<?php

declare(strict_types=1);

namespace App\Domain\Import\Jobs;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Models\ImportBatch;
use App\Domain\Import\Services\ErrorFileExporter;
use App\Domain\Import\Services\ImportAuthorization;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Throwable;

/**
 * Memproses batch impor di antrean (PRD 10.1) atas nama user pengunggah, dalam konteks perusahaannya.
 * Hasil (sukses, gagal, error per baris, file error) dicatat di batch; kegagalan tak terduga → status `failed`.
 */
class ProcessImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public readonly int $companyId,
        public readonly int $batchId,
    ) {}

    public function handle(CurrentCompany $currentCompany, ImportRunner $runner, ErrorFileExporter $errorFile): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $currentCompany->run($company, function () use ($runner, $errorFile): void {
            $batch = ImportBatch::query()->find($this->batchId);

            if ($batch === null || $batch->status !== ImportStatus::Queued) {
                return;
            }

            $batch->update(['status' => ImportStatus::Processing]);
            $previous = Auth::user();

            try {
                $actor = $batch->creator ?? throw new RuntimeException(__('import.errors.actor_missing'));
                Auth::setUser($actor);
                ImportAuthorization::ensure($actor, $batch->type);

                $result = $runner->run($batch, $actor, commit: true);

                $batch->update([
                    'status' => $result->committed ? ImportStatus::Completed : ImportStatus::Failed,
                    'failure' => $result->committed ? null : __('import.errors.atomic_rolled_back'),
                    'success_rows' => $result->successRows,
                    'failed_rows' => $result->committed ? count($result->failedRows()) : $result->totalRows,
                    'errors' => $result->errorsArray(),
                    'error_file_path' => $errorFile->export($batch, $result->rows, $result->errors),
                    'processed_at' => now(),
                ]);
            } catch (Throwable $exception) {
                if (! $exception instanceof DomainException) {
                    report($exception);
                }

                $batch->update([
                    'status' => ImportStatus::Failed,
                    'failure' => $exception->getMessage(),
                    'processed_at' => now(),
                ]);
            } finally {
                if ($previous !== null) {
                    Auth::setUser($previous);
                }
            }
        });
    }
}
