<?php

declare(strict_types=1);

return [

    'name' => 'LumbungOS',
    'tagline' => 'Satu sistem untuk keuangan, stok, dan cabang usaha Anda.',

    'navigation' => [
        'dashboard' => 'Dasbor',
        'sales' => 'Penjualan',
        'purchasing' => 'Pembelian',
        'cash_bank' => 'Kas & Bank',
        'inventory' => 'Persediaan',
        'accounting' => 'Jurnal & Buku Besar',
        'reports' => 'Laporan',
        'tax' => 'Pajak',
        'settings' => 'Pengaturan',
        'platform' => 'Platform',
    ],

    'roles' => [
        'owner' => 'Owner',
        'admin' => 'Admin',
        'accountant' => 'Akuntan',
        'cashier' => 'Kasir',
    ],

    'subscription_status' => [
        'trial' => 'Uji coba',
        'active' => 'Aktif',
        'cancelled' => 'Dibatalkan',
        'expired' => 'Kedaluwarsa',
    ],

    'plan_limits' => [
        'branches' => 'cabang',
        'warehouses' => 'gudang',
        'users' => 'pengguna',
    ],

    'auth' => [
        'login' => [
            'title' => 'Masuk',
            'heading' => 'Masuk ke akun Anda',
            'subheading' => 'Selamat datang kembali. Silakan masuk untuk melanjutkan.',
            'email_placeholder' => 'nama@usaha.com',
            'password_placeholder' => 'Minimal 8 karakter',
            'forgot_password' => 'Lupa kata sandi?',
            'remember' => 'Ingat saya di perangkat ini',
            'submit' => 'Masuk',
            'no_account' => 'Belum punya akun?',
            'register_link' => 'Daftarkan usaha Anda',
        ],
        'register' => [
            'title' => 'Daftarkan usaha Anda',
            'heading' => 'Daftarkan usaha Anda',
            'subheading' => 'Coba gratis 30 hari. Cabang "Pusat" dan "Gudang Utama" langsung disiapkan.',
            'name' => 'Nama Anda',
            'company_name' => 'Nama usaha',
            'company_name_placeholder' => 'mis. Toko Maju Jaya',
            'submit' => 'Daftar dan mulai',
            'has_account' => 'Sudah punya akun?',
            'login_link' => 'Masuk',
        ],
        'brand_points' => [
            'Jurnal, buku besar, dan laporan keuangan tersusun otomatis dari setiap transaksi.',
            'Stok tercatat per gudang, piutang dan utang terpantau per pelanggan dan supplier.',
            'PPN dan PPh dihitung otomatis, tutup buku bulanan tinggal klik.',
        ],
    ],

    'company_picker' => [
        'title' => 'Pilih perusahaan',
        'heading' => 'Pilih perusahaan',
        'subheading' => 'Akun Anda terdaftar di beberapa perusahaan. Pilih yang ingin dibuka.',
        'suspended' => 'Ditangguhkan',
        'open' => 'Buka',
        'create' => 'Daftarkan perusahaan lain',
        'logout' => 'Keluar',
    ],

    'company' => [
        'label' => 'Perusahaan',
        'plural' => 'Perusahaan',
        'profile' => 'Profil perusahaan',
        'register' => 'Daftarkan perusahaan',
        'fields' => [
            'name' => 'Nama usaha',
            'legal_name' => 'Nama badan usaha',
            'npwp' => 'NPWP',
            'address' => 'Alamat',
            'phone' => 'Telepon',
            'email' => 'Email',
            'timezone' => 'Zona waktu',
            'slug' => 'Alamat URL',
            'is_active' => 'Aktif',
            'suspended_reason' => 'Alasan penangguhan',
            'plan' => 'Paket',
            'subscription_ends_on' => 'Berlaku sampai',
            'subscription_status' => 'Status langganan',
            'created_at' => 'Terdaftar',
        ],
        'suspended_message' => 'Perusahaan ini sedang ditangguhkan. Hubungi pengelola LumbungOS.',
    ],

    'branch' => [
        'label' => 'cabang',
        'plural' => 'Cabang',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama cabang',
            'address' => 'Alamat',
            'phone' => 'Telepon',
            'npwp' => 'NPWP cabang',
            'is_active' => 'Aktif',
            'warehouses_count' => 'Gudang',
        ],
        'code_help' => 'Huruf kapital/angka, dipakai di nomor dokumen (mis. INV/PST/2026/12/00001).',
    ],

    'warehouse' => [
        'label' => 'gudang',
        'plural' => 'Gudang',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama gudang',
            'branch' => 'Cabang',
            'address' => 'Alamat',
            'is_active' => 'Aktif',
        ],
    ],

    'member' => [
        'label' => 'pengguna',
        'plural' => 'Pengguna',
        'fields' => [
            'name' => 'Nama',
            'email' => 'Email',
            'password' => 'Kata sandi awal',
            'role' => 'Peran',
            'branches' => 'Cabang',
            'is_active' => 'Aktif',
        ],
        'password_help' => 'Wajib untuk email yang belum terdaftar. Email yang sudah terdaftar cukup ditautkan, kata sandinya tidak berubah.',
        'branches_help' => 'Kosongkan agar bisa mengakses semua cabang. Kasir wajib memilih minimal satu cabang. Owner selalu semua cabang.',
        'all_branches' => 'Semua cabang',
    ],

    'plan' => [
        'label' => 'paket',
        'plural' => 'Paket',
        'fields' => [
            'code' => 'Kode',
            'name' => 'Nama paket',
            'description' => 'Keterangan',
            'price' => 'Harga',
            'duration_days' => 'Durasi (hari)',
            'is_trial' => 'Paket uji coba',
            'max_branches' => 'Maks. cabang',
            'max_warehouses' => 'Maks. gudang',
            'max_users' => 'Maks. pengguna',
            'is_active' => 'Aktif',
            'sort_order' => 'Urutan',
        ],
        'unlimited_help' => 'Kosongkan untuk tanpa batas.',
        'unlimited' => 'Tanpa batas',
    ],

    'subscription' => [
        'label' => 'langganan',
        'plural' => 'Langganan',
        'fields' => [
            'company' => 'Perusahaan',
            'plan' => 'Paket',
            'status' => 'Status',
            'starts_on' => 'Mulai',
            'ends_on' => 'Berakhir',
            'price' => 'Nominal',
            'paid_at' => 'Dibayar pada',
            'payment_reference' => 'Referensi pembayaran',
            'notes' => 'Catatan',
        ],
        'starts_on_help' => 'Kosongkan agar dimulai setelah langganan terakhir berakhir.',
        'ends_on_help' => 'Kosongkan agar dihitung dari durasi paket.',
        'record' => 'Catat langganan',
        'recorded' => 'Langganan tercatat.',
    ],

    'actions' => [
        'suspend' => 'Tangguhkan',
        'activate' => 'Aktifkan',
        'suspended' => 'Perusahaan ditangguhkan.',
        'activated' => 'Perusahaan diaktifkan kembali.',
        'suspend_confirm' => 'Tangguhkan perusahaan ini?',
        'activate_confirm' => 'Aktifkan kembali perusahaan ini?',
    ],

    'read_only' => [
        'banner' => 'Langganan perusahaan ini sudah berakhir. Aplikasi dalam mode baca-saja: data bisa dilihat, tetapi tidak bisa diubah. Hubungi pengelola LumbungOS untuk memperpanjang.',
    ],

    'errors' => [
        'plan_limit' => 'Batas :resource pada paket :plan sudah tercapai (maksimal :max). Hubungi pengelola LumbungOS untuk meningkatkan paket.',
        'suspend_reason_required' => 'Alasan penangguhan wajib diisi.',
        'subscription_period' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
        'too_many_attempts' => 'Terlalu banyak permintaan. Coba lagi dalam :seconds detik.',
        'too_many_registrations' => 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam :minutes menit.',
        'members' => [
            'already_member' => 'User dengan email ini sudah menjadi anggota perusahaan.',
            'new_user_requires_name_and_password' => 'Email ini belum terdaftar. Isi nama dan kata sandi awal untuk membuat akunnya.',
            'only_owner_can_assign_owner' => 'Hanya Owner yang boleh memberi atau mencabut peran Owner.',
            'only_owner_can_edit_owner' => 'Hanya Owner yang boleh mengubah data Owner lain.',
            'cannot_change_self' => 'Anda tidak bisa menonaktifkan atau mengubah peran akun Anda sendiri.',
            'last_owner' => 'Perusahaan wajib memiliki minimal satu Owner aktif.',
            'cashier_requires_branch' => 'Kasir wajib terikat ke minimal satu cabang.',
            'invalid_branch' => 'Cabang yang dipilih tidak valid.',
        ],
    ],

];
