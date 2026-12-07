<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

/**
 * Format sel laporan untuk tampilan, PDF, dan Excel.
 */
enum ColumnFormat: string
{
    case Text = 'text';
    case Money = 'money';
    case Quantity = 'quantity';
    case Integer = 'integer';
    case Percent = 'percent';
    case Date = 'date';

    public function isNumeric(): bool
    {
        return in_array($this, [self::Money, self::Quantity, self::Integer, self::Percent], true);
    }
}
