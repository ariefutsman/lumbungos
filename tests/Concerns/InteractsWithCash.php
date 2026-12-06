<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\CashBank\Actions\PostCashTransactionAction;
use App\Domain\CashBank\Actions\SaveCashBankAccountAction;
use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;

/**
 * Helper test kas & bank (Fase 7).
 */
trait InteractsWithCash
{
    /**
     * @param  list<array<string, mixed>>  $lines  account (kode), amount, ...
     * @param  array<string, mixed>  $data
     */
    protected function draftCash(CashTransactionType $type, array $lines, array $data = []): CashTransaction
    {
        return app(SaveCashTransactionAction::class)->execute($this->actor(), $type, [
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId(),
            ...$data,
            'lines' => array_map(fn (array $line): array => [
                'account_id' => $this->accountId($line['account']),
                ...array_diff_key($line, ['account' => true]),
            ], $lines),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $data
     */
    protected function cashIn(array $lines, array $data = []): CashTransaction
    {
        return $this->postCash($this->draftCash(CashTransactionType::In, $lines, $data));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $data
     */
    protected function cashOut(array $lines, array $data = []): CashTransaction
    {
        return $this->postCash($this->draftCash(CashTransactionType::Out, $lines, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function draftTransfer(string $from, string $to, string $amount, array $data = []): CashTransaction
    {
        return app(SaveCashTransactionAction::class)->execute($this->actor(), CashTransactionType::Transfer, [
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId($from),
            'to_cash_bank_account_id' => $this->cashBankId($to),
            'amount' => $amount,
            ...$data,
        ]);
    }

    protected function postCash(CashTransaction $transaction): CashTransaction
    {
        return app(PostCashTransactionAction::class)->execute($this->actor(), $transaction);
    }

    /**
     * Cabang kedua (BDG) dengan gudang dan rekening kas khusus cabang (1-1103 Kas Bandung).
     */
    protected function bandungBranch(): Branch
    {
        $branch = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
        Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);

        app(SaveCashBankAccountAction::class)->execute([
            'type' => 'cash',
            'account_source' => 'new',
            'parent_id' => $this->accountId('1-1100'),
            'code' => '1-1103',
            'name' => 'Kas Bandung',
            'branch_id' => $branch->id,
        ]);

        return $branch;
    }

    protected function cashBankModel(string $accountCode): CashBankAccount
    {
        return CashBankAccount::query()->findOrFail($this->cashBankId($accountCode));
    }
}
