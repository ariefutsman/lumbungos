<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

enum ExportFormat: string
{
    case Pdf = 'pdf';
    case Excel = 'xlsx';

    public function extension(): string
    {
        return $this->value;
    }

    public function mime(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }

    public function label(): string
    {
        return __('reports.formats.'.$this->value);
    }
}
