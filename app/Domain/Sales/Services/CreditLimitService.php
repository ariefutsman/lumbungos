<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\SalesInvoice;
use App\Support\Formatting\Rupiah;

/**
 * Batas kredit pelanggan (PRD 7.2, D-063): sisa piutang + faktur kredit baru dibandingkan batas kredit.
 * Bawaan hanya peringatan; bila pengaturan blokir aktif, posting ditolak.
 */
final class CreditLimitService
{
    public function __construct(
        private readonly ReceivableService $receivables,
        private readonly SalesSettingsService $settings,
    ) {}

    /**
     * Pesan peringatan bila faktur kredit ini membuat piutang melewati batas kredit; null bila aman.
     */
    public function warning(SalesInvoice $invoice): ?string
    {
        $customer = $invoice->customer;

        if ($invoice->kind !== SalesInvoiceKind::Credit || $customer?->credit_limit === null) {
            return null;
        }

        $outstanding = $this->receivables->outstanding($customer);
        $after = $outstanding->plus($invoice->total);

        if (! $after->isGreaterThan($customer->credit_limit)) {
            return null;
        }

        return __('sales.errors.credit_limit_exceeded', [
            'customer' => $customer->name,
            'limit' => Rupiah::display($customer->credit_limit),
            'outstanding' => Rupiah::display($outstanding),
            'after' => Rupiah::display($after),
        ]);
    }

    public function enforce(SalesInvoice $invoice): void
    {
        $warning = $this->warning($invoice);

        if ($warning !== null && $this->settings->blocksOverCreditLimit()) {
            throw new SalesException($warning);
        }
    }
}
