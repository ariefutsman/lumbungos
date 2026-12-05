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

## Fase 2 — Inti Akuntansi (6 Des 2026)

### D-027 · Void dengan jurnal pembalik
- Void jurnal posted membuat **jurnal pembalik** (baris debit/kredit ditukar) bertanggal sama dengan jurnal asli, bernomor JV baru, berstatus `posted`. Jurnal asli menjadi `void` dengan alasan, waktu, dan pelaku tercatat.
- Laporan menghitung jurnal `posted` **dan** `void`. Keduanya saling meniadakan, dan jejaknya tetap terlihat di buku besar.
- Void ditolak bila periode jurnal asli sudah ditutup (default PRD 8). Jurnal pembalik tidak bisa di-void. Jurnal dari dokumen sumber di-void lewat dokumennya (Fase 8).
- Jurnal pembalik tetap boleh memakai akun atau cabang yang sudah dinonaktifkan, agar void selalu bisa dilakukan.
- **Status:** disetujui pemilik proyek.

### D-028 · Akun kontra dan saldo normal (ASUMSI, wajib diverifikasi akuntan)
- Pemilik proyek belum menetapkan aturan akuntansi, jadi dipakai konvensi umum (opsi paling aman):
  - 1-2900 Akumulasi Penyusutan: tipe aset, saldo normal **kredit**.
  - 4-1100 Retur Penjualan & 4-1200 Diskon Penjualan: tipe pendapatan, saldo normal **debit**.
  - 3-2000 Prive: tipe ekuitas, saldo normal **debit**.
  - Grup 7: 7-1000 `other_income`, 7-2000 `other_expense`, berbagi header "7" (pengecualian aturan tipe induk = tipe anak, `AccountType::canBeChildOf`).
  - `is_cash_bank`: 1-1101, 1-1102, 1-1201.
- Saldo disimpan dan dihitung selalu sebagai **debit − kredit**. Saldo normal hanya menentukan tanda tampilan di Buku Besar, jadi mengubahnya tidak mengubah angka jurnal.
- Saldo normal tersimpan di tabel `accounts` dan bisa diubah Owner/Akuntan di Bagan Akun.
- Akun sistem (tidak bisa dihapus, tipe/jenis/status aktif dikunci): header teratas (1–7), akun yang dipakai akun default (PRD 6.3), dan 3-4000 Laba Tahun Berjalan.

### D-029 · Tahun buku & periode
- Onboarding membuat tahun buku yang memuat hari ini (zona waktu perusahaan) beserta 12 periode bulanan.
- Tahun berikutnya/sebelumnya dibuat lewat tombol di Pengaturan → Tahun Buku & Periode (Owner/Akuntan). Posting ke tanggal tanpa periode ditolak dengan pesan yang menunjuk menu tersebut.
- Bulan awal tahun buku disimpan di `company_settings` (`accounting.fiscal_year_start_month`, bawaan Januari). Bisa diubah hanya selama belum ada jurnal apa pun (termasuk draft); tahun buku dibuat ulang.
- Tutup/buka periode lewat UI dikerjakan di Fase 10. Kolom `closed_at`/`closed_by` sudah disiapkan.
- **Status:** disetujui pemilik proyek.

### D-030 · Penomoran dokumen
- Format disimpan per jenis dokumen di `document_number_formats`, bawaan `{TIPE}/{BRANCH}/{YYYY}/{MM}/{SEQ:5}`. Token: `{BRANCH}`, `{YYYY}`, `{YY}`, `{MM}`, `{SEQ:n}`.
- Cakupan urutan mengikuti format: ada `{MM}` → reset bulanan; ada `{YYYY}`/`{YY}` tanpa `{MM}` → reset tahunan; ada `{BRANCH}` → urutan terpisah per cabang. Tahun/bulan diambil dari **tanggal dokumen**, bukan tanggal posting.
- Nomor diambil di dalam transaksi posting dengan `lockForUpdate()` pada baris `document_sequences` (dibuat dengan `ON CONFLICT DO NOTHING`).
- Draft belum bernomor; nomor diberikan saat posting agar nomor posted tidak bolong.
- Mengubah format tidak mengubah nomor lama. Bila format baru menghasilkan nomor yang sudah ada, posting gagal oleh unique index `(company_id, number)`; peringatannya ditampilkan di halaman Penomoran.
- Pengaturan penomoran termasuk "pengaturan perusahaan" (PRD 5): Owner & Admin.
- **Status:** disetujui pemilik proyek (draft tanpa nomor).

### D-031 · Cabang pada jurnal manual
- Satu jurnal manual memakai satu cabang; semua baris mengikuti cabang header (`journal_lines.branch_id` tetap disimpan untuk laporan per cabang).
- User hanya bisa membuat, melihat, memposting, dan mem-void jurnal di cabang yang boleh diaksesnya.
- **Status:** disetujui pemilik proyek.

### D-032 · Saldo awal (PRD 7.8 bagian 1)
- Halaman Saldo Awal: tanggal, cabang, dan saldo akun neraca detail (aset, liabilitas, ekuitas). Selisih debit − kredit otomatis ke akun default `opening_balance_equity`.
- Satu jurnal saldo awal per cabang. Menyimpan ulang membalik jurnal lama (D-027) lalu membuat jurnal baru; semua saldo nol berarti saldo awal dikosongkan.
- Saldo awal piutang, utang, dan stok menyusul di fase terkait.
- **Status:** disetujui pemilik proyek.

### D-033 · Pengaman jurnal di database (PRD 2.3–2.4)
- Selain validasi di `JournalService`, PostgreSQL menegakkan:
  - CHECK baris: debit/kredit ≥ 0, tidak keduanya > 0, dan salah satunya > 0.
  - CHECK jurnal: status `posted`/`void` wajib punya nomor, periode, dan waktu posting; status `void` wajib punya alasan.
  - Constraint trigger `DEFERRABLE INITIALLY DEFERRED`: jurnal `posted`/`void` wajib seimbang dan minimal 2 baris saat commit.
  - Trigger: jurnal `posted`/`void` tidak boleh dihapus atau diubah, kecuali perubahan `posted → void` yang hanya mengisi kolom void.
  - Trigger: baris jurnal hanya boleh ditambah/diubah/dihapus selama jurnalnya `draft`.
- Akibatnya jurnal selalu dibuat sebagai draft lalu diposting (dalam satu transaksi untuk jurnal otomatis, lihat `JournalService::record()`).
- Draft jurnal manual boleh dihapus; jurnal posted hanya bisa di-void.
- Fungsi trigger memakai `CREATE OR REPLACE FUNCTION` karena `migrate:fresh` tidak menghapus fungsi.

### D-034 · Lain-lain Fase 2
- Template COA disimpan di `database/data/coa-template.php` dan **disalin** ke tabel `accounts` tiap perusahaan; setelah itu sepenuhnya data perusahaan.
- Akun default memeriksa tipe akun (`AccountMappingKey::allowedTypes`), mis. PPN Keluaran harus liabilitas. Akun yang dipakai akun default tidak bisa dinonaktifkan atau dihapus.
- Akun dihapus dengan soft delete, hanya bila bukan akun sistem, belum punya transaksi, tidak punya sub-akun, dan tidak dipakai akun default.
- Kode akun diurutkan per byte (`COLLATE "C"`) agar kode bertingkat (1, 1-1, 1-1100, 1-1101) tampil sebagai pohon.
- Hak akses: Bagan Akun, Akun Default → `coa.manage`; Jurnal Umum → `journal.*`; Saldo Awal → `journal.create` + `journal.post`; Buku Besar, laporan Jurnal Umum, Neraca Saldo → `report.financial_view` (Admin lihat saja); Tahun Buku → `period.close_month`; Penomoran → `company.update`.
- Ekspor PDF/Excel laporan dikerjakan di Fase 11; audit log lengkap (activitylog) di Fase 8. Di Fase 2 tercatat `posted_by/at`, `voided_by/at`, dan alasan void.
- Akun demo baru: `akuntan@lumbungos.test` (Akuntan, Toko Maju Jaya).
