<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Domain\Reporting\Enums\ColumnFormat;

final readonly class ReportColumn
{
    public function __construct(
        public string $label,
        public ColumnFormat $format = ColumnFormat::Text,
    ) {}

    public static function text(string $label): self
    {
        return new self($label);
    }

    public static function money(string $label): self
    {
        return new self($label, ColumnFormat::Money);
    }

    public static function quantity(string $label): self
    {
        return new self($label, ColumnFormat::Quantity);
    }

    public static function integer(string $label): self
    {
        return new self($label, ColumnFormat::Integer);
    }

    public static function percent(string $label): self
    {
        return new self($label, ColumnFormat::Percent);
    }

    public static function date(string $label): self
    {
        return new self($label, ColumnFormat::Date);
    }
}
