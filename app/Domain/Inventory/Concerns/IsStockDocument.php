<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Concerns;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Shared\Concerns\Voidable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Header dokumen persediaan: nomor (saat posting), tanggal, cabang & gudang, status, jurnal.
 *
 * @mixin Model
 */
trait IsStockDocument
{
    use Voidable;

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === StockDocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === StockDocumentStatus::Posted;
    }

    public function displayNumber(): string
    {
        return $this->number ?? __('inventory.draft_number', ['id' => $this->id]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function stockDocumentCasts(): array
    {
        return [
            'date' => 'immutable_date',
            'status' => StockDocumentStatus::class,
            'posted_at' => 'datetime',
        ];
    }
}
