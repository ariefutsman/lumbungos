<?php

declare(strict_types=1);

namespace App\Domain\Sales\Enums;

/**
 * Alokasi dari penerimaan pembayaran langsung, atau dari uang muka yang dialokasikan kemudian (D-059).
 */
enum AllocationKind: string
{
    case Payment = 'payment';
    case Deposit = 'deposit';
}
