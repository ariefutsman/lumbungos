<?php

declare(strict_types=1);

namespace App\Domain\Import\DTOs;

/**
 * Satu baris data dari file impor. `number` = nomor baris di spreadsheet (header = baris 1).
 *
 * @property-read array<string, string> $values nilai per kunci kolom (string, sudah di-trim; kosong = '')
 */
final readonly class ImportRow
{
    /**
     * @param  array<string, string>  $values
     */
    public function __construct(
        public int $number,
        public array $values,
    ) {}

    public function get(string $key): string
    {
        return $this->values[$key] ?? '';
    }

    public function filled(string $key): bool
    {
        return $this->get($key) !== '';
    }
}
