# Catatan Keputusan & Asumsi — LumbungOS

Format: tanggal · fase · keputusan · alasan.

## Fase 0 — Fondasi Proyek (5 Des 2026)

### D-001 · Filament 5 dan Livewire 4 (bukan Livewire 3)
- **Keputusan:** memakai Filament 5.12, versi stabil terbaru sesuai PRD Bagian 3. Filament 5 mewajibkan Livewire 4.
- **Status:** disetujui pemilik proyek (5 Des 2026). CLAUDE.md sudah diperbarui dari "Livewire 3" menjadi "Livewire 4".

### D-002 · PHP 8.4 dan batas `composer.json`
- `composer.json` mensyaratkan `"php": "^8.3"`, sesuai CLAUDE.md. Pengembangan memakai PHP 8.4.8.

### D-003 · Letak helper lintas-domain di `app/Support`
- `Money`, `Rupiah`, `TanggalIndonesia`, dan `BrandPalette` dipakai semua domain, jadi diletakkan di `app/Support/*`, bukan di salah satu `app/Domain/*`.

### D-004 · Aturan `Money`
- Skala tetap 2 desimal, sama dengan `DECIMAL(20,2)`. Pembulatan default `HALF_UP` (PRD 9.3).
- Tipe `float` ditolak di tingkat tipe PHP (`TypeError`). Masukan hanya `string`, `int`, `BigNumber`, atau `Money`.
- Disimpan ke database lewat `toDecimalString()`.

### D-005 · Format Rupiah negatif
- Nilai negatif ditulis `-Rp 1.234,00`. Format kurung untuk laporan keuangan, mis. `(Rp 1.234)`, bisa ditambahkan di Fase 11 bila diperlukan.
- Format ringkas memakai satuan `rb`, `jt`, `M`, `T` dengan satu desimal, dan pindah satuan bila hasil pembulatan mencapai 1.000 (mis. `999.950.000` menjadi `Rp 1 M`).

### D-006 · Palet warna Filament dibuat sendiri (`BrandPalette`)
- `Color::hex()` di Filament 5 menormalkan kecerahan, sehingga `#0F3D3E` tampil sebagai teal terang (tombol "Masuk" berwarna cyan).
- `App\Support\Theme\BrandPalette` membuat palet 50–950 dengan warna DESIGN tepat di shade jangkar: primary, success, dan danger di 600, warning (`#E0A526`) di 400.
- Hover tombol utama ditimpa lewat CSS ke `#0A2A2B` (DESIGN 2.1), karena bawaan Filament justru membuatnya lebih terang.

### D-007 · Topbar dan mode gelap dimatikan
- `->topbar(false)` membuat logo dan menu user berada di sidebar hijau, sesuai DESIGN 4.
- `->darkMode(false)` karena DESIGN tidak mengatur palet gelap.
- Logo memakai varian `light-text` untuk user yang sudah masuk (sidebar hijau) dan `dark-text` di halaman tamu yang berlatar terang.

### D-008 · Font
- Inter memakai font bawaan Filament ("Inter Variable", self-hosted oleh Filament), jadi `->font('Inter')` tidak dipanggil karena justru akan memuat dari CDN.
- Space Grotesk dimuat dari Google Fonts lewat `theme.css` dan akan dibuat self-host di Fase 12.

### D-009 · Avatar inisial lokal
- Penyedia bawaan (`UiAvatarsProvider`) mengirim nama user ke `ui-avatars.com`. Diganti dengan `InitialsAvatarProvider`: SVG data-URI lokal, lingkaran emas dengan teks hijau (DESIGN 6.1), tanpa permintaan ke layanan luar.

### D-010 · Halaman masuk Fase 0
- Fase 0 memakai halaman masuk bawaan Filament (sudah berbahasa Indonesia, dengan batas 5 percobaan per menit). Halaman kustom DESIGN 5 (`App\Filament\Pages\Auth\Login`) dibuat di Fase 1 bersama registrasi perusahaan.
- Sementara itu `User::canAccessPanel()` mengizinkan semua user masuk panel `app`. Pembatasan per perusahaan dan peran dibuat di Fase 1.

### D-011 · Migration paket
- Migration `spatie/laravel-activitylog` dijalankan, dengan kolom `properties` dan `attribute_changes` diubah ke `jsonb` (PRD 13).
- Migration `spatie/laravel-permission` **belum** dipublikasikan. Opsi `teams` (`team_foreign_key = company_id`) harus diatur dulu di Fase 1, saat tabel `companies` dibuat.
- Migration `jobs` bawaan Laravel memakai `unsignedInteger`. Grammar PostgreSQL Laravel mengabaikan `unsigned`, jadi dibiarkan apa adanya (kode bawaan framework).

### D-012 · Favicon
- `favicon.ico` (16/32/48) dan `apple-touch-icon.png` (180×180) dirender dari `app-icon.svg` sesuai DESIGN 3.5. Alat render (sharp) hanya dipakai sekali di luar proyek dan tidak menjadi dependensi.
- `public/favicon.ico` bawaan Laravel (kosong) diganti dengan versi LumbungOS.

### D-013 · Halaman awal
- `/` dialihkan ke `/app`. Halaman `welcome` bawaan Laravel berbahasa Inggris dan dihapus.

## Fase 1 — Multi-Tenant, User & Hak Akses (5 Des 2026)

### D-014 · Peran disimpan di spatie/permission (teams), bukan di `company_user`
- `config/permission.php`: `teams = true`, `team_foreign_key = company_id`. Empat peran global (`owner`, `admin`, `accountant`, `cashier`, kolom `company_id` null) dipasang ke user per perusahaan.
- `company_user` hanya menyimpan keanggotaan dan status aktif. Satu user bisa punya peran berbeda di perusahaan berbeda.
- Matriks hak akses (PRD 5) ada di `CompanyRole::permissions()` dan disinkronkan oleh `RolesAndPermissionsSeeder`. Akuntan tidak mengelola cabang, gudang, dan pengguna.
- **Status:** disetujui pemilik proyek.

### D-015 · Isolasi tenant gagal-tertutup
- `CurrentCompany` (scoped singleton) diisi dari event Filament `TenantSet`, `CurrentCompany::run()`, atau job/command.
- `CompanyScope` menambahkan `WHERE 1 = 0` bila tidak ada perusahaan aktif, sehingga query tanpa konteks tidak pernah membocorkan data perusahaan lain.
- Trait `BelongsToCompany` mengisi `company_id` otomatis, menolak penyimpanan data perusahaan lain, dan menolak pemindahan `company_id`. Lewat jalur lintas-perusahaan hanya lewat `withoutCompanyScope()` yang eksplisit.

### D-016 · Paket & masa uji coba
- Paket disimpan di tabel `plans`, dikelola Super Admin di `/platform`. Seeder: **Uji Coba** (gratis, 30 hari, 1 cabang, 2 gudang, 3 pengguna), **Dasar** (Rp 250.000/30 hari, 2/4/5), **Bisnis** (Rp 750.000/30 hari, 10/20/25). Harga paket berbayar hanya contoh. Batas kosong berarti tanpa batas.
- Setiap perusahaan baru langsung mendapat langganan Uji Coba (per perusahaan, bukan per user).
- Batas paket diperiksa `PlanLimitGuard` dengan `lockForUpdate()` pada baris perusahaan agar dua permintaan bersamaan tidak melampaui batas. Cabang dan gudang dihitung semuanya, termasuk yang nonaktif (keduanya tidak bisa dihapus, D-021). Pengguna dihitung hanya yang aktif, sehingga menonaktifkan anggota membebaskan kuota.
- **Status:** disetujui pemilik proyek.

### D-017 · Langganan dan mode baca-saja
- `Subscription` dan `Plan` adalah data platform, tanpa company scope. Hanya Super Admin yang mencatat langganan (pembayaran dicatat manual, belum ada payment gateway).
- Masa berlaku dihitung dari tanggal (`starts_on`–`ends_on`, zona waktu aplikasi), bukan dari job terjadwal. Langganan baru default dimulai sehari setelah `ends_on` terakhir.
- Bila tidak ada langganan yang mencakup hari ini, perusahaan masuk **mode baca-saja**: data bisa dilihat, semua aksi tulis ditolak, dan banner ditampilkan.
- Perusahaan yang ditangguhkan (`is_active = false`) tidak bisa dibuka sama sekali (403 dengan pesan).

### D-018 · `AccessGate` menggantikan pemeriksaan bawaan spatie
- `register_permission_check_method = false`. `Gate::before` memanggil `AccessGate`, yang lebih dulu menolak aksi tulis dalam mode baca-saja, lalu memeriksa permission enum lewat `hasPermissionTo`.
- Alasan: `Gate::before` milik spatie berjalan lebih dulu dan meloloskan aksi tulis walau langganan habis.

### D-019 · Akses cabang
- Owner selalu mengakses semua cabang.
- Admin dan Akuntan tanpa cabang terpilih berarti semua cabang. Bila dipilih, akses dibatasi ke cabang tersebut.
- Kasir wajib terikat ke minimal satu cabang dan hanya melihat cabang (dan gudang) itu.

### D-020 · Aturan pengaman peran Owner
- Hanya Owner yang boleh memberi, mencabut, atau mengubah data Owner.
- Perusahaan wajib memiliki minimal satu Owner aktif.
- User tidak bisa menonaktifkan atau mengubah peran dirinya sendiri.

### D-021 · Data master dinonaktifkan, bukan dihapus
- Cabang, gudang, anggota, dan paket tidak bisa dihapus dari UI (policy `delete` = false); cukup dinonaktifkan. Alasan: nantinya dirujuk oleh nomor dokumen, jurnal, dan stok.

### D-022 · `CompanySetupService` berbasis langkah
- Onboarding perusahaan dijalankan sebagai daftar langkah (`CompanySetupStep`) dalam satu transaksi. Fase 1 berisi langkah 1 (cabang **PST "Pusat"** + gudang **UTAMA "Gudang Utama"**) dan langkah 7 (Owner). Langkah 2–6 (bagan akun, akun default, pajak, penomoran, periode) ditambahkan di Fase 2–3.

### D-023 · Autentikasi dua faktor (2FA)
- Memakai MFA bawaan Filament (aplikasi authenticator + kode pemulihan), opsional untuk semua user dan diaktifkan sendiri lewat halaman profil. Rahasia dan kode pemulihan disimpan terenkripsi.
- **Status:** dimasukkan ke Fase 1 atas permintaan pemilik proyek.

### D-024 · Super Admin
- `is_super_admin` tidak fillable dan hanya diatur lewat `php artisan lumbungos:make-super-admin {email}`.
- Super Admin hanya bisa masuk panel `/platform`. Ia **tidak** otomatis mendapat akses ke data perusahaan di `/app`; aksesnya harus lewat keanggotaan biasa.

### D-025 · Pengguna dibuat Admin dengan kata sandi awal
- Admin/Owner membuat pengguna dengan kata sandi awal (belum ada undangan email). Email yang sudah terdaftar cukup ditautkan, kata sandinya tidak diubah.
- **Status:** disetujui pemilik proyek.

### D-026 · Lain-lain
- Slug URL berbahasa Indonesia: `/app/{perusahaan}/cabang`, `/gudang`, `/pengguna`, `/profil`, `/perusahaan-baru`, `/app/pilih-perusahaan`.
- User dengan lebih dari satu perusahaan diarahkan ke halaman pilih perusahaan setelah masuk.
- Input uang di form (`MoneyInput`) berupa teks yang divalidasi regex, bukan `numeric()`, agar nilai tidak pernah melewati `float`.
- Kode cabang/gudang disimpan huruf kapital dan unik per perusahaan tanpa membedakan huruf besar/kecil (partial unique index `WHERE deleted_at IS NULL` + rule `UniqueCompanyCode`).
- Migration tabel permission dari vendor spatie dibiarkan memakai `unsignedBigInteger`; grammar PostgreSQL mengabaikannya (sama seperti D-011).
