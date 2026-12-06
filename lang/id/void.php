<?php

declare(strict_types=1);

return [

    'action' => 'Void',
    'heading' => 'Void dokumen :number',
    'description' => 'Dokumen dibatalkan dengan jurnal pembalik bertanggal sama dengan dokumen asli; stok dikembalikan bila ada. Nomor dokumen tidak dipakai ulang dan tindakan ini tidak bisa dibatalkan.',
    'reason' => 'Alasan void',
    'done' => 'Dokumen :number di-void.',

    'info' => [
        'section' => 'Dokumen di-void',
        'reason' => 'Alasan',
        'voided_at' => 'Waktu void',
        'voided_by' => 'Di-void oleh',
    ],

    'deposit' => [
        'action' => 'Void alokasi uang muka',
        'heading' => 'Void alokasi uang muka',
        'description' => 'Jurnal alokasi dibalik bertanggal sama, sisa uang muka dokumen ini bertambah kembali, dan sisa tagihan faktur dihitung ulang.',
        'allocation' => 'Alokasi',
        'option' => ':invoice · :date · :amount',
        'done' => 'Alokasi uang muka ke :invoice di-void.',
    ],

    'errors' => [
        'reason_required' => 'Alasan void wajib diisi.',
        'reason_too_long' => 'Alasan void maksimal :max karakter.',
        'forbidden' => 'Anda tidak berwenang mem-void dokumen ini. Void hanya untuk Owner dan Akuntan yang mengakses semua cabang dokumen.',
        'not_posted' => 'Hanya dokumen posted yang bisa di-void. Draft cukup dihapus.',
        'already_void' => 'Dokumen :number sudah di-void.',
        'invoice_has_payments' => 'Faktur sudah dilunasi sebagian/seluruhnya lewat :documents. Void pembayaran atau alokasi uang muka itu terlebih dahulu.',
        'invoice_has_returns' => 'Faktur sudah punya retur :documents. Void retur itu terlebih dahulu.',
        'deposit_used' => 'Uang muka dari :number sudah dialokasikan ke faktur atau dikembalikan tunai. Void alokasi atau pengembalian itu terlebih dahulu.',
        'allocation_not_voidable' => 'Alokasi ini bukan alokasi uang muka yang masih berlaku.',
    ],

];
