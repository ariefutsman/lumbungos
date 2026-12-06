<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use Illuminate\Database\Eloquent\Model;

/**
 * URL halaman dokumen penjualan (untuk kartu stok & kartu piutang); null bila bukan dokumen penjualan atau tidak boleh dilihat.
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
            $source instanceof Payment => ReceiptResource::getUrl('view', ['record' => $source]),
            default => null,
        };
    }
}
