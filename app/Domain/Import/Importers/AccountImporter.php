<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Bagan akun. Per baris; kode yang sudah ada = error (tidak menimpa). Induk boleh akun di baris sebelumnya.
 */
final class AccountImporter extends BaseImporter
{
    public function __construct(private readonly SaveAccountAction $save) {}

    public function type(): ImportType
    {
        return ImportType::Accounts;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode', '1-1150', __('import.hint.account_code')),
            ImportColumn::required('nama', 'Bank BCA Operasional', __('import.hint.name')),
            ImportColumn::optional('kode_induk', '1-1100', __('import.hint.parent_code')),
            ImportColumn::optional('tipe', 'asset', __('import.hint.account_type', ['options' => implode(', ', array_map(fn (AccountType $type): string => $type->value, AccountType::cases()))])),
            ImportColumn::optional('saldo_normal', 'debit', __('import.hint.normal_balance')),
            ImportColumn::optional('header', 'tidak', __('import.hint.bool_default', ['default' => __('import.bool.no')])),
            ImportColumn::optional('kas_bank', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.no')])),
            ImportColumn::optional('aktif', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.yes')])),
            ImportColumn::optional('keterangan', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::CoaManage);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->eachRow($rows, $context, function (ImportRow $row): void {
            $parentId = $this->accountId($row, 'kode_induk', required: false);

            if (! $row->filled('tipe') && $parentId === null) {
                $this->required($row, 'tipe');
            }

            $this->save->execute([
                'code' => $this->required($row, 'kode'),
                'name' => $this->required($row, 'nama'),
                'parent_id' => $parentId,
                'type' => $row->filled('tipe') ? $this->enum(AccountType::class, $row, 'tipe')->value : null,
                'normal_balance' => $row->filled('saldo_normal') ? $this->enum(NormalBalance::class, $row, 'saldo_normal')->value : null,
                'is_header' => ImportValue::bool($row->get('header'), 'header', false),
                'is_cash_bank' => ImportValue::bool($row->get('kas_bank'), 'kas_bank', false),
                'is_active' => ImportValue::bool($row->get('aktif'), 'aktif', true),
                'description' => $this->text($row, 'keterangan'),
            ]);
        });
    }
}
