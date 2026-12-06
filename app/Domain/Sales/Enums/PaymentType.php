<?php

declare(strict_types=1);

namespace App\Domain\Sales\Enums;

/**
 * Jenis pembayaran: diterima dari pelanggan (Fase 5) atau dibayar ke supplier (Fase 6).
 */
enum PaymentType: string
{
    case Receive = 'receive';
    case Pay = 'pay';
}
