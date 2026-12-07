<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Actions\PostCashTransactionAction;
use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\ReconciliationService;
use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Domain\Inventory\Actions\PostStockTransferAction;
use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\PostPurchaseReturnAction;
use App\Domain\Purchasing\Actions\PostSupplierPaymentAction;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Actions\PostReceiptAction;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Actions\PostSalesReturnAction;
use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Actions\SaveSalesReturnAction;
use App\Domain\Sales\Actions\VoidSalesDocumentAction;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Riwayat transaksi demo beberapa bulan penuh (Fase 12, D-108), dibuat lewat Action yang sama dengan UI sehingga
 * jurnal, stok, dan biaya rata-rata konsisten. Angka acak memakai benih tetap sehingga hasilnya selalu sama.
 *
 * Pola per bulan: isi ulang stok (pembelian) & distribusi ke gudang Bandung/Grosir tanggal 1 dan 15, penjualan tunai
 * eceran Pusat & Bandung (kasir), penjualan kredit grosir, penerimaan & pembayaran sesuai jatuh tempo, beban rutin
 * (sewa, gaji, listrik, transportasi), dan setoran kas ke bank. Beberapa bulan berisi retur, penyesuaian, dan void.
 */
final class DemoHistory
{
    private const SEED = 20261207;

    /** Produk yang tidak dibeli lagi di dua bulan terakhir riwayat agar dasbor menampilkan stok di bawah minimum. */
    private const LEFT_LOW = ['GRM-500', 'SRP-650', 'PBK-425'];

    /** Pelanggan yang dilayani cabang Bandung. */
    private const BANDUNG_CUSTOMERS = ['C-0006', 'C-0007', 'C-0009'];

    /** @var array<string, array<string, float>> stok lokal per gudang → sku → qty satuan dasar */
    private array $stock = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, array<string, mixed>> */
    private array $catalog = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $warehouses = [];

    /** @var array<string, int> */
    private array $branches = [];

    /** @var array<string, int> */
    private array $cash = [];

    /** @var array<string, int> */
    private array $accounts = [];

    private int $vat;

    private int $pph23;

    private int $taxInvoiceSeq = 100;

    private int $umum = 0;

    /** @var list<Customer> */
    private array $creditCustomers = [];

    /** @var array<string, list<SalesInvoice>> retur penjualan terjadwal per tanggal */
    private array $pendingReturns = [];

    private bool $voided = false;

    private bool $skipLow = false;

    private int $purchaseTaxInvoiceSeq = 4000;

    public function __construct(
        private readonly User $owner,
        private readonly User $cashier,
    ) {}

    /**
     * @param  list<CarbonImmutable>  $months  awal bulan, urut naik
     */
    public function run(array $months): void
    {
        if ($months === []) {
            return;
        }

        mt_srand(self::SEED);
        $this->load();

        $this->umum = (int) Customer::query()->where('code', 'UMUM')->value('id');
        $this->creditCustomers = Customer::query()->whereNotIn('code', ['UMUM', 'C-0002'])->orderBy('code')->get()->all();

        // Kredit modal kerja dari bank (aktivitas pendanaan di Arus Kas), bunga dibayar tiap bulan.
        app(PostCashTransactionAction::class)->execute($this->owner, app(SaveCashTransactionAction::class)->execute($this->owner, CashTransactionType::In, [
            'date' => $months[0]->toDateString(),
            'branch_id' => $this->branches['PST'],
            'cash_bank_account_id' => $this->cash['1-1201'],
            'counterparty' => 'Bank Mandiri',
            'reference' => 'KMK-2026-0071',
            'lines' => [['account_id' => $this->accounts['2-2100'], 'description' => 'Pencairan kredit modal kerja', 'amount' => '100000000']],
        ]));

        // Modal kerja awal cabang Bandung (transfer antar cabang).
        app(PostCashTransactionAction::class)->execute($this->owner, app(SaveCashTransactionAction::class)->execute($this->owner, CashTransactionType::Transfer, [
            'date' => $months[0]->toDateString(),
            'branch_id' => $this->branches['PST'],
            'cash_bank_account_id' => $this->cash['1-1201'],
            'to_branch_id' => $this->branches['BDG'],
            'to_cash_bank_account_id' => $this->cash['1-1202'],
            'amount' => '15000000',
            'notes' => 'Modal kerja awal cabang Bandung',
        ]));

        // Diproses berurutan per hari agar tidak ada transaksi stok mundur (yang memicu hitung ulang biaya).
        foreach ($months as $index => $month) {
            $last = $index === count($months) - 1;
            $this->skipLow = $index >= count($months) - 2;

            for ($day = 1; $day <= 28; $day++) {
                $this->day($month->day($day), $index, $last);
            }

            $this->cashOut($month->endOfMonth()->startOfDay(), 'PST', '1-1201', 'Bank Mandiri', [
                ['6-6000', 'Biaya administrasi bulanan', 15000],
                ['7-2000', 'Bunga kredit modal kerja', 850000],
            ]);
        }
    }

    private function load(): void
    {
        foreach (DemoCatalog::products() as $row) {
            $this->catalog[$row['sku']] = $row;
        }

        $this->products = Product::query()->get()->keyBy('sku')->all();
        $this->units = Unit::query()->pluck('id', 'code')->map(fn ($id): int => (int) $id)->all();
        $this->warehouses = Warehouse::query()->pluck('id', 'code')->map(fn ($id): int => (int) $id)->all();
        $this->branches = Branch::query()->pluck('id', 'code')->map(fn ($id): int => (int) $id)->all();
        $this->accounts = Account::query()->pluck('id', 'code')->map(fn ($id): int => (int) $id)->all();
        $this->vat = (int) TaxRate::query()->where('code', 'PPN12')->value('id');
        $this->pph23 = (int) TaxRate::query()->where('code', 'PPH23-2')->value('id');

        foreach (['1-1101', '1-1103', '1-1201', '1-1202'] as $code) {
            $this->cash[$code] = (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', $code))->value('id');
        }

        foreach ($this->stockProducts() as $sku => $row) {
            $this->stock['UTAMA'][$sku] = self::openingQuantity($row);
            $this->stock['BDG-01'][$sku] = 0;
            $this->stock['PST-02'][$sku] = 0;
        }
    }

    /**
     * Saldo awal stok gudang utama (dipakai DemoSeeder untuk penyesuaian saldo awal).
     *
     * @param  array<string, mixed>  $row
     */
    public static function openingQuantity(array $row): int
    {
        return self::roundToBox((int) $row['min'] * 3, $row);
    }

    // ---------------------------------------------------------------- persediaan

    /**
     * Isi ulang gudang utama dari supplier, lalu kirim ke gudang Bandung & Grosir hingga target.
     */
    private function restock(CarbonImmutable $purchaseDate, CarbonImmutable $transferDate, bool $final, bool $skipLow): void
    {
        $transfers = ['BDG-01' => [], 'PST-02' => []];

        // Distribusi ke gudang cabang/grosir tetap jalan; hanya pembelian produk LEFT_LOW yang dihentikan.
        foreach ($this->stockProducts() as $sku => $row) {
            foreach (array_keys($transfers) as $warehouse) {
                $need = $this->target($warehouse, $row) - $this->stock[$warehouse][$sku];

                if ($need > 0) {
                    $transfers[$warehouse][$sku] = self::roundToBox($need, $row);
                }
            }
        }

        $orders = [];

        foreach ($this->stockProducts() as $sku => $row) {
            if ($skipLow && in_array($sku, self::LEFT_LOW, true)) {
                continue;
            }

            $outgoing = ($transfers['BDG-01'][$sku] ?? 0) + ($transfers['PST-02'][$sku] ?? 0);
            // Isi ulang terakhir menyiapkan stok untuk transaksi bulan berjalan.
            $need = $this->target('UTAMA', $row) * ($final ? 2 : 1) + $outgoing - $this->stock['UTAMA'][$sku];

            if ($need > 0) {
                $orders[DemoCatalog::CATEGORIES[$row['category']]][$sku] = self::roundToBox($need, $row);
            }
        }

        foreach ($orders as $supplierCode => $lines) {
            $this->purchase($supplierCode, $purchaseDate, $lines);
        }

        foreach ($transfers as $warehouse => $lines) {
            if ($lines !== []) {
                $this->transfer($warehouse, $transferDate, $lines);
            }
        }
    }

    /**
     * @param  array<string, int>  $lines  sku → qty satuan dasar
     */
    private function purchase(string $supplierCode, CarbonImmutable $date, array $lines): void
    {
        $supplier = Supplier::query()->where('code', $supplierCode)->sole();
        $payload = [];

        foreach ($lines as $sku => $quantity) {
            $row = $this->catalog[$sku];
            [$unit, $unitQuantity, $ratio] = $this->purchaseUnit($quantity, $row);
            // Harga beli bergerak ±4% agar biaya rata-rata berubah dari waktu ke waktu.
            $price = (int) round($row['cost'] * $ratio * (1 + mt_rand(-40, 40) / 1000), -1);

            $payload[] = ['product_id' => $this->products[$sku]->id, 'unit_id' => $unit, 'quantity' => (string) $unitQuantity, 'unit_price' => (string) $price];
            $this->stock['UTAMA'][$sku] += $quantity;
        }

        $data = [
            'kind' => 'credit',
            'date' => $date->toDateString(),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouses['UTAMA'],
            'reference' => sprintf('%s/%s/%03d', $supplier->code, $date->format('ym'), mt_rand(100, 999)),
            'lines' => $payload,
        ];

        if ($supplier->is_pkp) {
            $this->purchaseTaxInvoiceSeq++;
            $data += [
                'vat_rate_id' => $this->vat,
                'tax_invoice_number' => sprintf('010.000-%s.0000%04d', $date->format('y'), $this->purchaseTaxInvoiceSeq),
                'tax_invoice_date' => $date->toDateString(),
            ];
        }

        app(PostPurchaseInvoiceAction::class)->execute($this->owner, app(SavePurchaseInvoiceAction::class)->execute($this->owner, $data));
    }

    /**
     * @param  array<string, int>  $lines
     */
    private function transfer(string $warehouse, CarbonImmutable $date, array $lines): void
    {
        $payload = [];

        foreach ($lines as $sku => $quantity) {
            $quantity = min($quantity, (int) $this->stock['UTAMA'][$sku]);

            if ($quantity <= 0) {
                continue;
            }

            $payload[] = ['product_id' => $this->products[$sku]->id, 'unit_id' => $this->units['PCS'], 'quantity' => (string) $quantity];
            $this->stock['UTAMA'][$sku] -= $quantity;
            $this->stock[$warehouse][$sku] += $quantity;
        }

        if ($payload === []) {
            return;
        }

        $transfer = app(SaveStockTransferAction::class)->execute($this->owner, [
            'date' => $date->toDateString(),
            'warehouse_id' => $this->warehouses['UTAMA'],
            'to_warehouse_id' => $this->warehouses[$warehouse],
            'notes' => $warehouse === 'BDG-01' ? 'Kirim stok ke cabang Bandung' : 'Isi ulang gudang grosir',
            'lines' => $payload,
        ]);
        app(PostStockTransferAction::class)->execute($this->owner, $transfer);
    }

    private function damagedStock(CarbonImmutable $date): void
    {
        $lines = [];

        foreach (['RTI-TWR', 'MNY-1L', 'SCP-800'] as $sku) {
            $quantity = min(mt_rand(2, 5), (int) $this->stock['UTAMA'][$sku]);

            if ($quantity > 0) {
                $lines[] = ['product_id' => $this->products[$sku]->id, 'unit_id' => $this->units['PCS'], 'direction' => 'out', 'quantity' => (string) $quantity, 'notes' => 'Rusak/kedaluwarsa'];
                $this->stock['UTAMA'][$sku] -= $quantity;
            }
        }

        $adjustment = app(SaveStockAdjustmentAction::class)->execute($this->owner, [
            'date' => $date->toDateString(),
            'warehouse_id' => $this->warehouses['UTAMA'],
            'notes' => 'Barang rusak & kedaluwarsa',
            'lines' => $lines,
        ]);
        app(PostStockAdjustmentAction::class)->execute($this->owner, $adjustment);
    }

    private function purchaseReturn(CarbonImmutable $date): void
    {
        $invoice = PurchaseInvoice::query()
            ->where('supplier_id', Supplier::query()->where('code', 'S-0003')->value('id'))
            ->where('date', '<', $date->toDateString())
            ->where('status', 'posted')
            ->latest('date')
            ->with('lines')
            ->first();

        $line = $invoice?->lines->first();

        if ($line === null) {
            return;
        }

        $return = app(SavePurchaseReturnAction::class)->execute($this->owner, [
            'purchase_invoice_id' => $invoice->id,
            'date' => $date->toDateString(),
            'notes' => 'Kemasan rusak dari pabrik',
            'lines' => [['purchase_invoice_line_id' => $line->id, 'quantity' => '1']],
        ]);
        app(PostPurchaseReturnAction::class)->execute($this->owner, $return);

        $sku = $this->skuOf((int) $line->product_id);
        $this->stock['UTAMA'][$sku] -= (float) $line->base_quantity / (float) $line->quantity;
    }

    // ---------------------------------------------------------------- penjualan

    /**
     * Semua kejadian satu hari, urut: isi ulang stok, beban, penjualan, lalu penerimaan/pembayaran & setoran.
     */
    private function day(CarbonImmutable $date, int $index, bool $last): void
    {
        $day = $date->day;
        $label = $date->locale('id')->translatedFormat('F Y');

        match ($day) {
            1, 15 => $this->restock($date, $date, false, $this->skipLow),
            default => null,
        };

        match ($day) {
            1 => [
                $this->cashOut($date, 'PST', '1-1201', 'Pemilik Ruko Merdeka', [['6-2000', 'Sewa toko '.$label, 3500000]]),
                $this->cashOut($date, 'BDG', '1-1202', 'Pemilik Ruko Asia Afrika', [['6-2000', 'Sewa ruko '.$label, 2000000]]),
            ],
            5 => [
                $this->cashOut($date, 'PST', '1-1101', 'PLN & Telkom', [['6-3000', 'Listrik toko', mt_rand(80, 95) * 10000], ['6-3000', 'Internet', 350000]]),
                $this->cashOut($date, 'BDG', '1-1103', 'PLN', [['6-3000', 'Listrik cabang', mt_rand(40, 50) * 10000]]),
            ],
            16 => $this->cashOut($date, 'PST', '1-1101', 'Ekspedisi Lancar', [['6-4000', 'Ongkos kirim grosir', mt_rand(30, 60) * 10000]]),
            25 => [
                $this->cashOut($date, 'PST', '1-1201', 'Karyawan Pusat', [['6-1000', 'Gaji karyawan Pusat '.$label, 5500000]]),
                $this->cashOut($date, 'BDG', '1-1202', 'Karyawan Bandung', [['6-1000', 'Gaji karyawan Bandung '.$label, 2500000]]),
            ],
            default => null,
        };

        if ($day >= 2 && $day <= 27) {
            $this->sales($date, $index);
        }

        if (isset($this->pendingReturns[$date->toDateString()])) {
            foreach ($this->pendingReturns[$date->toDateString()] as $invoice) {
                $this->salesReturn($invoice, $date);
            }
        }

        if ($index === 1 && $day === 20) {
            $this->damagedStock($date);
        }

        if ($index === 3 && $day === 18) {
            $this->purchaseReturn($date);
        }

        if ($index === 3 && $day === 21) {
            $this->damagedStock($date);
        }

        if ($day === 12 || $day === 27) {
            $this->settle($date);
        }

        if ($day === 28) {
            $this->depositCash($date);

            if ($last) {
                $this->restock($date, $date, true, true);
            }
        }
    }

    private function sales(CarbonImmutable $date, int $index): void
    {
        $day = $date->day;

        // Eceran Pusat (Kas Besar) hampir setiap hari.
        if ($day % 2 === 0 || mt_rand(0, 2) === 0) {
            $invoice = $this->cashSale($this->owner, $date, $this->umum, 'UTAMA', '1-1101', mt_rand(4, 8));

            // Contoh void (bulan ke-3): faktur tunai salah input dibatalkan pada hari yang sama.
            if (! $this->voided && $index === 2 && $day >= 10 && $invoice !== null) {
                app(VoidSalesDocumentAction::class)->execute($this->owner, $invoice, 'Salah input pelanggan, transaksi dicatat ulang.');
                $this->restoreStock('UTAMA', $invoice);
                $this->voided = true;
            }
        }

        // Eceran Bandung oleh kasir.
        if ($day % 3 !== 1) {
            $this->cashSale($this->cashier, $date, $this->umum, 'BDG-01', '1-1103', mt_rand(2, 5));
        }

        // Grosir kredit hampir setiap hari kerja.
        if ($day % 3 !== 2) {
            $customer = $this->creditCustomers[mt_rand(0, count($this->creditCustomers) - 1)];
            $invoice = $this->creditSale($date, $customer);

            if ($invoice !== null && $index === 1 && $day === 9) {
                $this->pendingReturns[$date->addDays(5)->toDateString()][] = $invoice;
            }
        }
    }

    private function cashSale(User $actor, CarbonImmutable $date, int $customerId, string $warehouse, string $cash, int $lineCount): ?SalesInvoice
    {
        $lines = [];

        foreach ($this->pickProducts($warehouse, $lineCount) as $sku) {
            $row = $this->catalog[$sku];
            $quantity = min((int) $this->stock[$warehouse][$sku], mt_rand(1, max(2, intdiv((int) $row['min'], 4))));

            if ($quantity <= 0) {
                continue;
            }

            $lines[] = ['product_id' => $this->products[$sku]->id, 'unit_id' => $this->units['PCS'], 'quantity' => (string) $quantity, 'unit_price' => (string) $row['price']];
            $this->stock[$warehouse][$sku] -= $quantity;
        }

        if ($lines === []) {
            return null;
        }

        $save = app(SaveSalesInvoiceAction::class);

        return app(PostSalesInvoiceAction::class)->execute($actor, $save->execute($actor, [
            'kind' => 'cash',
            'date' => $date->toDateString(),
            'customer_id' => $customerId,
            'warehouse_id' => $this->warehouses[$warehouse],
            'cash_bank_account_id' => $this->cash[$cash],
            'vat_rate_id' => $this->vat,
            'lines' => $lines,
        ]));
    }

    private function creditSale(CarbonImmutable $date, Customer $customer): ?SalesInvoice
    {
        $branch = in_array($customer->code, self::BANDUNG_CUSTOMERS, true) ? 'BDG' : 'PST';
        $warehouse = $branch === 'BDG' ? 'BDG-01' : 'PST-02';
        $lines = [];

        foreach ($this->pickProducts($warehouse, mt_rand(3, 6)) as $sku) {
            $row = $this->catalog[$sku];
            $box = (int) ($row['box'] ?? 1);
            $boxes = min(intdiv((int) $this->stock[$warehouse][$sku], $box), mt_rand(1, $branch === 'BDG' ? 3 : 6));

            if ($boxes <= 0) {
                continue;
            }

            $lines[] = [
                'product_id' => $this->products[$sku]->id,
                'unit_id' => $row['box'] === null ? $this->units['PCS'] : $this->units['BOX'],
                'quantity' => (string) $boxes,
                'unit_price' => (string) ($row['price'] * $box),
                'discount_percent' => $row['box'] === null ? '0' : '2',
            ];
            $this->stock[$warehouse][$sku] -= $boxes * $box;
        }

        $withholding = false;

        if ($customer->is_pkp && mt_rand(0, 2) === 0) {
            $service = mt_rand(0, 1) === 0 ? 'JS-ANTAR' : 'JS-BONGKAR';
            $lines[] = ['product_id' => $this->products[$service]->id, 'unit_id' => $this->units['JAM'], 'quantity' => (string) mt_rand(2, 6), 'unit_price' => (string) $this->catalog[$service]['price']];
            $withholding = true;
        }

        if ($lines === []) {
            return null;
        }

        $data = [
            'kind' => 'credit',
            'date' => $date->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $this->warehouses[$warehouse],
            'vat_rate_id' => $this->vat,
            'lines' => $lines,
        ];

        if ($customer->is_pkp) {
            $this->taxInvoiceSeq++;
            $data += [
                'tax_invoice_number' => sprintf('010.000-%s.00000%03d', $date->format('y'), $this->taxInvoiceSeq),
                'tax_invoice_date' => $date->toDateString(),
            ];
        }

        if ($withholding) {
            $data['withholding_rate_id'] = $this->pph23;
        }

        return app(PostSalesInvoiceAction::class)->execute($this->owner, app(SaveSalesInvoiceAction::class)->execute($this->owner, $data));
    }

    private function salesReturn(SalesInvoice $invoice, CarbonImmutable $date): void
    {
        $line = $invoice->lines()->orderBy('line_no')->with('product')->first();

        if ($line === null || $line->product->type !== ProductType::Stock) {
            return;
        }

        $return = app(SaveSalesReturnAction::class)->execute($this->owner, [
            'sales_invoice_id' => $invoice->id,
            'date' => $date->toDateString(),
            'notes' => 'Kemasan penyok saat pengiriman',
            'lines' => [['sales_invoice_line_id' => $line->id, 'quantity' => '1']],
        ]);
        app(PostSalesReturnAction::class)->execute($this->owner, $return);

        $warehouse = array_search((int) $invoice->warehouse_id, $this->warehouses, true);
        $this->stock[$warehouse][$line->product->sku] += (float) $line->base_quantity / (float) $line->quantity;
    }

    private function restoreStock(string $warehouse, SalesInvoice $invoice): void
    {
        foreach ($invoice->lines()->with('product')->get() as $line) {
            $this->stock[$warehouse][$line->product->sku] += (float) $line->base_quantity;
        }
    }

    // ---------------------------------------------------------------- kas, piutang, utang

    /**
     * Penerimaan & pembayaran untuk faktur yang jatuh tempo sampai tanggal ini. Sebagian pelanggan terlambat
     * (dibayar di putaran berikutnya) dan satu pelanggan membayar sebagian, agar umur piutang terisi.
     */
    private function settle(CarbonImmutable $date): void
    {
        $invoices = SalesInvoice::query()
            ->where('status', 'posted')
            ->whereIn('kind', ['credit', 'opening'])
            ->where('amount_due', '>', 0)
            ->where('due_date', '<=', $date->toDateString())
            ->with('customer')
            ->orderBy('due_date')
            ->get();

        foreach ($invoices as $invoice) {
            if (mt_rand(1, 100) <= 15) {
                continue;
            }

            $branch = in_array($invoice->customer->code, self::BANDUNG_CUSTOMERS, true) ? 'BDG' : 'PST';
            $amount = $invoice->customer->code === 'C-0003' && mt_rand(0, 1) === 0
                ? $invoice->amount_due->dividedBy('2')->roundToWholeRupiah()
                : $invoice->amount_due;

            $receipt = app(SaveReceiptAction::class)->execute($this->owner, [
                'date' => $date->toDateString(),
                'branch_id' => $this->branches[$branch],
                'customer_id' => $invoice->customer_id,
                'cash_bank_account_id' => $this->cash[$branch === 'BDG' ? '1-1202' : '1-1201'],
                'amount' => $amount->toDecimalString(),
                'reference' => 'Transfer '.$invoice->number,
                'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => $amount->toDecimalString()]],
            ]);
            app(PostReceiptAction::class)->execute($this->owner, $receipt);
        }

        $bills = PurchaseInvoice::query()
            ->where('status', 'posted')
            ->whereIn('kind', ['credit', 'opening'])
            ->where('amount_due', '>', 0)
            ->where('due_date', '<=', $date->toDateString())
            ->orderBy('due_date')
            ->get();

        foreach ($bills as $bill) {
            $payment = app(SaveSupplierPaymentAction::class)->execute($this->owner, [
                'date' => $date->toDateString(),
                'branch_id' => $this->branches['PST'],
                'supplier_id' => $bill->supplier_id,
                'cash_bank_account_id' => $this->cash['1-1201'],
                'amount' => $bill->amount_due->toDecimalString(),
                'reference' => 'Transfer '.($bill->reference ?? $bill->number),
                'allocations' => [['purchase_invoice_id' => $bill->id, 'amount' => $bill->amount_due->toDecimalString()]],
            ]);
            app(PostSupplierPaymentAction::class)->execute($this->owner, $payment);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int}>  $lines
     */
    private function cashOut(CarbonImmutable $date, string $branch, string $cash, string $counterparty, array $lines): void
    {
        $save = app(SaveCashTransactionAction::class);

        app(PostCashTransactionAction::class)->execute($this->owner, $save->execute($this->owner, CashTransactionType::Out, [
            'date' => $date->toDateString(),
            'branch_id' => $this->branches[$branch],
            'cash_bank_account_id' => $this->cash[$cash],
            'counterparty' => $counterparty,
            'lines' => array_map(fn (array $line): array => [
                'account_id' => $this->accounts[$line[0]],
                'description' => $line[1],
                'amount' => (string) $line[2],
            ], $lines),
        ]));
    }

    /**
     * Setor kas toko ke bank, sisakan modal kembalian.
     */
    private function depositCash(CarbonImmutable $date): void
    {
        foreach ([['PST', '1-1101', '1-1201', 5000000], ['BDG', '1-1103', '1-1202', 2000000]] as [$branch, $from, $to, $float]) {
            $accountId = (int) CashBankAccount::query()->whereKey($this->cash[$from])->value('account_id');
            $balance = (float) app(ReconciliationService::class)->bookBalance($accountId, $date)->toDecimalString();
            $amount = (int) (floor(($balance - $float) / 100000) * 100000);

            if ($amount <= 0) {
                continue;
            }

            app(PostCashTransactionAction::class)->execute($this->owner, app(SaveCashTransactionAction::class)->execute($this->owner, CashTransactionType::Transfer, [
                'date' => $date->toDateString(),
                'branch_id' => $this->branches[$branch],
                'cash_bank_account_id' => $this->cash[$from],
                'to_cash_bank_account_id' => $this->cash[$to],
                'amount' => (string) $amount,
                'notes' => 'Setor kas ke bank',
            ]));
        }
    }

    // ---------------------------------------------------------------- bantuan

    /**
     * @return array<string, array<string, mixed>>
     */
    private function stockProducts(): array
    {
        return array_filter($this->catalog, fn (array $row): bool => ! ($row['service'] ?? false));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function target(string $warehouse, array $row): int
    {
        $min = (int) $row['min'];

        return match ($warehouse) {
            'UTAMA' => $min * 2,
            'BDG-01' => $row['box'] === null ? $min : max($min, (int) $row['box'] * 2),
            'PST-02' => $row['box'] === null ? $min : (int) $row['box'] * 6,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function roundToBox(int|float $quantity, array $row): int
    {
        $box = (int) ($row['box'] ?? 1);

        return (int) (ceil($quantity / $box) * $box);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: int, 1: int, 2: int} unit_id, qty dalam satuan itu, rasio
     */
    private function purchaseUnit(int $quantity, array $row): array
    {
        $box = $row['box'];

        if ($box !== null && $quantity % (int) $box === 0) {
            return [$this->units['BOX'], intdiv($quantity, (int) $box), (int) $box];
        }

        return [$this->units['PCS'], $quantity, 1];
    }

    /**
     * @return list<string>
     */
    private function pickProducts(string $warehouse, int $count): array
    {
        $available = array_keys(array_filter($this->stock[$warehouse], fn (float|int $quantity): bool => $quantity >= 1));

        if ($available === []) {
            return [];
        }

        $picked = [];

        for ($i = 0; $i < $count; $i++) {
            $picked[$available[mt_rand(0, count($available) - 1)]] = true;
        }

        return array_keys($picked);
    }

    private function skuOf(int $productId): string
    {
        foreach ($this->products as $sku => $product) {
            if ($product->id === $productId) {
                return $sku;
            }
        }

        return '';
    }
}
