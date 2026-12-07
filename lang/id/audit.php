<?php

declare(strict_types=1);

return [

    'label' => 'Log Audit',
    'plural' => 'Log Audit',
    'help' => 'Catatan semua perubahan data: siapa, kapan, dan nilai sebelum/sesudah. Log tidak bisa diubah atau dihapus.',
    'empty' => 'Belum ada aktivitas',
    'system' => 'Sistem',
    'yes' => 'Ya',
    'no' => 'Tidak',

    'fields' => [
        'time' => 'Waktu',
        'user' => 'User',
        'event' => 'Aktivitas',
        'module' => 'Modul',
        'subject' => 'Data',
        'description' => 'Keterangan',
        'properties' => 'Info tambahan',
        'changes' => 'Perubahan',
        'changed' => 'Kolom berubah',
        'attribute' => 'Kolom',
        'old' => 'Sebelum',
        'new' => 'Sesudah',
    ],

    'filters' => [
        'from' => 'Dari tanggal',
        'until' => 'Sampai tanggal',
    ],

    'events' => [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
        'posted' => 'Diposting',
        'voided' => 'Di-void',
        'closed' => 'Ditutup',
        'reopened' => 'Dibuka kembali',
        'note' => 'Catatan',
    ],

    'modules' => [
        'accounting' => 'Akuntansi',
        'cashbank' => 'Kas & Bank',
        'inventory' => 'Persediaan',
        'period' => 'Periode',
        'purchasing' => 'Pembelian',
        'sales' => 'Penjualan',
        'tax' => 'Pajak',
        'tenancy' => 'Perusahaan & User',
    ],

    'subjects' => [
        'Account' => 'Akun',
        'AccountMapping' => 'Mapping akun',
        'DocumentNumberFormat' => 'Format penomoran',
        'Journal' => 'Jurnal',
        'CashBankAccount' => 'Rekening kas/bank',
        'CashTransaction' => 'Transaksi kas',
        'CashIn' => 'Kas masuk',
        'CashOut' => 'Kas keluar',
        'CashTransfer' => 'Transfer kas',
        'Product' => 'Produk',
        'ProductCategory' => 'Kategori produk',
        'Unit' => 'Satuan',
        'StockAdjustment' => 'Penyesuaian stok',
        'StockTransfer' => 'Transfer stok',
        'StockOpname' => 'Stok opname',
        'InventoryRecalculation' => 'Hitung ulang biaya',
        'FiscalYear' => 'Tahun buku',
        'Period' => 'Periode',
        'Supplier' => 'Supplier',
        'PurchaseInvoice' => 'Faktur pembelian',
        'PurchaseReturn' => 'Retur pembelian',
        'SupplierPayment' => 'Pembayaran supplier',
        'Customer' => 'Pelanggan',
        'Payment' => 'Penerimaan',
        'PaymentAllocation' => 'Alokasi pelunasan',
        'SalesInvoice' => 'Faktur penjualan',
        'SalesReturn' => 'Retur penjualan',
        'TaxRate' => 'Tarif pajak',
        'Company' => 'Perusahaan',
        'Branch' => 'Cabang',
        'Warehouse' => 'Gudang',
        'CompanySetting' => 'Pengaturan',
        'CompanyMember' => 'Anggota',
    ],

];
