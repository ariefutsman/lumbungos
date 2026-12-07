<?php

declare(strict_types=1);

namespace App\Domain\Import\Enums;

use App\Domain\Import\Contracts\Importer;
use App\Domain\Import\Importers\AccountImporter;
use App\Domain\Import\Importers\CustomerImporter;
use App\Domain\Import\Importers\JournalImporter;
use App\Domain\Import\Importers\OpeningBalanceImporter;
use App\Domain\Import\Importers\OpeningPayableImporter;
use App\Domain\Import\Importers\OpeningReceivableImporter;
use App\Domain\Import\Importers\OpeningStockImporter;
use App\Domain\Import\Importers\ProductImporter;
use App\Domain\Import\Importers\SupplierImporter;

/**
 * Jenis impor Excel (PRD 10.1).
 */
enum ImportType: string
{
    case Accounts = 'accounts';
    case Customers = 'customers';
    case Suppliers = 'suppliers';
    case Products = 'products';
    case OpeningBalances = 'opening_balances';
    case OpeningReceivables = 'opening_receivables';
    case OpeningPayables = 'opening_payables';
    case OpeningStock = 'opening_stock';
    case Journals = 'journals';

    public function label(): string
    {
        return __('import.type.'.$this->value);
    }

    public function importer(): Importer
    {
        return app(match ($this) {
            self::Accounts => AccountImporter::class,
            self::Customers => CustomerImporter::class,
            self::Suppliers => SupplierImporter::class,
            self::Products => ProductImporter::class,
            self::OpeningBalances => OpeningBalanceImporter::class,
            self::OpeningReceivables => OpeningReceivableImporter::class,
            self::OpeningPayables => OpeningPayableImporter::class,
            self::OpeningStock => OpeningStockImporter::class,
            self::Journals => JournalImporter::class,
        });
    }

    /**
     * Jurnal & saldo awal: semua baris atau tidak sama sekali (PRD 10.1 langkah 4).
     */
    public function isAtomic(): bool
    {
        return ! in_array($this, [self::Accounts, self::Customers, self::Suppliers, self::Products], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
