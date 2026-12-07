<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportResult;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Models\ImportBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Menjalankan importer atas file sebuah batch (D-092).
 *
 * - Pratinjau (`commit = false`): semua baris diproses lewat action domain yang sama, lalu transaksi selalu dibatalkan.
 * - Proses (`commit = true`): jenis atomik dibatalkan seluruhnya bila ada satu error; master data menyimpan baris valid.
 * - Masalah tingkat file (tidak terbaca, kolom wajib hilang, kosong, terlalu banyak baris) dilempar sebagai ImportException.
 */
final class ImportRunner
{
    public function __construct(private readonly SpreadsheetReader $reader) {}

    public function run(ImportBatch $batch, User $actor, bool $commit): ImportResult
    {
        $importer = $batch->type->importer();
        [$headers, $rows] = $this->rows($batch, $importer->columns());
        $context = new ImportContext;

        DB::beginTransaction();

        try {
            $importer->process($actor, $rows, $batch->options ?? [], $context);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $keep = $commit && ! ($batch->type->isAtomic() && $context->hasErrors());

        $keep ? DB::commit() : DB::rollBack();

        return new ImportResult(
            totalRows: count($rows),
            successRows: $keep || ! $commit ? $context->successCount() : 0,
            errors: $context->errors(),
            rows: $rows,
            headers: $headers,
            committed: $keep,
        );
    }

    /**
     * @param  list<ImportColumn>  $columns
     * @return array{0: list<string>, 1: list<ImportRow>}
     */
    public function rows(ImportBatch $batch, array $columns): array
    {
        $disk = Storage::disk(config('import.disk'));

        if (! $disk->exists($batch->file_path)) {
            throw ImportException::make('file_missing');
        }

        $lines = $this->reader->read($disk->path($batch->file_path), pathinfo($batch->file_name, PATHINFO_EXTENSION));

        if ($lines === []) {
            throw ImportException::make('file_empty');
        }

        $header = array_shift($lines);
        $map = $this->mapHeaders($header['cells'], $columns);

        if ($lines === []) {
            throw ImportException::make('file_empty');
        }

        $max = (int) config('import.max_rows');

        if (count($lines) > $max) {
            throw ImportException::make('too_many_rows', ['max' => number_format($max, 0, ',', '.'), 'count' => number_format(count($lines), 0, ',', '.')]);
        }

        $rows = array_map(function (array $line) use ($map): ImportRow {
            $values = [];

            foreach ($map as $index => $key) {
                $values[$key] = trim($line['cells'][$index] ?? '');
            }

            return new ImportRow($line['number'], $values);
        }, $lines);

        return [$header['cells'], $rows];
    }

    /**
     * Header file → kunci kolom. Tanda `*`, teks dalam kurung, huruf besar, dan spasi diabaikan.
     *
     * @param  list<string>  $cells
     * @param  list<ImportColumn>  $columns
     * @return array<int, string> indeks sel → kunci kolom
     */
    private function mapHeaders(array $cells, array $columns): array
    {
        $known = array_map(fn (ImportColumn $column): string => $column->key, $columns);
        $map = [];

        foreach ($cells as $index => $cell) {
            $key = self::normalize($cell);

            if (in_array($key, $known, true) && ! in_array($key, $map, true)) {
                $map[$index] = $key;
            }
        }

        $missing = array_values(array_filter(
            $columns,
            fn (ImportColumn $column): bool => $column->required && ! in_array($column->key, $map, true),
        ));

        if ($missing !== []) {
            throw ImportException::make('headers_missing', ['columns' => implode(', ', array_map(fn (ImportColumn $column): string => $column->key, $missing))]);
        }

        return $map;
    }

    public static function normalize(string $header): string
    {
        $header = mb_strtolower(trim((string) preg_replace('/\(.*?\)/', '', $header)));
        $header = str_replace('*', '', $header);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $header), '_');
    }
}
