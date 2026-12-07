<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan untuk membuat, memposting, dan membalik jurnal (PRD 2.3–2.6, 6.1, 8).
 *
 * - Draft boleh belum seimbang; posting mewajibkan jurnal seimbang, akun detail aktif, dan periode terbuka.
 * - Jurnal posted tidak bisa diubah/dihapus; koreksi lewat `reverse()` yang membuat jurnal pembalik (D-027).
 * - Semua operasi di dalam `DB::transaction()` dengan baris jurnal dikunci `lockForUpdate()`.
 */
final class JournalService
{
    public function __construct(
        private readonly JournalValidator $validator,
        private readonly PeriodService $periods,
        private readonly DocumentNumberService $numbers,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function createDraft(JournalEntry $entry): Journal
    {
        $this->ensureWritable();
        $this->validator->validateBranch($entry->branchId, $entry->origin);
        $this->validator->validateLines($entry->lines, $entry->origin, forPosting: false);
        $this->ensureDescription($entry->description);

        return DB::transaction(function () use ($entry): Journal {
            $journal = new Journal([
                'branch_id' => $entry->branchId,
                'date' => $entry->date,
                'description' => trim($entry->description),
                'reference' => filled($entry->reference) ? trim((string) $entry->reference) : null,
                'origin' => $entry->origin,
            ]);

            if ($entry->source !== null) {
                $journal->source()->associate($entry->source);
            }

            $journal->reversed_journal_id = $entry->reversedJournalId;
            $journal->total_amount = $entry->totalDebit();
            $journal->save();

            $this->writeLines($journal, $entry->lines);

            return $journal;
        });
    }

    /**
     * Mengganti isi jurnal draft (tanggal, cabang, keterangan, baris).
     */
    public function updateDraft(Journal $journal, JournalEntry $entry): Journal
    {
        $this->ensureWritable();
        $this->validator->validateBranch($entry->branchId, $journal->origin);
        $this->validator->validateLines($entry->lines, $journal->origin, forPosting: false);
        $this->ensureDescription($entry->description);

        return DB::transaction(function () use ($journal, $entry): Journal {
            $locked = $this->lock($journal);

            if (! $locked->isDraft()) {
                throw AccountingException::make('not_draft', ['number' => $locked->number]);
            }

            $locked->fill([
                'branch_id' => $entry->branchId,
                'date' => $entry->date,
                'description' => trim($entry->description),
                'reference' => filled($entry->reference) ? trim((string) $entry->reference) : null,
            ]);
            $locked->total_amount = $entry->totalDebit();
            $locked->save();

            $locked->lines()->delete();
            $this->writeLines($locked, $entry->lines);

            return $locked->refresh();
        });
    }

    public function deleteDraft(Journal $journal): void
    {
        $this->ensureWritable();

        DB::transaction(function () use ($journal): void {
            $locked = $this->lock($journal);

            if (! $locked->isDraft()) {
                throw AccountingException::make('not_draft', ['number' => $locked->number]);
            }

            $locked->delete();
        });
    }

    /**
     * Draft → posted: validasi lengkap, periode terbuka, nomor JV dari DocumentNumberService.
     */
    public function post(Journal $journal, ?User $actor = null): Journal
    {
        return $this->postInto($journal, $actor, null);
    }

    /**
     * Jurnal penutup tahunan (PRD 11.3): dibuat & diposting ke periode terakhir tahun buku walaupun periode itu
     * sudah ditutup. Hanya dipanggil oleh proses tutup tahun yang sudah memegang kunci tahun buku.
     */
    public function recordClosing(JournalEntry $entry, Period $period, ?User $actor = null): Journal
    {
        if ($entry->origin !== JournalOrigin::Closing) {
            throw AccountingException::make('closing_origin_required');
        }

        return DB::transaction(fn (): Journal => $this->postInto($this->createDraft($entry), $actor, $period));
    }

    /**
     * @param  Period|null  $closedPeriod  periode tujuan jurnal penutup; null = periode harus terbuka
     */
    private function postInto(Journal $journal, ?User $actor, ?Period $closedPeriod): Journal
    {
        $this->ensureWritable();

        return DB::transaction(function () use ($journal, $actor, $closedPeriod): Journal {
            $locked = $this->lock($journal);

            if (! $locked->isDraft()) {
                throw AccountingException::make('not_draft', ['number' => $locked->number]);
            }

            $this->ensureDescription($locked->description);

            $lines = $locked->lines()->get()
                ->map(fn (JournalLine $line): JournalLineData => new JournalLineData($line->account_id, $line->debit, $line->credit, $line->memo, branchId: $line->branch_id))
                ->values()
                ->all();

            $branch = $this->validator->validateBranch($locked->branch_id, $locked->origin);
            $this->validator->validateLines($lines, $locked->origin, forPosting: true);
            $period = $closedPeriod === null ? $this->periods->openPeriodFor($locked->date) : $this->closingPeriod($locked, $closedPeriod);

            $locked->forceFill([
                'status' => JournalStatus::Posted,
                'number' => $this->numbers->next(DocumentType::Journal, $branch, $locked->date),
                'period_id' => $period->getKey(),
                'posted_at' => now(),
                'posted_by' => $actor?->getKey() ?? auth()->id(),
                'total_amount' => Money::sum(array_map(fn (JournalLineData $line): Money => $line->debit, $lines)),
            ])->save();

            return $locked;
        });
    }

    /**
     * Membuat draft lalu langsung memposting (untuk saldo awal, pembalik, dan dokumen sumber).
     */
    public function record(JournalEntry $entry, ?User $actor = null): Journal
    {
        return DB::transaction(fn (): Journal => $this->post($this->createDraft($entry), $actor));
    }

    /**
     * Void jurnal posted: membuat jurnal pembalik bertanggal sama, lalu jurnal asli berstatus void (PRD 8, D-027).
     * Ditolak bila periode jurnal asli sudah ditutup.
     */
    public function reverse(Journal $journal, string $reason, ?User $actor = null): Journal
    {
        $this->ensureWritable();
        $reason = trim($reason);

        if ($reason === '') {
            throw AccountingException::make('void_reason_required');
        }

        return DB::transaction(function () use ($journal, $reason, $actor): Journal {
            $original = $this->lock($journal);

            if ($original->isDraft()) {
                throw AccountingException::make('void_draft');
            }

            if ($original->isVoid()) {
                throw AccountingException::make('already_void', ['number' => $original->number]);
            }

            if ($original->origin === JournalOrigin::Reversal) {
                throw AccountingException::make('void_reversal');
            }

            $this->periods->openPeriodFor($original->date);

            $lines = $original->lines()->get()
                ->map(fn (JournalLine $line): JournalLineData => (new JournalLineData($line->account_id, $line->debit, $line->credit, $line->memo, branchId: $line->branch_id))->swapped())
                ->values()
                ->all();

            $reversal = $this->record(new JournalEntry(
                date: $original->date,
                branchId: $original->branch_id,
                description: __('accounting.journal.reversal_description', ['number' => $original->number, 'reason' => $reason]),
                origin: JournalOrigin::Reversal,
                lines: $lines,
                reference: $original->number,
                reversedJournalId: $original->getKey(),
            ), $actor);

            $original->forceFill([
                'status' => JournalStatus::Void,
                'voided_at' => now(),
                'voided_by' => $actor?->getKey() ?? auth()->id(),
                'void_reason' => $reason,
            ])->save();

            return $reversal;
        });
    }

    private function closingPeriod(Journal $journal, Period $period): Period
    {
        if ($journal->origin !== JournalOrigin::Closing
            || $journal->date->toDateString() !== $period->ends_on->toDateString()) {
            throw AccountingException::make('closing_origin_required');
        }

        return $period;
    }

    private function lock(Journal $journal): Journal
    {
        /** @var Journal */
        return Journal::query()->lockForUpdate()->findOrFail($journal->getKey());
    }

    /**
     * @param  list<JournalLineData>  $lines
     */
    private function writeLines(Journal $journal, array $lines): void
    {
        foreach (array_values($lines) as $index => $line) {
            $model = new JournalLine([
                'journal_id' => $journal->getKey(),
                'account_id' => $line->accountId,
                'branch_id' => $line->branchId ?? $journal->branch_id,
                'date' => $journal->date,
                'line_no' => $index + 1,
                'debit' => $line->debit,
                'credit' => $line->credit,
                'memo' => $line->memo,
            ]);

            if ($line->partner !== null) {
                $model->partner()->associate($line->partner);
            }

            $model->save();
        }
    }

    private function ensureDescription(string $description): void
    {
        if (trim($description) === '') {
            throw AccountingException::make('description_required');
        }
    }

    private function ensureWritable(): void
    {
        if ($this->currentCompany->isReadOnly()) {
            throw AccountingException::make('read_only');
        }
    }
}
