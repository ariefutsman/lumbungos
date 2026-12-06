<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Tenancy\Models\Company;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * PDF faktur penjualan (PRD 7.2): logo perusahaan (atau logo mono LumbungOS), nama, alamat, NPWP.
 * Gambar disematkan sebagai data URI agar dompdf tidak mengambil berkas dari jaringan.
 */
final class SalesInvoicePdf
{
    public function render(SalesInvoice $invoice): string
    {
        $invoice->loadMissing(['lines.product', 'lines.unit', 'customer', 'branch', 'vatRate', 'withholdingRate', 'cashBankAccount.account']);
        /** @var Company $company */
        $company = Company::query()->findOrFail($invoice->company_id);

        return Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $invoice,
            'company' => $company,
            'logo' => $this->logo($company),
        ])->setPaper('a4')->output();
    }

    public function filename(SalesInvoice $invoice): string
    {
        return Str::slug((string) ($invoice->number ?? 'draft-'.$invoice->id)).'.pdf';
    }

    private function logo(Company $company): string
    {
        $path = filled($company->logo_path) && Storage::disk('public')->exists((string) $company->logo_path)
            ? Storage::disk('public')->path((string) $company->logo_path)
            : public_path('images/brand/logo-mark-mono.svg');

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
