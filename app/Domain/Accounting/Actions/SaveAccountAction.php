<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Accounting\Services\AccountUsageService;
use Illuminate\Support\Facades\DB;

/**
 * Membuat atau mengubah akun (PRD 6.2).
 *
 * - Induk harus akun header dengan tipe yang cocok (AccountType::canBeChildOf), dan tidak boleh membentuk lingkaran.
 * - Akun yang sudah punya transaksi atau anak tidak boleh berganti tipe atau header/detail.
 * - Akun sistem: kode, nama, dan keterangan boleh diubah; tipe, header/detail, dan status aktif dikunci.
 * - Akun yang dipakai sebagai akun default atau dirujuk master data tidak boleh dinonaktifkan.
 * - Akun yang menjadi rekening kas/bank harus tetap akun kas/bank.
 */
final class SaveAccountAction
{
    public function __construct(
        private readonly AccountMappingService $mappings,
        private readonly AccountUsageService $usage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Account $account = null): Account
    {
        return DB::transaction(function () use ($data, $account): Account {
            $account = $account === null ? new Account : Account::query()->lockForUpdate()->findOrFail($account->getKey());
            $isNew = ! $account->exists;

            $parent = filled($data['parent_id'] ?? null) ? Account::query()->find((int) $data['parent_id']) : null;

            if (filled($data['parent_id'] ?? null) && $parent === null) {
                throw AccountingException::make('account_parent_invalid');
            }

            $type = AccountType::tryFrom((string) (($data['type'] ?? null) ?: ($parent?->type->value ?? '')));

            if ($type === null) {
                throw AccountingException::make('account_type_required');
            }

            $isHeader = (bool) ($data['is_header'] ?? false);
            $isActive = (bool) ($data['is_active'] ?? true);
            $normal = NormalBalance::tryFrom((string) ($data['normal_balance'] ?? '')) ?? $type->defaultNormalBalance();

            if ($parent !== null) {
                $this->ensureValidParent($parent, $type, $account);
            }

            if (! $isNew) {
                $this->ensureStructuralChangesAllowed($account, $type, $isHeader, $isActive);
            }

            $account->fill([
                'parent_id' => $parent?->id,
                'code' => mb_strtoupper(trim((string) ($data['code'] ?? ''))),
                'name' => trim((string) ($data['name'] ?? '')),
                'type' => $type,
                'normal_balance' => $normal,
                'is_header' => $isHeader,
                'is_active' => $isActive,
                'is_cash_bank' => ! $isHeader && $type === AccountType::Asset && (bool) ($data['is_cash_bank'] ?? false),
                'cash_flow_category' => CashFlowCategory::tryFrom((string) ($data['cash_flow_category'] ?? ''))
                    ?? ($isNew ? CashFlowCategory::defaultFor(mb_strtoupper(trim((string) ($data['code'] ?? ''))), $type, $parent?->cash_flow_category) : $account->cash_flow_category),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            ]);

            if (! $isNew && $account->isDirty('is_cash_bank') && ! $account->is_cash_bank && $this->usage->isCashBankAccount($account)) {
                throw AccountingException::make('account_cash_bank_linked');
            }

            if ($account->code === '' || $account->name === '') {
                throw AccountingException::make('account_code_name_required');
            }

            $duplicate = Account::query()
                ->where('code', $account->code)
                ->when(! $isNew, fn ($query) => $query->whereKeyNot($account->getKey()))
                ->exists();

            if ($duplicate) {
                throw AccountingException::make('account_code_taken', ['code' => $account->code]);
            }

            $account->save();

            return $account;
        });
    }

    private function ensureValidParent(Account $parent, AccountType $type, Account $account): void
    {
        if (! $parent->is_header) {
            throw AccountingException::make('account_parent_not_header');
        }

        if (! $type->canBeChildOf($parent->type)) {
            throw AccountingException::make('account_parent_type');
        }

        if (! $account->exists) {
            return;
        }

        // Induk tidak boleh akun itu sendiri atau turunannya.
        $cursor = $parent;

        while ($cursor !== null) {
            if ($cursor->id === $account->id) {
                throw AccountingException::make('account_parent_cycle');
            }

            $cursor = $cursor->parent_id === null ? null : Account::query()->find($cursor->parent_id);
        }
    }

    private function ensureStructuralChangesAllowed(Account $account, AccountType $type, bool $isHeader, bool $isActive): void
    {
        $typeChanged = $account->type !== $type;
        $headerChanged = $account->is_header !== $isHeader;

        if ($account->is_system && ($typeChanged || $headerChanged || ! $isActive)) {
            throw AccountingException::make('account_system_locked');
        }

        if ($typeChanged && ($account->hasJournalLines() || $account->children()->exists())) {
            throw AccountingException::make('account_type_locked');
        }

        if ($headerChanged && $isHeader && $account->hasJournalLines()) {
            throw AccountingException::make('account_header_has_lines');
        }

        if ($headerChanged && ! $isHeader && $account->children()->exists()) {
            throw AccountingException::make('account_detail_has_children');
        }

        if (! $isActive && $account->is_active) {
            if ($this->mappings->isMapped($account)) {
                throw AccountingException::make('account_mapped');
            }

            if ($this->usage->isUsedByMasterData($account, includeCashBank: false)) {
                throw AccountingException::make('account_in_use');
            }

            if ($account->children()->where('is_active', true)->exists()) {
                throw AccountingException::make('account_has_active_children');
            }
        }
    }
}
