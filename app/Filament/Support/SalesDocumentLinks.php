<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\OpeningPayables\OpeningPayableResource;
use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use Illuminate\Database\Eloquent\Model;

/**
 * URL halaman dokumen penjualan & pembelian (untuk kartu stok, kartu piutang, dan kartu utang);
 * null bila bukan dokumen penjualan/pembelian atau tidak boleh dilihat.
 */
final class SalesDocumentLinks
{
    public static function url(?Model $source): ?string
    {
        if ($source === null || ! (auth()->user()?->can('view', $source) ?? false)) {
            return null;
        }

        return match (true) {
            $source instanceof SalesInvoice => ($source->kind === SalesInvoiceKind::Opening ? OpeningReceivableResource::class : SalesInvoiceResource::class)::getUrl('view', ['record' => $source]),
            $source instanceof SalesReturn => SalesReturnResource::getUrl('view', ['record' => $source]),
            $source instanceof PurchaseInvoice => ($source->kind === PurchaseInvoiceKind::Opening ? OpeningPayableResource::class : PurchaseInvoiceResource::class)::getUrl('view', ['record' => $source]),
            $source instanceof PurchaseReturn => PurchaseReturnResource::getUrl('view', ['record' => $source]),
            // SupplierPayment turunan Payment, jadi diperiksa lebih dulu.
            $source instanceof SupplierPayment => SupplierPaymentResource::getUrl('view', ['record' => $source]),
            $source instanceof Payment => ReceiptResource::getUrl('view', ['record' => $source]),
            $source instanceof CashIn => CashInResource::getUrl('view', ['record' => $source]),
            $source instanceof CashOut => CashOutResource::getUrl('view', ['record' => $source]),
            $source instanceof CashTransfer => CashTransferResource::getUrl('view', ['record' => $source]),
            default => null,
        };
    }
}
