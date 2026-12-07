<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankStatement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus file mutasi yang salah impor. Ditolak bila ada barisnya yang sudah dicocokkan atau dibuatkan transaksi;
 * lepaskan kecocokannya dulu.
 */
final class DeleteBankStatementAction
{
    public function execute(BankStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($statement->getKey());

            if ($statement->lines()->whereIn('status', [BankLineStatus::Matched->value, BankLineStatus::Created->value])->exists()) {
                throw BankException::make('statement_has_matches');
            }

            $statement->lines()->delete();
            $statement->delete();

            Storage::disk(config('import.disk'))->delete($statement->file_path);
        });
    }
}
