<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Piutang awal (PRD 6.4): satu baris = satu faktur saldo awal yang langsung diposting. Atomik.
 */
final class OpeningReceivableImporter extends BaseImporter
{
    public function __construct(
        private readonly SaveSalesInvoiceAction $save,
        private readonly PostSalesInvoiceAction $post,
    ) {}

    public function type(): ImportType
    {
        return ImportType::OpeningReceivables;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode_pelanggan', 'PLG-001', __('import.hint.customer_code')),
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
        return $this->can($user, Permission::SalesCreate, Permission::SalesPost, Permission::JournalCreate, Permission::JournalPost);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->eachRow($rows, $context, function (ImportRow $row) use ($actor): void {
            $invoice = $this->save->execute($actor, [
                'kind' => SalesInvoiceKind::Opening->value,
                'customer_id' => $this->customerId($row, 'kode_pelanggan'),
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
