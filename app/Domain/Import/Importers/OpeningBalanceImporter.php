<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Accounting\Actions\SaveOpeningBalancesAction;
use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Saldo awal akun (D-032): baris dikelompokkan per cabang; jurnal saldo awal cabang yang ada di file diganti.
 * Selisih debit-kredit masuk akun Ekuitas Saldo Awal oleh action. Atomik.
 */
final class OpeningBalanceImporter extends BaseImporter
{
    use ParsesJournalAmounts;

    public function __construct(private readonly SaveOpeningBalancesAction $save) {}

    public function type(): ImportType
    {
        return ImportType::OpeningBalances;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode_cabang', 'PST', __('import.hint.branch_code')),
            ImportColumn::required('kode_akun', '1-1100', __('import.hint.account_code_detail')),
            ImportColumn::optional('debit', '5000000', __('import.hint.debit')),
            ImportColumn::optional('kredit', '', __('import.hint.credit')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::JournalCreate, Permission::JournalPost);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->grouped(
            $rows,
            $context,
            fn (ImportRow $row): array => ['branch_id' => $this->branchId($row, 'kode_cabang'), 'account_id' => $this->accountId($row, 'kode_akun')] + $this->amounts($row),
            fn (ImportRow $row, array $line): string => (string) $line['branch_id'],
            fn (array $lines) => $this->save->execute($actor, [
                'date' => $options['date'] ?? null,
                'branch_id' => $lines[0]['branch_id'],
                'lines' => array_map(fn (array $line): array => [
                    'account_id' => $line['account_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                ], $lines),
            ]),
        );
    }
}
