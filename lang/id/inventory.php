<?php

declare(strict_types=1);

return [

    'navigation_group' => 'Persediaan',
    'draft_number' => 'Draft #:id',

    'movement_type' => [
        'opening' => 'Saldo awal',
        'adjustment' => 'Penyesuaian',
        'opname' => 'Stok opname',
        'transfer_in' => 'Transfer masuk',
        'transfer_out' => 'Transfer keluar',
        'sale' => 'Penjualan',
        'sales_return' => 'Retur penjualan',
        'purchase' => 'Pembelian',
        'purchase_return' => 'Retur pembelian',
        'void' => 'Pembalik (void)',
    ],

    'status' => [
        'draft' => 'Draft',
        'posted' => 'Posted',
        'void' => 'Void',
    ],

    'adjustment_kind' => [
        'adjustment' => 'Penyesuaian stok',
        'opening' => 'Saldo awal stok',
    ],

    'direction' => [
        'in' => 'Masuk',
        'out' => 'Keluar',
    ],

    'recalculation_status' => [
        'pending' => 'Menunggu',
        'running' => 'Berjalan',
        'done' => 'Selesai',
        'failed' => 'Gagal',
    ],

    'journal' => [
        'adjustment' => 'Penyesuaian stok :number',
        'opening' => 'Saldo awal stok :number',
        'transfer' => 'Transfer stok antar cabang :number',
        'opname' => 'Selisih stok opname :number',
    ],

    'recalculation' => [
        'journal_description' => 'Koreksi biaya rata-rata :number',
        'done_log' => 'Hitung ulang biaya rata-rata selesai',
        'failed_log' => 'Hitung ulang biaya rata-rata gagal',
    ],

    'fields' => [
        'number' => 'Nomor',
        'date' => 'Tanggal',
        'status' => 'Status',
        'warehouse' => 'Gudang',
        'from_warehouse' => 'Gudang asal',
        'to_warehouse' => 'Gudang tujuan',
        'route' => 'Gudang asal → tujuan',
        'notes' => 'Catatan',
        'lines' => 'Daftar barang',
        'lines_count' => 'Jumlah baris',
        'add_line' => 'Tambah barang',
        'product' => 'Produk',
        'sku' => 'SKU',
        'unit' => 'Satuan',
        'direction' => 'Arah',
        'quantity' => 'Qty',
        'unit_cost' => 'Biaya/satuan',
        'average_cost' => 'Biaya rata-rata',
        'average_short' => 'Rata-rata',
        'line_notes' => 'Keterangan',
        'value' => 'Nilai',
        'total_value' => 'Total nilai',
        'system_quantity' => 'Stok sistem',
        'physical_quantity' => 'Stok fisik',
        'difference' => 'Selisih',
        'journal' => 'Jurnal',
        'no_journal' => 'Tanpa jurnal',
        'posted_at' => 'Diposting pada',
        'posted_by' => 'Diposting oleh',
        'movement_type' => 'Jenis mutasi',
        'qty_in' => 'Masuk',
        'qty_out' => 'Keluar',
        'balance_qty' => 'Saldo qty',
        'balance_value' => 'Saldo nilai',
    ],

    'document' => [
        'saved' => 'Draft tersimpan.',
        'deleted' => 'Draft dihapus.',
        'delete_heading' => 'Hapus draft?',
        'post' => 'Posting',
        'post_heading' => 'Posting dokumen?',
        'post_description' => 'Stok dan jurnal akan dicatat. Dokumen yang sudah diposting tidak bisa diubah atau dihapus.',
        'posted' => 'Dokumen :number diposting.',
    ],

    'adjustment' => [
        'label' => 'penyesuaian stok',
        'plural' => 'Penyesuaian Stok',
        'help' => 'Barang masuk tanpa biaya memakai biaya rata-rata per tanggal dokumen. Barang keluar selalu memakai biaya rata-rata. Lawan jurnal: Selisih Persediaan.',
        'empty' => 'Belum ada penyesuaian stok',
    ],

    'opening' => [
        'label' => 'saldo awal stok',
        'plural' => 'Saldo Awal Stok',
        'help' => 'Stok awal per gudang. Biaya per satuan wajib diisi. Lawan jurnal: Saldo Awal Ekuitas.',
        'empty' => 'Belum ada saldo awal stok',
    ],

    'transfer' => [
        'label' => 'transfer stok',
        'plural' => 'Transfer Stok',
        'help' => 'Barang keluar dari gudang asal dengan biaya rata-rata dan masuk ke gudang tujuan dengan nilai yang sama. Transfer antar cabang dijurnal antar akun persediaan cabang.',
        'empty' => 'Belum ada transfer stok',
    ],

    'opname' => [
        'label' => 'stok opname',
        'plural' => 'Stok Opname',
        'help' => 'Qty dalam satuan dasar produk. Stok sistem dihitung ulang per tanggal opname saat posting; selisih dibukukan dengan biaya rata-rata.',
        'fill_system' => 'Isi stok sistem',
        'draft_note' => 'Stok sistem dan selisih akan dihitung ulang saat posting.',
        'empty' => 'Belum ada stok opname',
    ],

    'balances' => [
        'title' => 'Saldo Stok',
        'below_minimum' => 'Di bawah stok minimum',
        'empty' => 'Belum ada saldo stok',
    ],

    'card' => [
        'title' => 'Kartu Stok',
        'choose' => 'Pilih produk dan gudang untuk menampilkan kartu stok.',
    ],

    'settings' => [
        'title' => 'Pengaturan Persediaan',
        'allow_negative_stock' => 'Izinkan stok minus',
        'allow_negative_stock_help' => 'Bila aktif, barang boleh keluar melebihi stok dengan biaya rata-rata terakhir. Disarankan tetap nonaktif.',
        'saved' => 'Pengaturan persediaan tersimpan.',
        'changed_log' => 'Pengaturan stok minus diubah',
    ],

    'errors' => [
        'date_invalid' => 'Tanggal dokumen tidak valid.',
        'warehouse_invalid' => 'Gudang tidak ditemukan atau tidak aktif.',
        'warehouse_forbidden' => 'Anda tidak punya akses ke gudang :warehouse.',
        'same_warehouse' => 'Gudang asal dan gudang tujuan harus berbeda.',
        'product_invalid' => 'Produk tidak ditemukan atau tidak aktif.',
        'product_not_stock' => 'Produk :product bukan barang stok.',
        'product_duplicate' => 'Produk :product dicantumkan lebih dari sekali.',
        'unit_invalid' => 'Satuan tidak terdaftar pada produk :product.',
        'direction_invalid' => 'Pilih arah penyesuaian: masuk atau keluar.',
        'quantity_invalid' => 'Jumlah harus lebih dari nol dengan maksimal 4 angka desimal.',
        'cost_invalid' => 'Biaya tidak valid: tidak boleh negatif, maksimal 6 angka desimal.',
        'cost_required' => 'Biaya per satuan wajib diisi untuk :product karena belum ada biaya rata-rata.',
        'lines_required' => 'Isi minimal satu baris produk.',
        'not_draft' => 'Dokumen sudah diposting dan tidak bisa diubah.',
        'insufficient_stock' => 'Stok :product tidak cukup pada :date. Tersedia :available.',
        'movement_already_reversed' => 'Mutasi stok ini sudah dibalik.',
        'insufficient_later_stock' => 'Transaksi mundur ini membuat stok :product minus pada tanggal sesudahnya. Stok terendah sesudahnya :available.',
    ],

];
