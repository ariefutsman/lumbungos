<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Accounting\Actions\CreateManualJournalAction;
use App\Domain\Accounting\Actions\PostJournalAction;
use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * Jurnal umum: baris dikelompokkan per `no_bukti` menjadi satu jurnal manual. Default draft;
 * opsi `post` langsung memposting (perlu hak posting). Atomik.
 */
final class JournalImporter extends BaseImporter
{
    use ParsesJournalAmounts;

    public function __construct(
        private readonly CreateManualJournalAction $create,
        private readonly PostJournalAction $post,
    ) {}

    public function type(): ImportType
    {
        return ImportType::Journals;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('no_bukti', 'JU-001', __('import.hint.voucher')),
            ImportColumn::required('tanggal', '15/01/2026', __('import.hint.date')),
            ImportColumn::required('kode_cabang', 'PST', __('import.hint.branch_code')),
            ImportColumn::required('keterangan', 'Biaya sewa Januari', __('import.hint.journal_description')),
            ImportColumn::required('kode_akun', '6-1100', __('import.hint.account_code_detail')),
            ImportColumn::optional('debit', '3000000', __('import.hint.debit')),
            ImportColumn::optional('kredit', '', __('import.hint.credit')),
            ImportColumn::optional('memo', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::JournalCreate);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $post = (bool) ($options['post'] ?? false);

        if ($post && ! $this->can($actor, Permission::JournalPost)) {
            $context->fail(array_map(fn (ImportRow $row): int => $row->number, $rows), null, __('import.errors.post_forbidden'));

            return;
        }

        $this->grouped(
            $rows,
            $context,
            fn (ImportRow $row): array => [
                'voucher' => mb_strtoupper($this->required($row, 'no_bukti')),
                'date' => ImportValue::date($row->get('tanggal'), 'tanggal')?->toDateString(),
                'branch_id' => $this->branchId($row, 'kode_cabang'),
                'description' => $this->required($row, 'keterangan'),
                'account_id' => $this->accountId($row, 'kode_akun'),
                'memo' => $this->text($row, 'memo'),
            ] + $this->amounts($row),
            fn (ImportRow $row, array $line): string => $line['voucher'],
            function (array $lines) use ($actor, $post): void {
                $first = $lines[0];
                $debit = BigDecimal::zero();
                $credit = BigDecimal::zero();

                foreach ($lines as $line) {
                    if ($line['date'] !== $first['date'] || $line['branch_id'] !== $first['branch_id']) {
                        throw ImportException::make('voucher_mismatch', ['voucher' => $first['voucher']]);
                    }

                    $debit = $debit->plus($line['debit']);
                    $credit = $credit->plus($line['credit']);
                }

                // Draft pun harus seimbang agar file impor tidak menyisakan jurnal yang tak bisa diposting.
                if (! $debit->isEqualTo($credit)) {
                    throw ImportException::make('voucher_unbalanced', ['voucher' => $first['voucher'], 'debit' => (string) $debit, 'credit' => (string) $credit]);
                }

                $journal = $this->create->execute($actor, [
                    'branch_id' => $first['branch_id'],
                    'date' => $first['date'],
                    'description' => $first['description'],
                    'reference' => $first['voucher'],
                    'lines' => array_map(fn (array $line): array => [
                        'account_id' => $line['account_id'],
                        'debit' => $line['debit'],
                        'credit' => $line['credit'],
                        'memo' => $line['memo'],
                    ], $lines),
                ]);

                if ($post) {
                    $this->post->execute($actor, $journal);
                }
            },
        );
    }
}
