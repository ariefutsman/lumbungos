<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Accounting\Actions\CreateManualJournalAction;
use App\Domain\Accounting\Actions\PostJournalAction;
use App\Domain\Accounting\Actions\SaveOpeningBalancesAction;
use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Actions\ImportBankStatementAction;
use App\Domain\CashBank\Actions\PostCashTransactionAction;
use App\Domain\CashBank\Actions\SaveCashBankAccountAction;
use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Actions\VoidCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\CashBank\Services\ReconciliationService;
use App\Domain\Import\Actions\UploadImportAction;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Inventory\Actions\FillStockOpnameLinesAction;
use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Domain\Inventory\Actions\PostStockTransferAction;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Actions\SaveProductCategoryAction;
use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Actions\SaveStockOpnameAction;
use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Period\Actions\ClosePeriodAction;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\PostPurchaseReturnAction;
use App\Domain\Purchasing\Actions\PostSupplierPaymentAction;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Actions\PostReceiptAction;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Actions\PostSalesReturnAction;
use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Actions\SaveSalesReturnAction;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Domain\Tenancy\Actions\CreateCompanyAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Data demo lokal (bukan produksi). Semua kata sandi: "password".
 *
 * - superadmin@lumbungos.test  → panel /platform
 * - admin@lumbungos.test       → Owner di 2 perusahaan (memunculkan halaman pilih perusahaan)
 * - kasir@lumbungos.test       → Kasir di "Toko Maju Jaya", hanya cabang Bandung
 * - akuntan@lumbungos.test     → Akuntan di "Toko Maju Jaya", semua cabang
 *
 * "Toko Maju Jaya" (Fase 12): 2 cabang (Pusat, Bandung), 3 gudang (Utama, Grosir, Bandung), 50 produk dalam 7 kategori,
 * 11 pelanggan, 4 supplier, dan 6 bulan transaksi: 5 bulan penuh sebelum bulan berjalan dari Demo\DemoHistory
 * (penjualan tunai & kredit, pembelian, penerimaan, pembayaran, beban, transfer, retur, void) ditambah skenario bulan
 * berjalan (draft, rekonsiliasi bank, impor). Bulan-bulan sebelum bulan berjalan sudah ditutup.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(): void
    {
        $superAdmin = User::query()->updateOrCreate(
            ['email' => 'superadmin@lumbungos.test'],
            ['name' => 'Super Admin', 'password' => self::PASSWORD, 'email_verified_at' => now()],
        );
        $superAdmin->forceFill(['is_super_admin' => true])->save();

        $owner = User::query()->updateOrCreate(
            ['email' => 'admin@lumbungos.test'],
            ['name' => 'Admin LumbungOS', 'password' => self::PASSWORD, 'email_verified_at' => now()],
        );

        if (Company::query()->where('slug', 'toko-maju-jaya')->exists()) {
            return;
        }

        $createCompany = app(CreateCompanyAction::class);

        $toko = $createCompany->execute($owner, ['name' => 'Toko Maju Jaya', 'address' => 'Jl. Merdeka No. 10, Jakarta']);
        $createCompany->execute($owner, ['name' => 'CV Sentosa Abadi', 'address' => 'Jl. Pahlawan No. 5, Surabaya']);

        // Toko Maju Jaya memakai paket Bisnis agar bisa punya lebih dari satu cabang.
        $toko->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);

        app(CurrentCompany::class)->run($toko, function () use ($owner): void {
            $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Cabang Bandung', 'address' => 'Jl. Asia Afrika No. 8, Bandung']);
            Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung']);
            Warehouse::query()->create(['branch_id' => (int) Branch::query()->where('code', 'PST')->value('id'), 'code' => 'PST-02', 'name' => 'Gudang Grosir']);

            app(AddCompanyMemberAction::class)->execute($owner, [
                'name' => 'Kasir Bandung',
                'email' => 'kasir@lumbungos.test',
                'password' => self::PASSWORD,
                'role' => CompanyRole::Cashier,
                'branch_ids' => [$bandung->id],
            ]);

            app(AddCompanyMemberAction::class)->execute($owner, [
                'name' => 'Akuntan Toko',
                'email' => 'akuntan@lumbungos.test',
                'password' => self::PASSWORD,
                'role' => CompanyRole::Accountant,
                'branch_ids' => [],
            ]);

            // Audit log demo mencatat Owner sebagai pelaku (D-091), bukan "Sistem".
            auth()->setUser($owner);

            $months = $this->historyMonths();
            $historyStart = $months[0] ?? app(PeriodService::class)->today()->startOfMonth();
            $cashier = User::query()->where('email', 'kasir@lumbungos.test')->sole();

            $this->seedJournals($owner, $bandung);
            $this->seedMasterData($bandung);
            $this->enableVat();
            $this->seedOpeningStock($owner, $historyStart);
            $this->seedOpeningDocuments($owner, $historyStart);
            (new DemoHistory($owner, $cashier))->run($months);
            $this->seedInventory($owner);
            $this->seedSales($owner);
            $this->seedPurchases($owner);
            $this->seedCash($owner, $bandung);
            $this->seedBankAndImports($owner);
            $this->closePastPeriods($owner);
        });
    }

    /**
     * Fase 12: bulan-bulan penuh sebelum bulan berjalan (paling banyak 5, tidak sebelum awal tahun buku) yang diisi
     * riwayat transaksi; bersama bulan berjalan menjadi 6 bulan transaksi (D-108).
     *
     * @return list<CarbonImmutable>
     */
    private function historyMonths(): array
    {
        $current = app(PeriodService::class)->today()->startOfMonth();
        $fiscalStart = FiscalYear::query()->orderBy('starts_on')->value('starts_on')->toImmutable()->startOfDay();
        $months = [];

        for ($i = 5; $i >= 1; $i--) {
            $month = $current->subMonthsNoOverflow($i);

            if ($month->greaterThanOrEqualTo($fiscalStart)) {
                $months[] = $month;
            }
        }

        return $months;
    }

    private function enableVat(): void
    {
        $taxes = app(TaxSettingsService::class);
        $settings = $taxes->get();
        $taxes->save(new TaxSettings(
            isPkp: true,
            pricesIncludeVat: false,
            pphFinalUmkmEnabled: $settings->pphFinalUmkmEnabled,
            defaultVatRateId: $settings->defaultVatRateId,
            rounding: $settings->rounding,
        ));
    }

    /**
     * Saldo awal stok seluruh produk di gudang utama pada awal riwayat transaksi.
     */
    private function seedOpeningStock(User $owner, CarbonImmutable $date): void
    {
        $products = Product::query()->pluck('id', 'sku');
        $pcs = (int) Unit::query()->where('code', 'PCS')->value('id');
        $lines = [];

        foreach (DemoCatalog::products() as $row) {
            if ($row['service'] ?? false) {
                continue;
            }

            $lines[] = ['product_id' => (int) $products[$row['sku']], 'unit_id' => $pcs, 'quantity' => (string) DemoHistory::openingQuantity($row), 'unit_cost' => (string) $row['cost']];
        }

        $opening = app(SaveStockAdjustmentAction::class)->execute($owner, [
            'kind' => 'opening',
            'date' => $date->toDateString(),
            'warehouse_id' => (int) Warehouse::query()->where('code', 'UTAMA')->value('id'),
            'notes' => 'Saldo awal stok gudang utama',
            'lines' => $lines,
        ]);
        app(PostStockAdjustmentAction::class)->execute($owner, $opening);
    }

    /**
     * Saldo awal piutang & utang dari pembukuan lama, tanggal awal riwayat transaksi.
     */
    private function seedOpeningDocuments(User $owner, CarbonImmutable $date): void
    {
        $branch = (int) Branch::query()->where('code', 'PST')->value('id');

        app(PostSalesInvoiceAction::class)->execute($owner, app(SaveSalesInvoiceAction::class)->execute($owner, [
            'kind' => 'opening',
            'date' => $date->toDateString(),
            'customer_id' => (int) Customer::query()->where('code', 'C-0002')->value('id'),
            'branch_id' => $branch,
            'reference' => 'Nota lama 0457',
            'opening_amount' => '1250000',
        ]));

        app(PostPurchaseInvoiceAction::class)->execute($owner, app(SavePurchaseInvoiceAction::class)->execute($owner, [
            'kind' => 'opening',
            'date' => $date->toDateString(),
            'supplier_id' => (int) Supplier::query()->where('code', 'S-0002')->value('id'),
            'branch_id' => $branch,
            'reference' => 'Nota UD-0098',
            'opening_amount' => '800000',
        ]));
    }

    /**
     * Fase 10: semua bulan sebelum bulan berjalan sudah ditutup, sehingga bulan berjalan menjadi periode berikutnya
     * di halaman Tutup Buku.
     */
    private function closePastPeriods(User $owner): void
    {
        $monthStart = app(PeriodService::class)->today()->startOfMonth()->toDateString();

        Period::query()
            ->where('status', PeriodStatus::Open->value)
            ->where('ends_on', '<', $monthStart)
            ->orderBy('starts_on')
            ->get()
            ->each(fn (Period $period) => app(ClosePeriodAction::class)->execute($owner, $period));
    }

    private function seedMasterData(Branch $bandung): void
    {
        $account = fn (string $code): int => (int) Account::query()->where('code', $code)->value('id');
        $unit = fn (string $code): int => (int) Unit::query()->where('code', $code)->value('id');

        foreach (DemoCatalog::customers() as $customer) {
            unset($customer['branch']);
            app(SaveCustomerAction::class)->execute($customer);
        }

        foreach (DemoCatalog::suppliers() as $supplier) {
            app(SaveSupplierAction::class)->execute($supplier);
        }

        $categories = [];

        foreach (array_keys(DemoCatalog::CATEGORIES) as $name) {
            $categories[$name] = app(SaveProductCategoryAction::class)->execute($name === 'Jasa' ? ['name' => $name, 'sales_account_id' => $account('4-1000')] : ['name' => $name]);
        }

        foreach (DemoCatalog::products() as $row) {
            $service = $row['service'] ?? false;

            app(SaveProductAction::class)->execute([
                'type' => $service ? 'service' : 'stock',
                'sku' => $row['sku'],
                'name' => $row['name'],
                'category_id' => $categories[$row['category']]->id,
                'base_unit_id' => $unit($service ? 'JAM' : 'PCS'),
                'sale_price' => (string) $row['price'],
                'last_purchase_price' => $service ? null : (string) $row['cost'],
                'min_stock' => $service ? null : (string) $row['min'],
                'conversions' => $row['box'] === null ? [] : [['unit_id' => $unit('BOX'), 'ratio' => (string) $row['box']]],
            ]);
        }

        app(SaveCashBankAccountAction::class)->execute([
            'type' => 'cash',
            'parent_id' => $account('1-1100'),
            'code' => '1-1103',
            'name' => 'Kas Cabang Bandung',
            'branch_id' => $bandung->id,
        ]);

        app(SaveCashBankAccountAction::class)->execute([
            'type' => 'bank',
            'parent_id' => $account('1-1200'),
            'code' => '1-1202',
            'name' => 'Bank BCA Cabang Bandung',
            'bank_name' => 'BCA',
            'account_number' => '7310012345',
            'account_holder' => 'Toko Maju Jaya',
            'branch_id' => $bandung->id,
        ]);

        CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1201'))->sole()->update([
            'bank_name' => 'Bank Mandiri',
            'account_number' => '1230009876543',
            'account_holder' => 'Toko Maju Jaya',
        ]);
    }

    /**
     * Saldo awal stok di gudang utama, transfer ke Bandung, penyesuaian rusak, dan draft opname.
     */
    private function seedInventory(User $owner): void
    {
        $product = fn (string $sku): Product => Product::query()->where('sku', $sku)->firstOrFail();
        $unit = fn (string $code): int => (int) Unit::query()->where('code', $code)->value('id');
        $warehouse = fn (string $code): int => (int) Warehouse::query()->where('code', $code)->value('id');
        $today = app(PeriodService::class)->today();
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();
        $main = (int) Warehouse::query()->orderBy('id')->value('id');

        $transfer = app(SaveStockTransferAction::class)->execute($owner, [
            'date' => $day(2),
            'warehouse_id' => $main,
            'to_warehouse_id' => $warehouse('BDG-01'),
            'notes' => 'Kirim stok ke cabang Bandung',
            'lines' => [
                ['product_id' => $product('BRS-5KG')->id, 'unit_id' => $unit('PCS'), 'quantity' => '30'],
                ['product_id' => $product('AIR-600')->id, 'unit_id' => $unit('BOX'), 'quantity' => '5'],
            ],
        ]);
        app(PostStockTransferAction::class)->execute($owner, $transfer);

        $adjustment = app(SaveStockAdjustmentAction::class)->execute($owner, [
            'date' => $day(3),
            'warehouse_id' => $main,
            'notes' => 'Kemasan bocor',
            'lines' => [['product_id' => $product('MNY-1L')->id, 'unit_id' => $unit('PCS'), 'direction' => 'out', 'quantity' => '6', 'notes' => 'Bocor']],
        ]);
        app(PostStockAdjustmentAction::class)->execute($owner, $adjustment);

        app(SaveStockOpnameAction::class)->execute($owner, [
            'date' => $day(4),
            'warehouse_id' => $warehouse('BDG-01'),
            'notes' => 'Opname bulanan Bandung (draft)',
            'lines' => app(FillStockOpnameLinesAction::class)->execute($owner, $warehouse('BDG-01'), $day(4)),
        ]);
    }

    /**
     * Penjualan demo (PKP): saldo awal piutang, faktur kredit + PPh 23, faktur tunai, penerimaan sebagian, retur, draft.
     */
    private function seedSales(User $owner): void
    {
        $customer = fn (string $code): int => (int) Customer::query()->where('code', $code)->value('id');
        $product = fn (string $sku): Product => Product::query()->where('sku', $sku)->firstOrFail();
        $unit = fn (string $code): int => (int) Unit::query()->where('code', $code)->value('id');
        $rate = fn (string $code): int => (int) TaxRate::query()->where('code', $code)->value('id');
        $today = app(PeriodService::class)->today();
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();
        $main = (int) Warehouse::query()->orderBy('id')->value('id');
        $kasBesar = (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1101'))->value('id');
        $mandiri = (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1201'))->value('id');
        $branch = (int) Warehouse::query()->whereKey($main)->value('branch_id');
        $save = app(SaveSalesInvoiceAction::class);
        $post = app(PostSalesInvoiceAction::class);

        $credit = $post->execute($owner, $save->execute($owner, [
            'kind' => 'credit',
            'date' => $day(5),
            'customer_id' => $customer('C-0001'),
            'warehouse_id' => $main,
            'vat_rate_id' => $rate('PPN12'),
            'withholding_rate_id' => $rate('PPH23-2'),
            'tax_invoice_number' => '010.000-26.00000123',
            'tax_invoice_date' => $day(5),
            'lines' => [
                ['product_id' => $product('BRS-5KG')->id, 'unit_id' => $unit('BOX'), 'quantity' => '5', 'unit_price' => '312000'],
                ['product_id' => $product('JS-ANTAR')->id, 'unit_id' => $unit('JAM'), 'quantity' => '2', 'unit_price' => '50000'],
            ],
        ]));

        $post->execute($owner, $save->execute($owner, [
            'kind' => 'cash',
            'date' => $day(6),
            'customer_id' => $customer('UMUM'),
            'warehouse_id' => $main,
            'cash_bank_account_id' => $kasBesar,
            'vat_rate_id' => $rate('PPN12'),
            'lines' => [
                ['product_id' => $product('AIR-600')->id, 'unit_id' => $unit('PCS'), 'quantity' => '24', 'unit_price' => '4000'],
                ['product_id' => $product('MNY-1L')->id, 'unit_id' => $unit('PCS'), 'quantity' => '6', 'unit_price' => '18500', 'discount_percent' => '5'],
            ],
        ]));

        $receipt = app(SaveReceiptAction::class)->execute($owner, [
            'date' => $day(7),
            'branch_id' => $branch,
            'customer_id' => $customer('C-0001'),
            'cash_bank_account_id' => $mandiri,
            'amount' => '1000000',
            'reference' => 'Transfer Mandiri',
            'allocations' => [['sales_invoice_id' => $credit->id, 'amount' => '1000000']],
        ]);
        app(PostReceiptAction::class)->execute($owner, $receipt);

        $return = app(SaveSalesReturnAction::class)->execute($owner, [
            'sales_invoice_id' => $credit->id,
            'date' => $day(8),
            'notes' => 'Karung sobek',
            'lines' => [['sales_invoice_line_id' => $credit->lines()->orderBy('line_no')->value('id'), 'quantity' => '1']],
        ]);
        app(PostSalesReturnAction::class)->execute($owner, $return);

        $save->execute($owner, [
            'kind' => 'credit',
            'date' => $day(9),
            'customer_id' => $customer('C-0002'),
            'warehouse_id' => $main,
            'vat_rate_id' => $rate('PPN12'),
            'notes' => 'Menunggu konfirmasi pelanggan',
            'lines' => [['product_id' => $product('MNY-1L')->id, 'unit_id' => $unit('BOX'), 'quantity' => '2', 'unit_price' => '210000']],
        ]);
    }

    /**
     * Kas masuk (bunga), kas keluar (listrik; jasa servis dengan PPN & PPh 23), transfer antar rekening & antar cabang,
     * biaya sewa cabang Bandung, dan satu draft kas masuk.
     */
    private function seedCash(User $owner, Branch $bandung): void
    {
        $account = fn (string $code): int => (int) Account::query()->where('code', $code)->value('id');
        $cash = fn (string $code): int => (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', $code))->value('id');
        $today = app(PeriodService::class)->today();
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();
        $pusat = (int) Branch::query()->where('code', 'PST')->value('id');
        $save = app(SaveCashTransactionAction::class);
        $post = app(PostCashTransactionAction::class);

        $post->execute($owner, $save->execute($owner, CashTransactionType::In, [
            'date' => $day(5),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1201'),
            'counterparty' => 'Bank Mandiri',
            'lines' => [['account_id' => $account('7-1000'), 'description' => 'Bunga rekening giro', 'amount' => '125000']],
        ]));

        $post->execute($owner, $save->execute($owner, CashTransactionType::Out, [
            'date' => $day(6),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1101'),
            'counterparty' => 'PLN',
            'reference' => 'ID-PEL 5312009981',
            'lines' => [
                ['account_id' => $account('6-3000'), 'description' => 'Listrik toko', 'amount' => '850000'],
                ['account_id' => $account('6-3000'), 'description' => 'Internet', 'amount' => '350000'],
            ],
        ]));

        $post->execute($owner, $save->execute($owner, CashTransactionType::Out, [
            'date' => $day(8),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1201'),
            'supplier_id' => (int) Supplier::query()->where('code', 'S-0001')->value('id'),
            'vat_rate_id' => (int) TaxRate::query()->where('code', 'PPN12')->value('id'),
            'withholding_rate_id' => (int) TaxRate::query()->where('code', 'PPH23-2')->value('id'),
            'tax_invoice_number' => '010.000-26.00004501',
            'tax_invoice_date' => $day(8),
            'lines' => [['account_id' => $account('6-9000'), 'description' => 'Jasa servis mesin pendingin', 'amount' => '1500000', 'is_vat_applicable' => true, 'is_withholding_applicable' => true]],
        ]));

        $post->execute($owner, $save->execute($owner, CashTransactionType::Transfer, [
            'date' => $day(9),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1201'),
            'to_cash_bank_account_id' => $cash('1-1101'),
            'amount' => '2000000',
            'notes' => 'Tarik tunai untuk kas toko',
        ]));

        $post->execute($owner, $save->execute($owner, CashTransactionType::Transfer, [
            'date' => $day(9),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1201'),
            'to_branch_id' => $bandung->id,
            'to_cash_bank_account_id' => $cash('1-1202'),
            'amount' => '5000000',
            'fee' => '6500',
            'notes' => 'Modal kerja cabang Bandung',
        ]));

        $post->execute($owner, $save->execute($owner, CashTransactionType::Out, [
            'date' => $day(10),
            'branch_id' => $bandung->id,
            'cash_bank_account_id' => $cash('1-1202'),
            'counterparty' => 'Pemilik Ruko Asia Afrika',
            'lines' => [['account_id' => $account('6-2000'), 'description' => 'Sewa ruko Desember', 'amount' => '3000000']],
        ]));

        // Contoh void (Fase 8): kas keluar salah input dibatalkan dengan jurnal pembalik.
        $wrong = $post->execute($owner, $save->execute($owner, CashTransactionType::Out, [
            'date' => $day(11),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1101'),
            'counterparty' => 'Toko ATK Sinar',
            'lines' => [['account_id' => $account('6-9000'), 'description' => 'Alat tulis kantor', 'amount' => '275000']],
        ]));
        app(VoidCashTransactionAction::class)->execute($owner, $wrong, 'Tercatat dua kali, nota yang sama sudah dicatat lewat faktur pembelian.');

        $save->execute($owner, CashTransactionType::In, [
            'date' => $day(12),
            'branch_id' => $pusat,
            'cash_bank_account_id' => $cash('1-1101'),
            'counterparty' => 'Pengepul barang bekas',
            'lines' => [['account_id' => $account('4-9000'), 'description' => 'Penjualan kardus bekas', 'amount' => '45000']],
        ]);
    }

    /**
     * Pembelian demo: saldo awal utang, faktur kredit PKP dengan ongkir, faktur supplier non-PKP, pembayaran sebagian, retur, draft.
     */
    private function seedPurchases(User $owner): void
    {
        $supplier = fn (string $code): int => (int) Supplier::query()->where('code', $code)->value('id');
        $product = fn (string $sku): Product => Product::query()->where('sku', $sku)->firstOrFail();
        $unit = fn (string $code): int => (int) Unit::query()->where('code', $code)->value('id');
        $rate = fn (string $code): int => (int) TaxRate::query()->where('code', $code)->value('id');
        $today = app(PeriodService::class)->today();
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();
        $main = (int) Warehouse::query()->orderBy('id')->value('id');
        $mandiri = (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1201'))->value('id');
        $branch = (int) Warehouse::query()->whereKey($main)->value('branch_id');
        $save = app(SavePurchaseInvoiceAction::class);
        $post = app(PostPurchaseInvoiceAction::class);

        $credit = $post->execute($owner, $save->execute($owner, [
            'kind' => 'credit',
            'date' => $day(10),
            'supplier_id' => $supplier('S-0001'),
            'warehouse_id' => $main,
            'reference' => 'TM/INV/2026/0412',
            'vat_rate_id' => $rate('PPN12'),
            'tax_invoice_number' => '010.000-26.00004412',
            'tax_invoice_date' => $day(10),
            'additional_cost' => '25000',
            'lines' => [
                ['product_id' => $product('MNY-1L')->id, 'unit_id' => $unit('BOX'), 'quantity' => '5', 'unit_price' => '192000'],
                ['product_id' => $product('BRS-5KG')->id, 'unit_id' => $unit('PCS'), 'quantity' => '20', 'unit_price' => '70500', 'discount_percent' => '2'],
            ],
        ]));

        $post->execute($owner, $save->execute($owner, [
            'kind' => 'credit',
            'date' => $day(10),
            'supplier_id' => $supplier('S-0002'),
            'warehouse_id' => $main,
            'reference' => 'Nota UD-0131',
            'lines' => [['product_id' => $product('AIR-600')->id, 'unit_id' => $unit('BOX'), 'quantity' => '10', 'unit_price' => '68000']],
        ]));

        $payment = app(SaveSupplierPaymentAction::class)->execute($owner, [
            'date' => $day(11),
            'branch_id' => $branch,
            'supplier_id' => $supplier('S-0001'),
            'cash_bank_account_id' => $mandiri,
            'amount' => '1500000',
            'reference' => 'Transfer Mandiri',
            'allocations' => [['purchase_invoice_id' => $credit->id, 'amount' => '1500000']],
        ]);
        app(PostSupplierPaymentAction::class)->execute($owner, $payment);

        $return = app(SavePurchaseReturnAction::class)->execute($owner, [
            'purchase_invoice_id' => $credit->id,
            'date' => $day(11),
            'notes' => 'Kemasan penyok',
            'lines' => [['purchase_invoice_line_id' => $credit->lines()->orderBy('line_no')->value('id'), 'quantity' => '1']],
        ]);
        app(PostPurchaseReturnAction::class)->execute($owner, $return);

        $save->execute($owner, [
            'kind' => 'credit',
            'date' => $day(12),
            'supplier_id' => $supplier('S-0001'),
            'warehouse_id' => $main,
            'vat_rate_id' => $rate('PPN12'),
            'notes' => 'Menunggu faktur pajak supplier',
            'lines' => [['product_id' => $product('BRS-5KG')->id, 'unit_id' => $unit('BOX'), 'quantity' => '10', 'unit_price' => '282000']],
        ]);
    }

    private function seedJournals(User $owner, Branch $bandung): void
    {
        $account = fn (string $code): int => (int) Account::query()->where('code', $code)->value('id');
        $pusat = (int) Branch::query()->where('code', 'PST')->value('id');
        $today = app(PeriodService::class)->today();
        // Tanggal di bulan berjalan yang tidak melewati hari ini.
        $day = fn (int $day): string => min($today->startOfMonth()->addDays($day - 1), $today)->toDateString();

        app(SaveOpeningBalancesAction::class)->execute($owner, [
            'branch_id' => $pusat,
            'date' => FiscalYear::query()->orderBy('starts_on')->value('starts_on')->toDateString(),
            'lines' => [
                ['account_id' => $account('1-1101'), 'debit' => '15000000', 'credit' => null],
                ['account_id' => $account('1-1201'), 'debit' => '85000000', 'credit' => null],
                ['account_id' => $account('1-2100'), 'debit' => '24000000', 'credit' => null],
                ['account_id' => $account('2-1800'), 'debit' => null, 'credit' => '9000000'],
                ['account_id' => $account('3-1000'), 'debit' => null, 'credit' => '100000000'],
            ],
        ]);

        $journals = [
            [$pusat, 1, 'Bayar sewa toko bulan ini', [['6-2000', '4500000', null], ['1-1201', null, '4500000']], true],
            [$pusat, 2, 'Setor kas besar ke bank', [['1-1201', '5000000', null], ['1-1101', null, '5000000']], true],
            [$bandung->id, 3, 'Modal kerja cabang Bandung', [['1-1101', '10000000', null], ['3-1000', null, '10000000']], true],
            [$bandung->id, 4, 'Bayar listrik & internet cabang', [['6-3000', '1250000', null], ['1-1101', null, '1250000']], true],
            [$pusat, 5, 'Gaji karyawan (menunggu persetujuan)', [['6-1000', '12000000', null], ['1-1201', null, '12000000']], false],
        ];

        foreach ($journals as [$branchId, $date, $description, $lines, $post]) {
            $journal = app(CreateManualJournalAction::class)->execute($owner, [
                'date' => $day($date),
                'branch_id' => $branchId,
                'description' => $description,
                'lines' => array_map(fn (array $line): array => [
                    'account_id' => $account($line[0]),
                    'debit' => $line[1],
                    'credit' => $line[2],
                ], $lines),
            ]);

            if ($post) {
                app(PostJournalAction::class)->execute($owner, $journal);
            }
        }
    }

    /**
     * Mutasi bank demo (PRD 10.2): transaksi rekening Mandiri bulan ini (sebagian bergeser 1 hari) ditambah biaya admin & bunga
     * yang belum dicatat, lalu satu impor pelanggan yang masih pratinjau dengan satu baris salah (PRD 10.1).
     */
    private function seedBankAndImports(User $owner): void
    {
        $disk = Storage::disk(config('import.disk'));
        $companyId = app(CurrentCompany::class)->id();
        $mandiri = CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1201'))->sole();
        $today = app(PeriodService::class)->today();
        $start = $today->startOfMonth();

        $lines = app(BankMatcher::class)->candidateQuery($mandiri->account_id)
            ->whereBetween('journal_lines.date', [$start->toDateString(), $today->toDateString()])
            ->orderBy('journal_lines.date')
            ->orderBy('journal_lines.id')
            ->with('journal')
            ->get();

        $balance = app(ReconciliationService::class)->bookBalance($mandiri->account_id, $start->subDay());
        $rows = [];
        $format = fn (Money $amount): string => str_replace('.', ',', $amount->toDecimalString());

        foreach ($lines as $index => $line) {
            $in = $line->debit;
            $out = $line->credit;
            $balance = $balance->plus($in)->minus($out);
            $date = $index % 2 === 1 ? min($line->date->addDay(), $today) : $line->date;
            $rows[] = [$date->format('d/m/Y'), mb_strtoupper(mb_substr((string) ($line->journal?->description ?? 'TRANSFER'), 0, 40)), $in->isZero() ? '' : $format($in), $out->isZero() ? '' : $format($out), $format($balance)];
        }

        foreach ([['BIAYA ADM BULANAN', null, '15000'], ['BUNGA JASA GIRO', '42500', null]] as [$description, $in, $out]) {
            $balance = $balance->plus($in ?? '0')->minus($out ?? '0');
            $rows[] = [$today->format('d/m/Y'), $description, $in === null ? '' : $format(Money::of($in)), $out === null ? '' : $format(Money::of($out)), $format($balance)];
        }

        $csv = "Tanggal;Keterangan;Masuk;Keluar;Saldo\n".implode("\n", array_map(fn (array $row): string => implode(';', $row), $rows))."\n";
        $path = "imports/{$companyId}/bank/demo-mutasi-mandiri.csv";
        $disk->put($path, $csv);

        $profileId = (int) BankImportProfile::query()->where('name', 'Format umum LumbungOS')->value('id');
        app(ImportBankStatementAction::class)->execute($owner, $mandiri->id, $profileId, $path, 'mutasi-mandiri-'.$today->format('Y-m').'.csv');

        $customers = "kode,nama,telepon,termin_hari\nPLG-IMP-01,Toko Sinar Jaya,0812000111,30\nPLG-IMP-02,,0812000222,14\n";
        $customerPath = "imports/{$companyId}/demo-pelanggan.csv";
        $disk->put($customerPath, $customers);
        app(UploadImportAction::class)->execute($owner, ImportType::Customers, $customerPath, 'pelanggan-baru.csv');
    }
}
