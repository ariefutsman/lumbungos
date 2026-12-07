<?php

declare(strict_types=1);

/*
 * Halaman Bantuan (Fase 12): panduan singkat per topik. `links` merujuk kunci tautan di App\Filament\Pages\Help;
 * tautan hanya tampil bila pengguna boleh membuka halaman tujuannya.
 */
return [
    'title' => 'Bantuan',
    'subheading' => 'Panduan singkat memakai LumbungOS. Pilih topik, ikuti langkahnya, lalu buka halaman terkait.',
    'related' => 'Buka:',
    'contact' => 'Masih bingung? Hubungi admin atau Owner perusahaan Anda. Untuk masalah akun atau langganan, hubungi pengelola LumbungOS.',

    'sections' => [
        'getting_started' => [
            'title' => 'Memulai',
            'intro' => 'Lakukan sekali saat perusahaan baru mulai memakai LumbungOS.',
            'steps' => [
                'Lengkapi profil perusahaan, cabang, dan gudang.',
                'Periksa Bagan Akun dan Pemetaan Akun bawaan; tambah akun detail bila perlu.',
                'Atur pajak: status PKP, tarif PPN/PPh, dan skema PPh Final UMKM bila dipakai.',
                'Masukkan saldo awal akun, piutang, utang, dan stok per tanggal mulai.',
                'Undang anggota tim dan tetapkan peran serta cabangnya.',
            ],
            'links' => ['company', 'accounts', 'account_mappings', 'tax_settings', 'opening_balances', 'members'],
        ],
        'sales' => [
            'title' => 'Penjualan & piutang',
            'intro' => 'Faktur tunai langsung mencatat kas; faktur kredit menambah piutang sampai pelanggan membayar.',
            'steps' => [
                'Buat faktur penjualan, pilih pelanggan, gudang, dan barang. Simpan sebagai draft bila belum final.',
                'Posting faktur: jurnal, PPN, PPh yang dipotong pelanggan, dan HPP tercatat otomatis.',
                'Catat penerimaan pelanggan dan alokasikan ke faktur yang dibayar.',
                'Barang kembali dicatat lewat Retur Penjualan, bukan mengubah faktur.',
                'Pantau tagihan lewat Umur Piutang dan Kartu Piutang.',
            ],
            'links' => ['sales_invoices', 'receipts', 'sales_returns', 'receivable_aging'],
        ],
        'purchasing' => [
            'title' => 'Pembelian & utang',
            'intro' => 'Faktur pembelian menambah stok dan utang; biaya rata-rata diperbarui saat posting.',
            'steps' => [
                'Buat faktur pembelian dari supplier, isi nomor faktur pajak bila supplier PKP.',
                'Ongkos kirim pada faktur ikut menjadi harga pokok barang.',
                'Bayar supplier lewat Pembayaran Supplier dan alokasikan ke fakturnya.',
                'Dari Dasbor, tombol pada daftar stok di bawah minimum langsung membuka faktur pembelian yang sudah terisi.',
            ],
            'links' => ['purchase_invoices', 'supplier_payments', 'payable_aging'],
        ],
        'cash' => [
            'title' => 'Kas & bank',
            'intro' => 'Semua uang masuk dan keluar di luar faktur dicatat di sini.',
            'steps' => [
                'Kas Masuk untuk pendapatan lain atau setoran modal; Kas Keluar untuk beban.',
                'Transfer Kas/Bank untuk memindahkan dana antar rekening atau antar cabang.',
                'Impor mutasi bank, cocokkan dengan transaksi, lalu simpan rekonsiliasi tiap bulan.',
            ],
            'links' => ['cash_ins', 'cash_outs', 'cash_transfers', 'bank_statements', 'bank_reconciliation'],
        ],
        'inventory' => [
            'title' => 'Persediaan',
            'intro' => 'Stok dihitung per gudang dengan metode rata-rata tertimbang.',
            'steps' => [
                'Penyesuaian stok untuk barang rusak, hilang, atau temuan.',
                'Transfer stok untuk memindahkan barang antar gudang, termasuk antar cabang.',
                'Stok opname: isi jumlah fisik, sistem menghitung selisih dan jurnalnya.',
                'Transaksi bertanggal mundur memicu hitung ulang biaya rata-rata di latar belakang.',
            ],
            'links' => ['stock_balances', 'stock_adjustments', 'stock_transfers', 'stock_opnames'],
        ],
        'corrections' => [
            'title' => 'Koreksi & void',
            'intro' => 'Dokumen yang sudah diposting tidak bisa diubah atau dihapus.',
            'steps' => [
                'Draft masih boleh diubah atau dihapus.',
                'Dokumen posted dibatalkan dengan Void: sistem membuat jurnal pembalik dan mengembalikan stok.',
                'Alasan void wajib diisi dan tercatat di Log Audit.',
                'Void tidak bisa dilakukan untuk tanggal di periode yang sudah ditutup.',
            ],
            'links' => ['journals', 'activity_logs'],
        ],
        'closing' => [
            'title' => 'Tutup buku',
            'intro' => 'Tutup bulan berurutan setelah checklist terpenuhi; periode tertutup terkunci.',
            'steps' => [
                'Selesaikan semua draft dan rekonsiliasi bank bulan itu.',
                'Buka halaman Tutup Buku, periksa checklist, lalu tutup bulan.',
                'Di akhir tahun, Owner menutup tahun buku: pendapatan & beban dipindah ke Laba Ditahan.',
                'Periode yang perlu dikoreksi hanya bisa dibuka kembali oleh Owner, dengan alasan.',
            ],
            'links' => ['closing', 'fiscal_years'],
        ],
        'reports' => [
            'title' => 'Laporan',
            'intro' => 'Semua laporan bisa difilter per cabang, dicetak, dan diekspor ke PDF atau Excel.',
            'steps' => [
                'Laba Rugi, Neraca, Arus Kas, dan Perubahan Ekuitas untuk kondisi keuangan.',
                'Buku Besar dan Neraca Saldo untuk memeriksa saldo akun.',
                'Laporan yang sangat besar diekspor di latar belakang; tautan unduh dikirim lewat notifikasi (ikon lonceng).',
                'Rekap pajak wajib diperiksa konsultan pajak sebelum dipakai untuk pelaporan resmi.',
            ],
            'links' => ['income_statement', 'balance_sheet', 'general_ledger', 'vat_recap'],
        ],
        'roles' => [
            'title' => 'Peran & hak akses',
            'intro' => 'Menu yang tampil mengikuti peran Anda di perusahaan ini.',
            'steps' => [
                'Owner: semua akses, termasuk tutup tahun dan membuka kembali periode.',
                'Admin: pengaturan perusahaan, anggota, transaksi operasional; laporan keuangan hanya lihat.',
                'Akuntan: akuntansi, pajak, void, rekonsiliasi, tutup bulan, dan laporan.',
                'Kasir: penjualan dan kas di cabangnya sendiri; laporan penjualan miliknya.',
                'Anggota bisa dibatasi ke cabang tertentu.',
            ],
            'links' => ['members'],
        ],
        'faq' => [
            'title' => 'Pertanyaan umum',
            'intro' => null,
            'steps' => [
                'Neraca tidak seimbang? Pastikan tidak ada jurnal draft yang seharusnya diposting, lalu periksa Neraca Saldo.',
                'Stok minus ditolak? Barang harus ada di gudang pada tanggal transaksi; periksa Kartu Stok.',
                'Tidak bisa mengubah data? Langganan mungkin berakhir (mode baca-saja) atau periode sudah ditutup.',
                'Lupa kata sandi? Gunakan tautan "Lupa kata sandi" di halaman masuk.',
            ],
            'links' => ['trial_balance', 'stock_card'],
        ],
    ],

    'links' => [
        'company' => 'Profil perusahaan',
        'accounts' => 'Bagan Akun',
        'account_mappings' => 'Pemetaan Akun',
        'tax_settings' => 'Pengaturan Pajak',
        'opening_balances' => 'Saldo Awal',
        'members' => 'Anggota',
        'sales_invoices' => 'Faktur Penjualan',
        'receipts' => 'Penerimaan',
        'sales_returns' => 'Retur Penjualan',
        'receivable_aging' => 'Umur Piutang',
        'purchase_invoices' => 'Faktur Pembelian',
        'supplier_payments' => 'Pembayaran Supplier',
        'payable_aging' => 'Umur Utang',
        'cash_ins' => 'Kas Masuk',
        'cash_outs' => 'Kas Keluar',
        'cash_transfers' => 'Transfer Kas/Bank',
        'bank_statements' => 'Mutasi Bank',
        'bank_reconciliation' => 'Rekonsiliasi Bank',
        'stock_balances' => 'Saldo Stok',
        'stock_adjustments' => 'Penyesuaian Stok',
        'stock_transfers' => 'Transfer Stok',
        'stock_opnames' => 'Stok Opname',
        'journals' => 'Jurnal Umum',
        'activity_logs' => 'Log Audit',
        'closing' => 'Tutup Buku',
        'fiscal_years' => 'Tahun Buku',
        'income_statement' => 'Laba Rugi',
        'balance_sheet' => 'Neraca',
        'general_ledger' => 'Buku Besar',
        'vat_recap' => 'Rekap PPN',
        'trial_balance' => 'Neraca Saldo',
        'stock_card' => 'Kartu Stok',
    ],
];
