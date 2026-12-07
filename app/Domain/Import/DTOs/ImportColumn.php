<?php

declare(strict_types=1);

namespace App\Domain\Import\DTOs;

/**
 * Satu kolom template impor: kunci (header), wajib/tidak, contoh nilai, dan petunjuk.
 */
final readonly class ImportColumn
{
    public function __construct(
        public string $key,
        public bool $required,
        public string $example,
        public string $hint,
    ) {}

    public static function required(string $key, string $example, string $hint): self
    {
        return new self($key, true, $example, $hint);
    }

    public static function optional(string $key, string $example, string $hint): self
    {
        return new self($key, false, $example, $hint);
    }
}
