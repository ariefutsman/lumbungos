<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;

/**
 * Aturan baris jurnal (PRD 2.4, 6.2, 7.5). Dipakai saat menyimpan draft (aturan dasar) dan saat posting (lengkap).
 */
final class JournalValidator
{
    public function __construct(private readonly AccountMappingService $mappings) {}

    /**
     * Aturan dasar, berlaku juga untuk draft: tiap baris punya akun dan tepat satu sisi bernilai positif.
     *
     * @param  list<JournalLineData>  $lines
     */
    public function validateLines(array $lines, JournalOrigin $origin, bool $forPosting): void
    {
        if ($lines === []) {
            throw AccountingException::make('no_lines');
        }

        foreach ($lines as $index => $line) {
            $row = $index + 1;

            if ($line->accountId <= 0) {
                throw AccountingException::make('line_account_required', ['line' => $row]);
            }

            if ($line->debit->isNegative() || $line->credit->isNegative()) {
                throw AccountingException::make('line_negative', ['line' => $row]);
            }

            if ($line->debit->isPositive() === $line->credit->isPositive()) {
                throw AccountingException::make('line_one_side', ['line' => $row]);
            }
        }

        $this->validateAccounts($lines, $origin, $forPosting);
        $this->validateLineBranches($lines);

        if (! $forPosting) {
            return;
        }

        if (count($lines) < 2) {
            throw AccountingException::make('min_lines');
        }

        $debit = Money::sum(array_map(fn (JournalLineData $line): Money => $line->debit, $lines));
        $credit = Money::sum(array_map(fn (JournalLineData $line): Money => $line->credit, $lines));

        if (! $debit->isEqualTo($credit)) {
            throw AccountingException::make('unbalanced', [
                'debit' => Rupiah::format($debit),
                'credit' => Rupiah::format($credit),
            ]);
        }
    }

    /**
     * Cabang harus milik perusahaan aktif; untuk jurnal baru juga harus aktif. Jurnal pembalik tetap boleh di cabang nonaktif.
     */
    public function validateBranch(int $branchId, JournalOrigin $origin): Branch
    {
        $branch = Branch::query()->find($branchId);

        if ($branch === null || ($origin !== JournalOrigin::Reversal && ! $branch->is_active)) {
            throw AccountingException::make('invalid_branch');
        }

        return $branch;
    }

    /**
     * Cabang per baris (bila diisi) harus milik perusahaan aktif.
     *
     * @param  list<JournalLineData>  $lines
     */
    private function validateLineBranches(array $lines): void
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (JournalLineData $line): ?int => $line->branchId, $lines))));

        if ($ids !== [] && Branch::query()->whereKey($ids)->count() !== count($ids)) {
            throw AccountingException::make('invalid_branch');
        }
    }

    /**
     * @param  list<JournalLineData>  $lines
     */
    private function validateAccounts(array $lines, JournalOrigin $origin, bool $forPosting): void
    {
        $ids = array_values(array_unique(array_map(fn (JournalLineData $line): int => $line->accountId, $lines)));

        // Global scope membatasi ke perusahaan aktif: akun perusahaan lain dianggap tidak ada.
        $accounts = Account::query()->whereKey($ids)->get()->keyBy('id');
        $blocked = in_array($origin, [JournalOrigin::Manual, JournalOrigin::OpeningBalance, JournalOrigin::PphFinalUmkm], true)
            ? $this->mappings->accountId(AccountMappingKey::CurrentYearEarnings)
            : null;

        foreach ($lines as $index => $line) {
            $row = $index + 1;
            /** @var Account|null $account */
            $account = $accounts->get($line->accountId);

            if ($account === null) {
                throw AccountingException::make('line_account_invalid', ['line' => $row]);
            }

            if ($account->is_header) {
                throw AccountingException::make('line_account_header', ['line' => $row, 'account' => $account->label()]);
            }

            // Jurnal pembalik & penutup tetap boleh memakai akun yang sudah dinonaktifkan agar void/tutup tahun selalu bisa dilakukan.
            if ($forPosting && ! in_array($origin, [JournalOrigin::Reversal, JournalOrigin::Closing], true) && ! $account->is_active) {
                throw AccountingException::make('line_account_inactive', ['line' => $row, 'account' => $account->label()]);
            }

            if ($blocked !== null && $account->id === $blocked) {
                throw AccountingException::make('line_account_system', ['line' => $row, 'account' => $account->label()]);
            }
        }
    }
}
