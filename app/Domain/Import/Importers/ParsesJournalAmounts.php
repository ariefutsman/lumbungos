<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Services\ImportValue;
use Brick\Math\BigDecimal;

/**
 * Kolom `debit` / `kredit`: tepat satu yang diisi lebih dari nol.
 */
trait ParsesJournalAmounts
{
    /**
     * @return array{debit: string, credit: string}
     */
    protected function amounts(ImportRow $row): array
    {
        $debit = ImportValue::money($row->get('debit'), 'debit') ?? '0.00';
        $credit = ImportValue::money($row->get('kredit'), 'kredit') ?? '0.00';

        if (BigDecimal::of($debit)->isPositive() === BigDecimal::of($credit)->isPositive()) {
            throw ImportException::make('debit_credit_one', [], 'debit');
        }

        return ['debit' => $debit, 'credit' => $credit];
    }
}
