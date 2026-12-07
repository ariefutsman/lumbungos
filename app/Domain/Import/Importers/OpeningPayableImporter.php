<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Utang awal (PRD 6.4): satu baris = satu faktur saldo awal yang langsung diposting. Atomik.
 */
final class OpeningPayableImporter extends BaseImporter
{
    public function __construct(
        private readonly SavePurchaseInvoiceAction $save,
        private readonly PostPurchaseInvoiceAction $post,
    ) {}

    public function type(): ImportType
    {
        return ImportType::OpeningPayables;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode_supplier', 'SUP-001', __('import.hint.supplier_code')),
            ImportColumn::required('kode_cabang', 'PST', __('import.hint.branch_code')),
            ImportColumn::required('tanggal', '31/12/2025', __('import.hint.date')),
            ImportColumn::optional('jatuh_tempo', '30/01/2026', __('import.hint.due_date')),
            ImportColumn::optional('no_referensi', 'INV-LAMA-001', __('import.hint.reference')),
            ImportColumn::required('nilai', '2500000', __('import.hint.amount')),
            ImportColumn::optional('catatan', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::PurchaseCreate, Permission::PurchasePost, Permission::JournalCreate, Permission::JournalPost);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->eachRow($rows, $context, function (ImportRow $row) use ($actor): void {
            $invoice = $this->save->execute($actor, [
                'kind' => PurchaseInvoiceKind::Opening->value,
                'supplier_id' => $this->supplierId($row, 'kode_supplier'),
                'branch_id' => $this->branchId($row, 'kode_cabang'),
                'date' => ImportValue::date($row->get('tanggal'), 'tanggal')?->toDateString(),
                'due_date' => ImportValue::date($row->get('jatuh_tempo'), 'jatuh_tempo', required: false)?->toDateString(),
                'reference' => $this->text($row, 'no_referensi'),
                'opening_amount' => ImportValue::money($row->get('nilai'), 'nilai', required: true),
                'notes' => $this->text($row, 'catatan'),
            ]);

            $this->post->execute($actor, $invoice);
        });
    }
}
