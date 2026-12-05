<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountMapping;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah akun default (PRD 6.3). Semua kunci wajib terisi akun detail aktif dengan tipe yang sesuai.
 */
final class UpdateAccountMappingsAction
{
    /**
     * @param  array<string, mixed>  $mappings  kunci → account_id
     */
    public function execute(array $mappings): void
    {
        DB::transaction(function () use ($mappings): void {
            foreach (AccountMappingKey::cases() as $key) {
                $accountId = (int) ($mappings[$key->value] ?? 0);
                $account = $accountId > 0 ? Account::query()->find($accountId) : null;

                if ($account === null || $account->is_header || ! $account->is_active) {
                    throw AccountingException::make('mapping_account_invalid', ['key' => $key->label()]);
                }

                if (! in_array($account->type, $key->allowedTypes(), true)) {
                    throw AccountingException::make('mapping_account_type', [
                        'key' => $key->label(),
                        'types' => implode(', ', array_map(fn ($type): string => $type->label(), $key->allowedTypes())),
                    ]);
                }

                AccountMapping::query()->updateOrCreate(['key' => $key->value], ['account_id' => $account->id]);
            }
        });
    }
}
