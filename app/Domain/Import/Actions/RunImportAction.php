<?php

declare(strict_types=1);

namespace App\Domain\Import\Actions;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Jobs\ProcessImportJob;
use App\Domain\Import\Models\ImportBatch;
use App\Domain\Import\Services\ImportAuthorization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 4 impor (PRD 10.1): batch hasil pratinjau dikonfirmasi dan diproses di antrean.
 * Jenis atomik hanya bisa diproses bila pratinjau tanpa error.
 */
final class RunImportAction
{
    public function execute(User $actor, ImportBatch $batch): ImportBatch
    {
        ImportAuthorization::ensure($actor, $batch->type);

        return DB::transaction(function () use ($batch): ImportBatch {
            $batch = ImportBatch::query()->lockForUpdate()->findOrFail($batch->getKey());

            if ($batch->status !== ImportStatus::Validated) {
                throw ImportException::make('already_processed');
            }

            if (! $batch->isRunnable()) {
                throw ImportException::make($batch->type->isAtomic() ? 'atomic_has_errors' : 'no_valid_rows');
            }

            $batch->update(['status' => ImportStatus::Queued]);

            ProcessImportJob::dispatch($batch->company_id, $batch->id)->afterCommit();

            return $batch;
        });
    }
}
