<?php

declare(strict_types=1);

return [

    'invoice_kind' => [
        'credit' => 'Kredit',
        'opening' => 'Saldo awal utang',
    ],

    'journal' => [
        'invoice_credit' => 'Faktur pembelian :number · :supplier (no. supplier :reference)',
        'invoice_opening' => 'Saldo awal utang :number · :supplier',
        'return' => 'Retur pembelian :number atas :invoice · :supplier',
        'payment' => 'Pembayaran ke supplier :number · :supplier',
        'deposit' => 'Alokasi uang muka pembelian :source ke :number · :supplier',
    ],

    'invoice' => [
        'label' => 'Faktur Pembelian',
        'plural' => 'Faktur Pembelian',
        'empty' => 'Belum ada faktur pembelian',
        'help' => 'Barang stok menambah persediaan (biaya rata-rata diperbarui); barang non-stok dan jasa dicatat sebagai beban. Pembelian tunai: posting faktur lalu catat pembayaran di hari yang sama.',
        'pay' => 'Bayar',
        'make_return' => 'Buat retur',
    ],

    'opening' => [
        'label' => 'Saldo Awal Utang',
        'plural' => 'Saldo Awal Utang',
        'empty' => 'Belum ada saldo awal utang',
        'help' => 'Satu baris per faktur supplier yang belum lunas saat mulai memakai aplikasi. Jurnal: (D) Saldo Awal Ekuitas, (K) Utang Usaha.',
    ],

    'return' => [
        'label' => 'Retur Pembelian',
        'plural' => 'Retur Pembelian',
        'empty' => 'Belum ada retur pembelian',
        'help' => 'Retur harus merujuk faktur pembelian posted dan hanya untuk barang. Barang stok keluar dengan biaya rata-rata saat ini; selisihnya terhadap nilai beli dicatat ke Selisih Persediaan. Nilai retur mengurangi utang, kelebihannya menjadi uang muka pembelian.',
        'pick_invoice_first' => 'Pilih faktur asal untuk menampilkan barisnya.',
    ],

    'payment' => [
        'label' => 'Pembayaran Supplier',
        'plural' => 'Pembayaran Supplier',
        'empty' => 'Belum ada pembayaran ke supplier',
        'help' => 'Satu pembayaran boleh melunasi beberapa faktur (sebagian atau penuh). Sisa uang yang tidak dialokasikan menjadi uang muka pembelian.',
        'fill_open' => 'Isi faktur terbuka',
        'filled' => ':count faktur terbuka diisi.',
        'no_open' => 'Supplier ini tidak punya faktur terbuka.',
    ],

    'deposit' => [
        'apply' => 'Alokasikan uang muka',
        'apply_heading' => 'Alokasikan uang muka pembelian ke faktur',
        'apply_description' => 'Jurnal: (D) Utang Usaha, (K) Uang Muka Pembelian, pada tanggal alokasi.',
        'applied' => 'Uang muka dialokasikan ke :number.',
        'remaining' => 'Sisa uang muka',
    ],

    'fields' => [
        'supplier' => 'Supplier',
        'reference' => 'No. faktur supplier',
        'withholding_rate' => 'PPh dipotong perusahaan',
        'withholding_rate_help' => 'Hanya baris jasa. PPh dicatat sebagai utang PPh dan mengurangi utang ke supplier.',
        'vat_rate_help' => 'PPN hanya dihitung bila supplier PKP.',
        'supplier_not_pkp' => 'Supplier bukan PKP: faktur tanpa PPN.',
        'vat_capitalized' => 'Perusahaan belum PKP: PPN dimasukkan ke harga pokok/beban.',
        'additional_cost' => 'Biaya tambahan (ongkir)',
        'additional_cost_help' => 'Dari supplier yang sama, tanpa PPN/PPh. Dibagi ke baris sebanding DPP.',
        'payable' => 'Utang',
        'amount_due' => 'Sisa utang',
        'opening_amount' => 'Sisa utang',
        'cost_amount' => 'Nilai pokok',
        'debit_account' => 'Akun',
        'purchased_quantity' => 'Qty beli',
        'debited_to_invoice' => 'Mengurangi utang',
        'debited_to_deposit' => 'Menjadi uang muka',
        'paid_amount' => 'Uang dibayar',
        'allocations' => 'Faktur yang dibayar',
        'allocation_amount' => 'Dibayar',
        'allocated_total' => 'Total dibayar',
        'cash_paid' => 'Kas dibayar',
        'last_purchase_price_help' => 'Harga bawaan = harga beli terakhir × rasio satuan.',
    ],

    'card' => [
        'title' => 'Kartu Utang',
        'pick_supplier' => 'Pilih supplier untuk menampilkan kartu utang.',
        'empty' => 'Tidak ada mutasi utang pada periode ini.',
        'outstanding' => 'Faktur terbuka per tanggal akhir',
    ],

    'aging_report' => [
        'title' => 'Umur Utang',
        'empty' => 'Tidak ada utang terbuka per tanggal ini.',
        'detail' => 'Rincian faktur',
    ],

    'errors' => [
        'date_invalid' => 'Tanggal dokumen tidak valid.',
        'due_date_invalid' => 'Jatuh tempo tidak boleh sebelum tanggal faktur.',
        'kind_invalid' => 'Jenis faktur tidak valid.',
        'branch_invalid' => 'Cabang tidak ditemukan, tidak aktif, atau tidak bisa Anda akses.',
        'supplier_invalid' => 'Supplier tidak ditemukan atau tidak aktif.',
        'cash_account_invalid' => 'Rekening kas/bank tidak valid untuk cabang ini.',
        'product_invalid' => 'Produk tidak ditemukan atau tidak aktif.',
        'unit_invalid' => 'Satuan tidak terdaftar pada produk :product.',
        'quantity_invalid' => 'Jumlah harus lebih dari nol dengan maksimal 4 angka desimal.',
        'price_invalid' => 'Harga tidak valid: tidak boleh negatif, maksimal 2 angka desimal.',
        'discount_invalid' => 'Diskon tidak valid (persen 0–100 atau nominal tidak negatif).',
        'discount_exceeds_amount' => 'Diskon :product melebihi nilai baris.',
        'additional_cost_invalid' => 'Biaya tambahan tidak valid: tidak boleh negatif, maksimal 2 angka desimal.',
        'amount_invalid' => 'Nominal harus lebih dari nol dengan maksimal 2 angka desimal.',
        'tax_rate_invalid' => 'Tarif pajak tidak valid atau tidak berlaku pada tanggal dokumen.',
        'lines_required' => 'Isi minimal satu baris.',
        'not_draft' => 'Dokumen sudah diposting dan tidak bisa diubah.',
        'return_invoice_invalid' => 'Retur harus merujuk faktur pembelian yang sudah diposting.',
        'return_date_invalid' => 'Tanggal retur tidak boleh sebelum tanggal faktur.',
        'return_line_invalid' => 'Baris retur tidak ada di faktur asal.',
        'return_service_invalid' => ':product adalah jasa dan tidak bisa diretur.',
        'return_warehouse_invalid' => 'Gudang retur harus berada di cabang faktur asal.',
        'return_quantity_exceeded' => 'Qty retur :product melebihi sisa yang bisa diretur (:available).',
        'allocation_invoice_invalid' => 'Faktur yang dibayar harus faktur pembelian posted milik supplier yang sama dan tidak boleh ganda.',
        'allocation_invalid' => 'Nominal pembayaran :number tidak valid.',
        'allocation_exceeds_due' => 'Pembayaran :number melebihi sisa utangnya (:due).',
        'allocation_exceeds_amount' => 'Total faktur yang dibayar melebihi uang yang dibayarkan.',
        'allocation_date_invalid' => 'Tanggal pembayaran tidak boleh sebelum tanggal faktur :number.',
        'deposit_date_invalid' => 'Tanggal alokasi tidak boleh sebelum tanggal :source (:date).',
        'deposit_unavailable' => 'Tidak ada sisa uang muka untuk dialokasikan.',
        'deposit_exceeds_remaining' => 'Nominal melebihi sisa uang muka (:remaining).',
    ],

];
