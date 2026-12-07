<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\CashBank\Services\StatementParser;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Impor file mutasi bank ke satu rekening (PRD 10.2, D-094, skenario 15.10).
 *
 * - File diurai dengan profil impor; baris yang sudah pernah diimpor (hash sama) dilewati dan dihitung sebagai duplikat.
 * - Hash = rekening + tanggal + nominal + keterangan + saldo + urutan kemunculan kunci yang sama dalam file,
 *   sehingga dua transaksi identik di hari yang sama tetap tersimpan dua-duanya.
 * - Setelah disimpan, baris baru langsung dicocokkan otomatis.
 */
final class ImportBankStatementAction
{
    public function __construct(
        private readonly StatementParser $parser,
        private readonly BankMatcher $matcher,
    ) {}

    /**
     * @param  string  $path  path relatif di disk impor
     */
    public function execute(User $actor, int $cashBankAccountId, int $profileId, string $path, string $fileName): BankStatement
    {
        $disk = Storage::disk(config('import.disk'));

        try {
            if (! $actor->can(Permission::ImportRun->value)) {
                throw BankException::make('forbidden');
            }

            $cashBank = CashBankAccount::query()->accessibleBy($actor)->with('account')->find($cashBankAccountId);

            if ($cashBank === null || $cashBank->type !== CashBankType::Bank) {
                throw BankException::make('bank_account_invalid');
            }

            $profile = BankImportProfile::query()->find($profileId) ?? throw BankException::make('profile_invalid');
            $extension = mb_strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            if (! in_array($extension, ['csv', 'xlsx', 'xls', 'txt'], true)) {
                throw BankException::make('file_type');
            }

            $parsed = $this->parser->parse($disk->path($path), $extension, $profile->settings);

            if ($parsed->lines === []) {
                throw BankException::make('no_lines');
            }

            $statement = DB::transaction(function () use ($cashBank, $profile, $path, $fileName, $parsed): BankStatement {
                CashBankAccount::query()->whereKey($cashBank->id)->lockForUpdate()->first();

                $occurrences = [];
                $rows = [];

                foreach ($parsed->lines as $line) {
                    $key = $line->key();
                    $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
                    $rows[] = ['line' => $line, 'hash' => hash('sha256', $cashBank->id.'|'.$key.'|'.$occurrences[$key])];
                }

                $existing = BankStatementLine::query()
                    ->where('cash_bank_account_id', $cashBank->id)
                    ->whereIn('hash', array_column($rows, 'hash'))
                    ->pluck('hash')
                    ->flip();

                $new = array_values(array_filter($rows, fn (array $row): bool => ! $existing->has($row['hash'])));

                if ($new === []) {
                    throw BankException::make('all_duplicates', ['count' => count($rows)]);
                }

                $dates = array_map(fn (array $row): string => $row['line']->date->toDateString(), $rows);

                $statement = BankStatement::query()->create([
                    'cash_bank_account_id' => $cashBank->id,
                    'bank_import_profile_id' => $profile->id,
                    'file_name' => $fileName,
                    'file_path' => $path,
                    'period_start' => min($dates),
                    'period_end' => max($dates),
                    'lines_count' => count($new),
                    'duplicates_count' => count($rows) - count($new),
                ]);

                foreach ($new as $row) {
                    $statement->lines()->create([
                        'cash_bank_account_id' => $cashBank->id,
                        'row_number' => $row['line']->row,
                        'date' => $row['line']->date,
                        'description' => $row['line']->description,
                        'amount_in' => $row['line']->in,
                        'amount_out' => $row['line']->out,
                        'balance' => $row['line']->balance,
                        'hash' => $row['hash'],
                        'status' => BankLineStatus::Unmatched,
                    ]);
                }

                $this->matcher->autoMatch($cashBank);

                return $statement->refresh();
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $statement->setAttribute('skipped_rows', $parsed->skippedRows);

        return $statement;
    }
}
