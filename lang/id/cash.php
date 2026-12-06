<?php

declare(strict_types=1);

return [

    'type' => [
        'in' => 'Kas masuk',
        'out' => 'Kas keluar',
        'transfer' => 'Transfer kas/bank',
    ],

    'journal' => [
        'in' => 'Kas masuk :number',
        'out' => 'Kas keluar :number',
        'transfer' => 'Transfer :number dari :from ke :to',
        'refund' => 'Pengembalian uang muka :number atas :source · :partner',
    ],

    'in' => [
        'label' => 'Kas Masuk',
        'plural' => 'Kas Masuk',
        'empty' => 'Belum ada kas masuk',
        'help' => 'Penerimaan lain-lain di luar faktur penjualan, mis. pendapatan bunga, setoran modal, atau pinjaman. Jurnal: (D) Kas/Bank, (K) akun per baris. Kas masuk tidak dikenai pajak; penjualan kena PPN dicatat lewat faktur.',
    ],

    'out' => [
        'label' => 'Kas Keluar',
        'plural' => 'Kas Keluar',
        'empty' => 'Belum ada kas keluar',
        'help' => 'Pengeluaran/biaya di luar faktur pembelian, mis. listrik, sewa, atau gaji. Jurnal: (D) akun per baris dan PPN Masukan, (K) Utang PPh dan Kas/Bank. Uang dibayar = DPP + PPN − PPh.',
    ],

    'transfer' => [
        'label' => 'Transfer Kas/Bank',
        'plural' => 'Transfer Kas/Bank',
        'empty' => 'Belum ada transfer kas/bank',
        'help' => 'Memindahkan uang antar rekening, termasuk antar cabang. Jurnal: (D) rekening tujuan di cabang tujuan, (K) rekening asal di cabang asal. Biaya admin bank dibebankan ke rekening asal.',
    ],

    'balance' => [
        'title' => 'Saldo Kas & Bank',
        'help' => 'Saldo per rekening dan cabang sampai tanggal yang dipilih, dari buku besar (jurnal posted). Rekening bersama bisa punya saldo di beberapa cabang.',
        'as_of' => 'Per tanggal',
        'all_branches' => 'Semua cabang',
        'empty' => 'Belum ada rekening kas/bank.',
        'total' => 'Total kas & bank',
        'ledger' => 'Buku besar',
        'shared' => 'Belum ada mutasi',
    ],

    'refund' => [
        'action' => 'Kembalikan uang muka',
        'heading' => 'Kembalikan uang muka secara tunai',
        'description_customer' => 'Sisa uang muka pelanggan :remaining. Dicatat sebagai kas keluar: (D) Uang Muka Pelanggan, (K) Kas/Bank.',
        'description_supplier' => 'Sisa uang muka pembelian :remaining. Dicatat sebagai kas masuk: (D) Kas/Bank, (K) Uang Muka Pembelian.',
        'done' => 'Uang muka dikembalikan lewat :number.',
        'line' => 'Pengembalian uang muka :source',
        'source' => 'Sumber uang muka',
        'list' => 'Pengembalian tunai',
    ],

    'fields' => [
        'cash_bank_account' => 'Rekening kas/bank',
        'from_account' => 'Rekening asal',
        'from_branch' => 'Cabang asal',
        'to_account' => 'Rekening tujuan',
        'to_branch' => 'Cabang tujuan',
        'to_branch_help' => 'Isi cabang lain untuk transfer antar cabang.',
        'customer' => 'Pelanggan (opsional)',
        'supplier' => 'Supplier',
        'supplier_help' => 'Wajib bila ada PPN atau PPh.',
        'received_from' => 'Diterima dari',
        'paid_to' => 'Dibayar ke',
        'counterparty' => 'Lawan transaksi',
        'account' => 'Akun',
        'description' => 'Keterangan',
        'amount' => 'Jumlah',
        'vat' => 'PPN',
        'withholding' => 'PPh',
        'lines' => 'Rincian',
        'withholding_rate' => 'PPh dipotong',
        'withholding_rate_help' => 'Tarif tetap PPh 21/23/4(2) atas baris yang dicentang PPh.',
        'vat_rate_help' => 'PPN Masukan hanya bila supplier PKP.',
        'tax_needs_supplier' => 'Pilih supplier di atas untuk mencatat PPN Masukan atau memotong PPh.',
        'supplier_not_pkp' => 'Supplier bukan PKP: tidak ada PPN Masukan.',
        'vat_capitalized' => 'Perusahaan bukan PKP: PPN dari supplier dibebankan ke akun baris.',
        'total' => 'Total',
        'paid_amount' => 'Uang dibayar',
        'received_amount' => 'Uang diterima',
        'transfer_amount' => 'Jumlah transfer',
        'fee' => 'Biaya admin bank',
        'fee_help' => 'Dibebankan ke Beban Administrasi Bank, dipotong dari rekening asal.',
        'total_out' => 'Total keluar dari rekening asal',
        'balance_now' => 'Saldo saat ini: :amount',
        'source' => 'Sumber',
        'kind' => 'Jenis',
    ],

    'errors' => [
        'date_invalid' => 'Tanggal tidak valid.',
        'branch_invalid' => 'Cabang tidak valid atau tidak boleh Anda akses.',
        'cash_account_invalid' => 'Rekening kas/bank tidak valid. Pilih rekening aktif milik cabang ini atau rekening bersama.',
        'to_cash_account_invalid' => 'Rekening tujuan tidak valid. Pilih rekening aktif milik cabang tujuan atau rekening bersama.',
        'transfer_same_account' => 'Rekening asal dan tujuan tidak boleh sama.',
        'amount_invalid' => 'Jumlah harus lebih dari 0.',
        'fee_invalid' => 'Biaya admin tidak boleh negatif.',
        'not_draft' => 'Dokumen sudah diposting dan tidak bisa diubah.',
        'lines_required' => 'Isi minimal satu baris.',
        'line_account_invalid' => 'Akun :account tidak bisa dipakai di sini. Pilih akun detail aktif selain kas/bank, piutang, utang, persediaan, uang muka, dan laba tahun berjalan.',
        'line_amount_invalid' => 'Jumlah baris :account harus lebih dari 0.',
        'tax_rate_invalid' => 'Tarif pajak tidak valid atau tidak berlaku pada tanggal ini.',
        'supplier_required_for_tax' => 'Pilih supplier bila ada PPN atau PPh.',
        'withholding_lines_required' => 'Centang PPh pada minimal satu baris, atau kosongkan tarif PPh.',
        'customer_invalid' => 'Pelanggan tidak valid atau tidak aktif.',
        'supplier_invalid' => 'Supplier tidak valid atau tidak aktif.',
        'deposit_unavailable' => 'Tidak ada sisa uang muka yang bisa dikembalikan.',
        'refund_exceeds_remaining' => 'Jumlah harus lebih dari 0 dan tidak melebihi sisa uang muka :remaining.',
        'refund_date_invalid' => 'Tanggal pengembalian tidak boleh sebelum tanggal :source (:date).',
    ],

];
