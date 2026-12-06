<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pembayaran ke supplier (PAY, PRD 7.3): baris `payments` dengan `type = pay`.
 * Kelas terpisah agar kebijakan akses mengikuti hak akses pembelian (D-078).
 */
class SupplierPayment extends Payment
{
    protected $table = 'payments';

    protected static function booted(): void
    {
        static::addGlobalScope('supplier_payment', fn (Builder $query) => $query->where($query->qualifyColumn('type'), PaymentType::Pay->value));
        static::creating(fn (SupplierPayment $payment) => $payment->type = PaymentType::Pay);
    }

    public function getForeignKey(): string
    {
        return 'payment_id';
    }
}
