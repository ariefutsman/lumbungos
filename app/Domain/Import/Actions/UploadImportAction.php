<?php

declare(strict_types=1);

namespace App\Domain\Import\Actions;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Models\ImportBatch;
use App\Domain\Import\Services\ErrorFileExporter;
use App\Domain\Import\Services\ImportAuthorization;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Import\Services\ImportValue;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Langkah 2-3 impor (PRD 10.1): file yang sudah diunggah ke disk privat diperiksa (pratinjau, tanpa menyimpan data)
 * lalu dicatat sebagai batch berstatus `validated` beserta error per baris & kolom dan file error.
 * Masalah tingkat file (format, kolom wajib, jumlah baris) menggagalkan unggahan dan filenya dihapus.
 */
final class UploadImportAction
{
    public function __construct(
        private readonly ImportRunner $runner,
        private readonly ErrorFileExporter $errorFile,
    ) {}

    /**
     * @param  string  $path  path relatif file di disk impor
     * @param  array<string, mixed>  $options  `date` (saldo awal akun & stok awal), `post` (jurnal umum)
     */
    public function execute(User $actor, ImportType $type, string $path, string $fileName, array $options = []): ImportBatch
    {
        $disk = Storage::disk(config('import.disk'));

        try {
            ImportAuthorization::ensure($actor, $type);
            $this->ensureFile($path, $fileName);

            $batch = new ImportBatch([
                'type' => $type,
                'status' => ImportStatus::Validated,
                'file_name' => $fileName,
                'file_path' => $path,
                'options' => $this->options($type, $options),
                'created_by' => $actor->id,
            ]);

            $result = $this->runner->run($batch, $actor, commit: false);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $batch->fill([
            'total_rows' => $result->totalRows,
            'valid_rows' => $result->totalRows - count($result->failedRows()),
            'errors' => $result->errorsArray(),
        ])->save();

        $batch->update(['error_file_path' => $this->errorFile->export($batch, $result->rows, $result->errors)]);

        return $batch;
    }

    private function ensureFile(string $path, string $fileName): void
    {
        $disk = Storage::disk(config('import.disk'));

        if (! in_array(mb_strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) {
            throw ImportException::make('file_type');
        }

        if (! $disk->exists($path)) {
            throw ImportException::make('file_missing');
        }

        if ($disk->size($path) > (int) config('import.max_file_kb') * 1024) {
            throw ImportException::make('file_too_large', ['max' => (int) (config('import.max_file_kb') / 1024)]);
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function options(ImportType $type, array $options): array
    {
        return match ($type) {
            ImportType::OpeningBalances, ImportType::OpeningStock => [
                'date' => ImportValue::date((string) ($options['date'] ?? ''), 'date')?->toDateString(),
            ],
            ImportType::Journals => ['post' => (bool) ($options['post'] ?? false)],
            default => [],
        };
    }
}
