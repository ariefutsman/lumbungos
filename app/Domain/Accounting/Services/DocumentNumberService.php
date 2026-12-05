<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Models\DocumentSequence;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\CurrentCompany;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Mengambil nomor dokumen berikutnya (PRD 6.4). Urutan dikunci dengan `lockForUpdate()` (PRD 2.5), sehingga
 * dua posting bersamaan tidak mendapat nomor yang sama. Harus dipanggil di dalam transaksi posting.
 */
final class DocumentNumberService
{
    public function __construct(
        private readonly DocumentNumberFormatter $formatter,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function format(DocumentType $type): string
    {
        $format = DocumentNumberFormat::query()->where('doc_type', $type->value)->value('format');

        if (! is_string($format) || $format === '') {
            throw AccountingException::make('number_format_missing', ['type' => $type->label()]);
        }

        return $format;
    }

    public function next(DocumentType $type, Branch $branch, DateTimeInterface $date): string
    {
        return DB::transaction(function () use ($type, $branch, $date): string {
            $format = $this->format($type);
            $scope = [
                'company_id' => $this->currentCompany->getOrFail()->getKey(),
                'branch_id' => $this->formatter->usesBranch($format) ? $branch->getKey() : null,
                'doc_type' => $type->value,
                'year' => $this->formatter->resetsYearly($format) || $this->formatter->resetsMonthly($format) ? (int) $date->format('Y') : 0,
                'month' => $this->formatter->resetsMonthly($format) ? (int) $date->format('n') : 0,
            ];

            // Baris urutan dibuat bila belum ada (ON CONFLICT DO NOTHING), lalu dikunci.
            DB::table('document_sequences')->insertOrIgnore($scope + [
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var DocumentSequence $sequence */
            $sequence = DocumentSequence::query()
                ->where('doc_type', $scope['doc_type'])
                ->where('year', $scope['year'])
                ->where('month', $scope['month'])
                ->when(
                    $scope['branch_id'] === null,
                    fn ($query) => $query->whereNull('branch_id'),
                    fn ($query) => $query->where('branch_id', $scope['branch_id']),
                )
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_number++;
            $sequence->save();

            return $this->formatter->render($format, $branch->code, $date, $sequence->last_number);
        });
    }

    /**
     * Contoh nomor untuk tampilan pengaturan (nomor urut 1).
     */
    public function preview(string $format, string $branchCode, DateTimeInterface $date): string
    {
        return $this->formatter->render($format, $branchCode, $date, 1);
    }
}
