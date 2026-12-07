<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Supplier. Per baris; kode yang sudah ada = error (tidak menimpa).
 */
final class SupplierImporter extends BaseImporter
{
    public function __construct(private readonly SaveSupplierAction $save) {}

    public function type(): ImportType
    {
        return ImportType::Suppliers;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode', 'SUP-001', __('import.hint.code')),
            ImportColumn::required('nama', 'CV Sumber Makmur', __('import.hint.name')),
            ImportColumn::optional('npwp', '', __('import.hint.text')),
            ImportColumn::optional('alamat', 'Jl. Industri 5, Bekasi', __('import.hint.text')),
            ImportColumn::optional('kontak', 'Budi', __('import.hint.text')),
            ImportColumn::optional('telepon', '021xxxx', __('import.hint.text')),
            ImportColumn::optional('email', '', __('import.hint.text')),
            ImportColumn::optional('termin_hari', '30', __('import.hint.days')),
            ImportColumn::optional('pkp', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.no')])),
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
                'address' => $this->text($row, 'alamat'),
                'contact_person' => $this->text($row, 'kontak'),
                'phone' => $this->text($row, 'telepon'),
                'email' => $this->text($row, 'email'),
                'payment_term_days' => $this->text($row, 'termin_hari'),
                'is_pkp' => ImportValue::bool($row->get('pkp'), 'pkp', false),
                'is_active' => ImportValue::bool($row->get('aktif'), 'aktif', true),
                'notes' => $this->text($row, 'catatan'),
            ]);
        });
    }
}
