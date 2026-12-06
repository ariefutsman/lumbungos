<?php

declare(strict_types=1);

namespace App\Domain\Shared\Services;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Langkah bersama void dokumen (PRD 8, D-087, D-090). Dipanggil oleh action void per modul di dalam DB::transaction().
 *
 * 1. Alasan wajib; hanya peran dengan `journal.void` (Owner & Akuntan) yang mengakses semua cabang dokumen.
 * 2. Hanya dokumen posted; periode tanggal dokumen harus terbuka (void di periode tertutup ditolak).
 * 3. Mutasi stok dokumen dibalik (mutasi `void`), lalu semua jurnal posted milik dokumen dibalik bertanggal sama.
 * 4. Dokumen berstatus `void` dengan alasan, waktu, dan user.
 */
final class DocumentVoider
{
    public const REASON_MAX = 255;

    public function __construct(
        private readonly JournalService $journals,
        private readonly PeriodService $periods,
        private readonly InventoryService $inventory,
        private readonly BranchAccess $access,
    ) {}

    public function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw VoidException::make('reason_required');
        }

        if (mb_strlen($reason) > self::REASON_MAX) {
            throw VoidException::make('reason_too_long', ['max' => self::REASON_MAX]);
        }

        return $reason;
    }

    /**
     * @param  list<int|null>  $branchIds
     */
    public function authorize(User $actor, array $branchIds): void
    {
        if (! $actor->can(Permission::JournalVoid->value)) {
            throw VoidException::make('forbidden');
        }

        foreach (array_filter($branchIds) as $branchId) {
            if (! $this->access->canAccessBranch($actor, (int) $branchId)) {
                throw VoidException::make('forbidden');
            }
        }
    }

    /**
     * Kunci dokumen dan pastikan statusnya posted.
     *
     * @template T of Model
     *
     * @param  T  $document
     * @return T
     */
    public function lockPosted(Model $document): Model
    {
        /** @var T $locked */
        $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());

        if ($locked->getAttribute('status')?->value === 'void') {
            throw VoidException::make('already_void', ['number' => $locked->getAttribute('number')]);
        }

        if ($locked->getAttribute('status')?->value !== 'posted') {
            throw VoidException::make('not_posted');
        }

        return $locked;
    }

    public function ensureOpenPeriod(DateTimeInterface $date): void
    {
        $this->periods->openPeriodFor($date);
    }

    /**
     * Balik semua mutasi stok dokumen (urut id terbalik: transfer masuk dibalik sebelum transfer keluarnya).
     */
    public function reverseStock(Model $document): int
    {
        $movements = StockMovement::query()
            ->whereIn('source_type', self::morphTypes($document))
            ->where('source_id', $document->getKey())
            ->where('type', '!=', StockMovementType::Void->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('stock_movements AS reversal')
                ->whereColumn('reversal.reversed_movement_id', 'stock_movements.id'))
            ->orderByDesc('id')
            ->get();

        if ($movements->isEmpty()) {
            return 0;
        }

        $this->inventory->lockBalances($movements->map(fn (StockMovement $movement): array => [$movement->product_id, $movement->warehouse_id])->all());

        foreach ($movements as $movement) {
            $this->inventory->reverse($movement);
        }

        return $movements->count();
    }

    /**
     * Balik semua jurnal posted milik dokumen (jurnal asli & koreksi HPP), bertanggal sama dengan jurnalnya.
     */
    public function reverseJournals(Model $document, string $reason, User $actor): int
    {
        $journals = Journal::query()
            ->whereIn('source_type', self::morphTypes($document))
            ->where('source_id', $document->getKey())
            ->where('status', JournalStatus::Posted->value)
            ->where('origin', '!=', JournalOrigin::Reversal->value)
            ->orderBy('id')
            ->get();

        foreach ($journals as $journal) {
            $this->journals->reverse($journal, $reason, $actor);
        }

        return $journals->count();
    }

    public function reverseJournal(?int $journalId, string $reason, User $actor): void
    {
        $journal = $journalId === null ? null : Journal::query()->find($journalId);

        if ($journal !== null && $journal->isPosted()) {
            $this->journals->reverse($journal, $reason, $actor);
        }
    }

    /**
     * Void faktur ditolak bila masih ada pelunasan/alokasi uang muka atau retur posted (PRD 8, D-088).
     *
     * @param  iterable<Model>  $postedReturns
     */
    public function ensureInvoiceFree(Model $invoice, iterable $postedReturns): void
    {
        $sources = PaymentAllocation::query()
            ->where('invoice_type', $invoice->getMorphClass())
            ->where('invoice_id', $invoice->getKey())
            ->where('is_posted', true)
            ->with(['payment', 'salesReturn', 'purchaseReturn'])
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentAllocation $allocation): ?string => ($allocation->payment ?? $allocation->salesReturn ?? $allocation->purchaseReturn)?->getAttribute('number'))
            ->filter()
            ->unique()
            ->values();

        if ($sources->isNotEmpty()) {
            throw VoidException::make('invoice_has_payments', ['documents' => $sources->implode(', ')]);
        }

        $returns = collect($postedReturns)->map(fn (Model $return): string => (string) $return->getAttribute('number'));

        if ($returns->isNotEmpty()) {
            throw VoidException::make('invoice_has_returns', ['documents' => $returns->implode(', ')]);
        }
    }

    /**
     * Uang muka hasil dokumen harus utuh: belum dialokasikan ke faktur dan belum dikembalikan tunai (D-088).
     */
    public function ensureDepositUnused(Model $document, Money $depositTotal): void
    {
        /** @var Money $remaining */
        $remaining = $document->getAttribute('deposit_remaining');

        if (! $remaining->isEqualTo($depositTotal)) {
            throw VoidException::make('deposit_used', ['number' => $document->getAttribute('number')]);
        }
    }

    /**
     * Tipe morph yang mungkin tersimpan untuk dokumen: subkelas (CashIn/CashOut, SupplierPayment) berbagi tabel induknya.
     *
     * @return list<string>
     */
    public static function morphTypes(Model $document): array
    {
        $family = match (true) {
            $document instanceof CashTransaction => [CashTransaction::class, CashIn::class, CashOut::class, CashTransfer::class],
            $document instanceof Payment => [Payment::class, SupplierPayment::class],
            default => [],
        };

        return array_values(array_unique([$document->getMorphClass(), ...array_map(fn (string $class): string => (new $class)->getMorphClass(), $family)]));
    }

    public function markVoid(Model $document, string $reason, User $actor): void
    {
        $status = $document->getAttribute('status');

        $document->forceFill([
            'status' => constant($status::class.'::Void'),
            'void_reason' => $reason,
            'voided_at' => now(),
            'voided_by' => $actor->getKey(),
        ])->save();
    }
}
