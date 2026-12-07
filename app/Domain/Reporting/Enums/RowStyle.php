<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

/**
 * Gaya baris laporan: data biasa, judul kelompok, subtotal, atau total akhir.
 */
enum RowStyle: string
{
    case Normal = 'normal';
    case Heading = 'heading';
    case Subtotal = 'subtotal';
    case Total = 'total';
}
