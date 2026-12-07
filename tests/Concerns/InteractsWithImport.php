<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Import\Actions\RunImportAction;
use App\Domain\Import\Actions\UploadImportAction;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportBatch;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bantuan test impor: menulis file CSV ke disk impor lalu menjalankan pratinjau/proses lewat action resmi.
 */
trait InteractsWithImport
{
    /**
     * @param  list<array<string, string>>  $rows  baris data dengan kunci = header
     */
    protected function importFile(array $rows, ?array $headers = null, string $extension = 'csv'): string
    {
        $headers ??= array_values(array_unique(array_merge(...array_map('array_keys', $rows ?: [[]]))));
        $path = 'imports/test/'.Str::uuid().'.'.$extension;
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers, escape: '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $header): string => $row[$header] ?? '', $headers), escape: '');
        }

        rewind($handle);
        Storage::disk(config('import.disk'))->put($path, (string) stream_get_contents($handle));

        return $path;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  array<string, mixed>  $options
     */
    protected function previewImport(ImportType $type, array $rows, array $options = [], ?User $user = null): ImportBatch
    {
        return app(UploadImportAction::class)->execute($user ?? $this->owner, $type, $this->importFile($rows), 'data.csv', $options);
    }

    /**
     * Pratinjau + proses (antrean sync di test).
     *
     * @param  list<array<string, string>>  $rows
     * @param  array<string, mixed>  $options
     */
    protected function runImport(ImportType $type, array $rows, array $options = [], ?User $user = null): ImportBatch
    {
        $batch = $this->previewImport($type, $rows, $options, $user);
        app(RunImportAction::class)->execute($user ?? $this->owner, $batch);

        return $batch->fresh();
    }
}
