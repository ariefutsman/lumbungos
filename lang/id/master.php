<?php

declare(strict_types=1);

return [

    'unlimited' => 'Tanpa batas',
    'days' => ':count hari',
    'all_branches' => 'Semua cabang',
    'default_account' => 'Akun default perusahaan',

    'product_type' => [
        'stock' => 'Barang stok',
        'non_stock' => 'Barang non-stok',
        'service' => 'Jasa',
    ],

    'cash_bank_type' => [
        'cash' => 'Kas',
        'bank' => 'Bank',
    ],

    'accounts' => [
        'section' => 'Akun override',
        'help' => 'Opsional. Kosongkan agar memakai akun default perusahaan. Urutan pemakaian: produk, lalu kategori, lalu akun default.',
        'sales_account_id' => 'Akun penjualan',
        'inventory_account_id' => 'Akun persediaan',
        'cogs_account_id' => 'Akun HPP',
        'expense_account_id' => 'Akun beban/pembelian',
    ],

    'unit' => [
        'label' => 'satuan',
        'plural' => 'Satuan',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama satuan',
            'is_active' => 'Aktif',
        ],
        'defaults' => [
            'PCS' => 'Pcs',
            'BOX' => 'Kotak',
            'KG' => 'Kilogram',
            'LTR' => 'Liter',
            'UNIT' => 'Unit',
            'JAM' => 'Jam',
        ],
    ],

    'category' => [
        'label' => 'kategori produk',
        'plural' => 'Kategori Produk',
        'fields' => [
            'name' => 'Nama kategori',
            'description' => 'Keterangan',
            'products_count' => 'Jumlah produk',
        ],
    ],

    'product' => [
        'label' => 'produk',
        'plural' => 'Produk',
        'sections' => [
            'general' => 'Data produk',
            'pricing' => 'Harga & pajak',
            'units' => 'Konversi satuan',
        ],
        'fields' => [
            'sku' => 'SKU',
            'name' => 'Nama produk',
            'type' => 'Tipe',
            'category' => 'Kategori',
            'base_unit' => 'Satuan dasar',
            'sale_price' => 'Harga jual',
            'last_purchase_price' => 'Harga beli terakhir',
            'is_vat_applicable' => 'Kena PPN',
            'min_stock' => 'Minimum stok',
            'is_active' => 'Aktif',
            'description' => 'Keterangan',
            'conversions' => 'Satuan lain',
            'unit' => 'Satuan',
            'ratio' => 'Isi (dalam satuan dasar)',
        ],
        'sku_help' => 'Kode unik produk, disimpan dalam huruf kapital.',
        'units_help' => 'Satuan dasar otomatis berasio 1. Contoh: 1 BOX = 12 PCS, isi 12.',
        'min_stock_help' => 'Hanya untuk barang stok. Dipakai untuk peringatan stok di bawah minimum.',
        'last_purchase_price_help' => 'Diperbarui otomatis dari faktur pembelian.',
        'price_help' => 'Harga mengikuti pengaturan pajak perusahaan (termasuk/belum termasuk PPN).',
    ],

    'customer' => [
        'label' => 'pelanggan',
        'plural' => 'Pelanggan',
        'sections' => [
            'general' => 'Data pelanggan',
            'terms' => 'Kredit & pajak',
        ],
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama pelanggan',
            'npwp' => 'NPWP',
            'nik' => 'NIK',
            'address' => 'Alamat',
            'phone' => 'Telepon',
            'email' => 'Email',
            'credit_limit' => 'Batas kredit',
            'payment_term_days' => 'Termin (hari)',
            'is_pkp' => 'PKP',
            'receivable_account' => 'Akun piutang (override)',
            'is_active' => 'Aktif',
            'notes' => 'Catatan',
        ],
        'credit_limit_help' => 'Kosongkan bila tanpa batas kredit.',
        'receivable_help' => 'Opsional. Kosongkan agar memakai akun Piutang Usaha default.',
        'pkp_help' => 'Untuk keperluan faktur pajak. PPN dihitung berdasarkan status PKP perusahaan Anda.',
    ],

    'supplier' => [
        'label' => 'supplier',
        'plural' => 'Supplier',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama supplier',
            'npwp' => 'NPWP',
            'address' => 'Alamat',
            'contact_person' => 'Kontak',
            'phone' => 'Telepon',
            'email' => 'Email',
            'payment_term_days' => 'Termin (hari)',
            'is_pkp' => 'PKP',
            'is_active' => 'Aktif',
            'notes' => 'Catatan',
        ],
        'pkp_help' => 'Supplier PKP memungut PPN; PPN-nya tercatat sebagai PPN Masukan bila perusahaan Anda PKP.',
    ],

    'cash_bank' => [
        'label' => 'rekening kas & bank',
        'plural' => 'Rekening Kas & Bank',
        'sections' => [
            'account' => 'Akun',
            'details' => 'Detail rekening',
        ],
        'fields' => [
            'type' => 'Jenis',
            'name' => 'Nama rekening',
            'account' => 'Akun COA',
            'account_source' => 'Akun COA',
            'parent' => 'Induk akun',
            'code' => 'Kode akun',
            'bank_name' => 'Nama bank',
            'account_number' => 'No. rekening',
            'account_holder' => 'Atas nama',
            'branch' => 'Cabang',
            'notes' => 'Catatan',
            'is_active' => 'Aktif',
        ],
        'sources' => [
            'new' => 'Buat akun baru',
            'existing' => 'Pakai akun kas/bank yang sudah ada',
        ],
        'name_help' => 'Nama akun di bagan akun, mis. "Bank BCA 123".',
        'branch_help' => 'Kosongkan bila dipakai semua cabang.',
        'account_help' => 'Akun COA tidak bisa diganti. Kode dan induk akun diubah di menu Bagan Akun.',
    ],

    'errors' => [
        'code_required' => 'Kode wajib diisi.',
        'code_taken' => 'Kode :code sudah dipakai.',
        'name_required' => 'Nama wajib diisi.',
        'account_invalid' => 'Akun yang dipilih tidak valid. Pilih akun detail aktif dengan tipe yang sesuai.',
        'number_invalid' => 'Angka tidak valid.',
        'quantity_invalid' => 'Jumlah tidak boleh negatif.',
        'ratio_invalid' => 'Isi satuan harus lebih dari 0.',
        'unit_invalid' => 'Satuan tidak valid.',
        'unit_duplicate' => 'Satuan yang sama tidak boleh dipakai dua kali (termasuk satuan dasar).',
        'unit_in_use' => 'Satuan ini sudah dipakai produk. Nonaktifkan saja bila tidak dipakai lagi.',
        'category_invalid' => 'Kategori tidak valid.',
        'category_in_use' => 'Kategori ini masih dipakai produk.',
        'category_name_taken' => 'Kategori :name sudah ada.',
        'product_type_required' => 'Tipe produk wajib dipilih.',
        'cash_bank_type_required' => 'Jenis rekening wajib dipilih.',
        'branch_invalid' => 'Cabang tidak valid.',
        'bank_name_required' => 'Nama bank wajib diisi untuk rekening bank.',
        'cash_bank_account_invalid' => 'Pilih akun kas/bank detail yang aktif.',
        'cash_bank_account_linked' => 'Akun ini sudah punya detail rekening.',
        'customer_in_use' => 'Pelanggan ini sudah dipakai transaksi. Nonaktifkan saja bila tidak dipakai lagi.',
        'supplier_in_use' => 'Supplier ini sudah dipakai transaksi. Nonaktifkan saja bila tidak dipakai lagi.',
        'product_in_use' => 'Produk ini sudah dipakai transaksi atau mutasi stok. Nonaktifkan saja bila tidak dipakai lagi.',
        'cash_bank_in_use' => 'Rekening ini sudah dipakai transaksi. Nonaktifkan akunnya di Bagan Akun bila rekening ditutup.',
    ],

];
