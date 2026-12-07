<?php

declare(strict_types=1);

namespace App\Domain\Import\DTOs;

/**
 * Error impor per baris (dan kolom bila diketahui).
 */
final readonly class ImportError
{
    public function __construct(
        public int $row,
        public ?string $column,
        public string $message,
    ) {}

    /**
     * @return array{row: int, column: string|null, message: string}
     */
    public function toArray(): array
    {
        return ['row' => $this->row, 'column' => $this->column, 'message' => $this->message];
    }
}
