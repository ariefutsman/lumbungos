<?php

declare(strict_types=1);

namespace App\Domain\Import\DTOs;

/**
 * Hasil satu kali pemeriksaan/proses impor.
 */
final readonly class ImportResult
{
    /**
     * @param  list<ImportError>  $errors
     * @param  list<ImportRow>  $rows
     * @param  list<string>  $headers  header asli file (untuk file error)
     */
    public function __construct(
        public int $totalRows,
        public int $successRows,
        public array $errors,
        public array $rows = [],
        public array $headers = [],
        public bool $committed = false,
    ) {}

    /**
     * @return list<int>
     */
    public function failedRows(): array
    {
        return array_values(array_unique(array_map(fn (ImportError $error): int => $error->row, $this->errors)));
    }

    /**
     * @return list<array{row: int, column: string|null, message: string}>
     */
    public function errorsArray(): array
    {
        return array_map(fn (ImportError $error): array => $error->toArray(), $this->errors);
    }
}
