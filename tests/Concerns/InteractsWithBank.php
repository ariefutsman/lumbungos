<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\CashBank\Actions\ImportBankStatementAction;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankStatement;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bantuan test mutasi bank: file CSV "Format umum LumbungOS" (Tanggal;Keterangan;Masuk;Keluar;Saldo, koma desimal).
 */
trait InteractsWithBank
{
    /**
     * @param  list<array{0: string, 1: string, 2?: string, 3?: string, 4?: string}>  $rows  [tanggal, keterangan, masuk, keluar, saldo]
     * @param  list<string>  $preamble  baris judul di atas header
     */
    protected function bankCsv(array $rows, array $preamble = []): string
    {
        $lines = [...$preamble, 'Tanggal;Keterangan;Masuk;Keluar;Saldo'];

        foreach ($rows as $row) {
            $lines[] = implode(';', [$row[0], $row[1], $row[2] ?? '', $row[3] ?? '', $row[4] ?? '']);
        }

        $path = 'imports/test/bank-'.Str::uuid().'.csv';
        Storage::disk(config('import.disk'))->put($path, implode("\n", $lines)."\n");

        return $path;
    }

    protected function generalProfileId(): int
    {
        return (int) BankImportProfile::query()->where('name', 'Format umum LumbungOS')->valueOrFail('id');
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: string, 3?: string, 4?: string}>  $rows
     */
    protected function importStatement(array $rows, string $accountCode = '1-1201', ?User $user = null, ?int $profileId = null): BankStatement
    {
        return app(ImportBankStatementAction::class)->execute(
            $user ?? $this->owner,
            $this->cashBankId($accountCode),
            $profileId ?? $this->generalProfileId(),
            $this->bankCsv($rows),
            'mutasi.csv',
        );
    }
}
