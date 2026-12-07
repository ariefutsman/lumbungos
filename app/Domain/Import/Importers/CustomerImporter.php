<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Pelanggan. Per baris; kode yang sudah ada = error (tidak menimpa).
 */
final class CustomerImporter extends BaseImporter
{
    public function __construct(private readonly SaveCustomerAction $save) {}

    public function type(): ImportType
    {
        return ImportType::Customers;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode', 'PLG-001', __('import.hint.code')),
            ImportColumn::required('nama', 'Toko Maju Jaya', __('import.hint.name')),
            ImportColumn::optional('npwp', '', __('import.hint.text')),
            ImportColumn::optional('nik', '', __('import.hint.text')),
            ImportColumn::optional('alamat', 'Jl. Merdeka 10, Bandung', __('import.hint.text')),
            ImportColumn::optional('telepon', '0812xxxx', __('import.hint.text')),
            ImportColumn::optional('email', '', __('import.hint.text')),
            ImportColumn::optional('limit_kredit', '10000000', __('import.hint.money')),
            ImportColumn::optional('termin_hari', '30', __('import.hint.days')),
            ImportColumn::optional('pkp', 'tidak', __('import.hint.bool_default', ['default' => __('import.bool.no')])),
            ImportColumn::optional('kode_akun_piutang', '', __('import.hint.receivable_account')),
            ImportColumn::optional('aktif', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.yes')])),
            ImportColumn::optional('catatan', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::MasterManage);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->eachRow($rows, $context, function (ImportRow $row): void {
            $this->save->execute([
                'code' => $this->required($row, 'kode'),
                'name' => $this->required($row, 'nama'),
                'npwp' => $this->text($row, 'npwp'),
                'nik' => $this->text($row, 'nik'),
                'address' => $this->text($row, 'alamat'),
                'phone' => $this->text($row, 'telepon'),
                'email' => $this->text($row, 'email'),
                'credit_limit' => ImportValue::money($row->get('limit_kredit'), 'limit_kredit'),
                'payment_term_days' => $this->text($row, 'termin_hari'),
                'is_pkp' => ImportValue::bool($row->get('pkp'), 'pkp', false),
                'receivable_account_id' => $this->accountId($row, 'kode_akun_piutang', required: false),
                'is_active' => ImportValue::bool($row->get('aktif'), 'aktif', true),
                'notes' => $this->text($row, 'catatan'),
            ]);
        });
    }
}
