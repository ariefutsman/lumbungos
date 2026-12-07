<?php

declare(strict_types=1);

return [

    'type' => [
        'vat' => 'PPN',
        'pph21' => 'PPh 21',
        'pph23' => 'PPh 23',
        'pph4_2' => 'PPh 4 ayat (2)',
        'pph_final_umkm' => 'PPh Final UMKM',
    ],

    'rounding_mode' => [
        'half_up' => 'Setengah ke atas (HALF_UP)',
        'up' => 'Selalu ke atas',
        'down' => 'Selalu ke bawah',
    ],

    'rounding_precision' => [
        0 => 'Rupiah penuh (tanpa desimal)',
        2 => 'Sampai sen (2 desimal)',
    ],

    'verify_note' => 'Tarif dan aturan pajak bisa berubah. Tarif bawaan hanya titik awal dan wajib diverifikasi dengan konsultan pajak Anda.',

    'rate' => [
        'label' => 'tarif pajak',
        'plural' => 'Tarif Pajak',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama tarif',
            'type' => 'Jenis',
            'rate' => 'Tarif (%)',
            'multiplier' => 'Pengali DPP',
            'dpp_multiplier_numerator' => 'Pengali DPP: pembilang',
            'dpp_multiplier_denominator' => 'Pengali DPP: penyebut',
            'account' => 'Akun pajak',
            'valid_from' => 'Berlaku mulai',
            'valid_until' => 'Berlaku sampai',
            'is_active' => 'Aktif',
            'description' => 'Keterangan',
            'effective_rate' => 'Tarif efektif',
        ],
        'multiplier_help' => 'Untuk DPP nilai lain. Contoh PPN 12% dengan DPP 11/12: pembilang 11, penyebut 12 (tarif efektif 11%). Isi 1/1 untuk DPP penuh.',
        'account_help' => 'Opsional. Kosongkan agar memakai akun default sesuai transaksi (mis. PPN Keluaran untuk penjualan, PPN Masukan untuk pembelian).',
        'validity_help' => 'Kosongkan bila berlaku tanpa batas waktu.',
        'default_badge' => 'PPN default',
    ],

    'settings' => [
        'title' => 'Pengaturan Pajak',
        'subheading' => 'Status PKP, cara harga dicatat, dan aturan pembulatan pajak perusahaan.',
        'sections' => [
            'status' => 'Status pajak',
            'rounding' => 'Pembulatan',
        ],
        'fields' => [
            'is_pkp' => 'Perusahaan PKP (Pengusaha Kena Pajak)',
            'prices_include_vat' => 'Harga sudah termasuk PPN',
            'pph_final_umkm_enabled' => 'Memakai skema PPh Final UMKM',
            'pph_final_umkm_revenue_accounts' => 'Akun dasar omzet bruto',
            'default_vat_rate' => 'Tarif PPN default',
            'rounding_mode' => 'Metode pembulatan',
            'rounding_precision' => 'Ketelitian',
        ],
        'help' => [
            'is_pkp' => 'Bila tidak PKP, PPN tidak dihitung di penjualan, dan PPN dari supplier masuk ke harga pokok/beban.',
            'prices_include_vat' => 'Bawaan untuk dokumen baru; bisa diubah per dokumen.',
            'pph_final_umkm_enabled' => 'PPh Final dihitung di akhir bulan dari omzet bruto dan dibuat sebagai jurnal draft.',
            'pph_final_umkm_revenue_accounts' => 'Omzet bruto = total kredit akun-akun ini pada jurnal posted bulan itu (tanpa PPN, tidak dikurangi retur/diskon). Wajib diverifikasi konsultan pajak.',
            'default_vat_rate' => 'Tarif PPN yang otomatis dipilih di dokumen baru. Wajib untuk perusahaan PKP.',
            'rounding' => 'Pajak dihitung per dokumen, lalu dibulatkan. Bawaan: rupiah penuh, setengah ke atas.',
        ],
        'saved' => 'Pengaturan pajak tersimpan.',
    ],

    'defaults' => [
        'PPN12' => ['name' => 'PPN 12% (DPP nilai lain 11/12)', 'description' => 'PPN umum dengan DPP nilai lain (tarif efektif 11%).'],
        'PPN12-LUX' => ['name' => 'PPN 12% barang mewah', 'description' => 'Barang mewah, DPP penuh.'],
        'PPN0' => ['name' => 'PPN 0%', 'description' => 'Ekspor / dibebaskan.'],
        'PPH23-2' => ['name' => 'PPh 23 jasa 2%', 'description' => 'Jasa, rekanan ber-NPWP.'],
        'PPH23-15' => ['name' => 'PPh 23 15%', 'description' => 'Dividen, bunga, royalti, hadiah.'],
        'PPH4-2-SEWA' => ['name' => 'PPh 4(2) sewa 10%', 'description' => 'Sewa tanah/bangunan.'],
        'PPH-FINAL-UMKM' => ['name' => 'PPh Final UMKM 0,5%', 'description' => 'Dari omzet bruto bulanan.'],
    ],

    'errors' => [
        'pph_final_umkm_accounts_required' => 'Pilih minimal satu akun pendapatan sebagai dasar omzet PPh Final UMKM.',
        'pph_final_umkm_accounts_invalid' => 'Dasar omzet PPh Final UMKM hanya boleh akun detail bertipe pendapatan.',
        'type_required' => 'Jenis pajak wajib dipilih.',
        'rate_invalid' => 'Tarif harus antara 0 dan 100 persen.',
        'multiplier_invalid' => 'Pengali DPP harus bilangan bulat 1–1000.',
        'validity_invalid' => 'Tanggal berlaku sampai tidak boleh sebelum tanggal berlaku mulai.',
        'rate_in_use' => 'Tarif ini sudah dipakai transaksi. Nonaktifkan atau isi tanggal berlaku sampai bila tidak dipakai lagi.',
        'default_vat_rate_locked' => 'Tarif ini adalah tarif PPN default. Ganti dulu tarif default di Pengaturan Pajak.',
        'default_vat_rate_invalid' => 'Tarif PPN default harus tarif PPN yang aktif.',
        'default_vat_rate_required' => 'Perusahaan PKP wajib memilih tarif PPN default.',
        'rounding_invalid' => 'Aturan pembulatan tidak valid.',
        'vat_rate_type' => 'Tarif :code bukan tarif PPN.',
        'withholding_rate_type' => 'Tarif :code bukan PPh yang dipotong per dokumen.',
        'negative_amount' => 'Nilai dan diskon tidak boleh negatif.',
        'discount_exceeds_amount' => 'Diskon tidak boleh melebihi nilai transaksi.',
    ],

];
