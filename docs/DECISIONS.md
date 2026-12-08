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

### D-035 · Akun override kategori & produk
- Kategori dan produk punya 4 akun override opsional: penjualan (pendapatan/pendapatan lain), persediaan (aset), HPP (HPP/beban), dan beban/pembelian (beban, HPP, beban lain, atau aset). Pelanggan punya akun piutang override (aset). Akun harus akun detail yang aktif.
- Urutan pemakaian di transaksi: **produk → kategori → akun default perusahaan** (`Product::resolveAccountId`). Dipakai mulai fase penjualan/pembelian.
- Akun yang dirujuk master data (override, akun piutang pelanggan, rekening kas/bank, akun tarif pajak) tidak bisa dihapus atau dinonaktifkan (`AccountUsageService`). Pengecualian: akun rekening kas/bank boleh dinonaktifkan (rekening ditutup).
- **Status:** disetujui pemilik proyek (poin 7 rencana Fase 3).

### D-036 · PPN mengikuti status PKP penjual
- `TaxCalculator` menerima `chargesVat` = apakah penjual memungut PPN. Untuk penjualan nilainya status PKP **perusahaan** (pengaturan pajak); status PKP pelanggan hanya informasi untuk faktur pajak/laporan.
- Untuk pembelian nilainya status PKP supplier. Bila perusahaan tidak PKP, PPN dari supplier masuk ke harga pokok/beban (PRD 9.1), diatur di fase pembelian.
- **Status:** disetujui pemilik proyek (poin 1).

### D-037 · Tarif & pengaturan pajak
- `tax_rates.rate` dalam persen `DECIMAL(9,4)`; pengali DPP disimpan sebagai pecahan bilangan bulat (`dpp_multiplier_numerator/denominator`, mis. 11/12) agar tepat tanpa pembulatan.
- Akun pajak per tarif **opsional**: kosong = akun default perusahaan sesuai sisi transaksi (PPN Keluaran/Masukan, Utang PPh/Pajak Dibayar di Muka). Satu akun per tarif tidak cukup karena PPN dan PPh punya dua sisi.
- Onboarding (PRD 4 langkah 3) membuat 7 tarif default PRD 9.2 tanpa masa berlaku, plus pengaturan bawaan yang paling aman: **tidak PKP, harga belum termasuk PPN, PPh Final UMKM nonaktif, pembulatan HALF_UP ke rupiah penuh**.
- Pengaturan disimpan di `company_settings` (`tax.is_pkp`, `tax.prices_include_vat`, `tax.pph_final_umkm_enabled`, `tax.default_vat_rate_id`, `tax.rounding_mode`, `tax.rounding_precision`).
- **Tambahan kecil di luar PRD 9.1:** `tax.default_vat_rate_id` (tarif PPN yang otomatis dipilih di dokumen baru, bawaan PPN12) agar tarif tidak di-hardcode. Perusahaan PKP wajib mengisinya; tarif PPN default tidak bisa dinonaktifkan atau dihapus.
- Pilihan pembulatan: metode HALF_UP / selalu ke atas / selalu ke bawah, ketelitian rupiah penuh atau 2 desimal.
- PPh Final UMKM tidak dihitung per dokumen (ditolak oleh `TaxCalculator`); perhitungan bulanan dikerjakan di fase pajak/tutup buku.
- Tarif bawaan **wajib diverifikasi konsultan pajak klien** sebelum produksi (PRD 9). Peringatan ini tampil di halaman Tarif & Pengaturan Pajak.
- **Status:** disetujui pemilik proyek.

### D-038 · Cara kerja `TaxCalculator` (PRD 9.3)
- Pajak dihitung **sekali per dokumen** dari total DPP baris yang kena pajak, lalu dibagi ke baris untuk rincian laporan.
- Pembagian proporsional (`ProportionalAllocator`): setiap bagian dibulatkan HALF_UP, lalu **sisa pembulatan masuk baris dengan nilai terbesar**, sehingga jumlah rincian selalu sama persis dengan total dokumen.
- Diskon dokumen dibagi proporsional ke semua baris (kena PPN maupun tidak) dengan skala 2 desimal, setelah diskon baris.
- Exclusive: `PPN = bulat(DPP × tarif × pengali)` dihitung dengan pecahan tepat; DPP pajak tidak dibulatkan dulu. DPP pajak (DPP nilai lain) tetap disimpan 2 desimal untuk faktur pajak.
- PPh dihitung dari DPP baris yang ditandai kena PPh (mis. jasa), bukan dari nilai termasuk PPN. Satu tarif PPh per dokumen.
- Semua hitungan memakai brick/math (desimal/pecahan), tanpa float. Qty × harga dibulatkan HALF_UP ke 2 desimal.
- **Status:** disetujui pemilik proyek (poin 2 & 4).

### D-039 · Harga termasuk PPN (inclusive)
- `DPP = bulat(total / (1 + tarif × pengali))` memakai aturan pembulatan perusahaan, lalu `PPN = total − DPP`. Contoh: Rp 111.000 dengan PPN 12% × 11/12 → DPP 100.000, PPN 11.000; Rp 100.000 → DPP 90.090, PPN 9.910.
- PRD tidak mengatur pembulatan DPP; pilihan ini membuat DPP rupiah penuh dan total tetap sama dengan harga.
- **Status:** disetujui pemilik proyek (poin 3). **Disarankan diverifikasi konsultan pajak** sebelum produksi.

### D-040 · Satuan, konversi, dan kode master
- Satuan bawaan saat onboarding: PCS, BOX, KG, LTR, UNIT, JAM (bisa diubah/ditambah).
- `product_units.ratio` = jumlah satuan dasar dalam satu satuan itu (1 BOX = 12 PCS → rasio 12). Satuan dasar selalu punya baris berasio 1 yang dikelola otomatis; satuan tidak boleh ganda per produk.
- Satuan yang sudah dipakai produk tidak bisa dihapus (cukup dinonaktifkan). Kategori yang masih dipakai produk tidak bisa dihapus.
- Kode pelanggan, supplier, satuan, tarif pajak, dan SKU produk diisi manual, disimpan huruf kapital, unik per perusahaan (data terhapus diabaikan). Nama kategori unik tanpa membedakan huruf besar/kecil.
- Minimum stok hanya untuk produk stok; produk non-stok/jasa disimpan 0.
- **Status:** disetujui pemilik proyek (poin 6 & 8).

### D-041 · Rekening kas & bank
- Rekening baru bisa **membuat akun COA detail** `is_cash_bank` di bawah header aset yang dipilih (induk bawaan mengikuti rekening sejenis, kode disarankan otomatis, lewat `SaveAccountAction`), atau **menautkan** akun kas/bank yang sudah ada.
- Nama dan status aktif rekening adalah milik akun COA. Kode dan induk diubah di Bagan Akun.
- Menghapus rekening hanya menghapus detailnya; akun COA dan saldonya tetap ada. Selama punya detail rekening, akun COA tidak bisa dihapus atau dicabut tanda kas/bank-nya.
- Cabang rekening opsional (kosong = dipakai semua cabang). User yang dibatasi cabang hanya melihat rekening bersama dan rekening cabangnya.
- Onboarding membuat detail untuk akun kas/bank template (Kas Besar, Kas Kecil = kas; Bank = bank). Template COA kini menandai jenisnya (`cash_bank_type`).
- Hak akses: kelola = `coa.manage` (Owner & Akuntan), karena membuat/mengubah akun COA; lihat = `cash.view` atau `coa.manage`. PRD 5 tidak mengatur baris ini, jadi dipilih opsi paling aman.
- **Status:** disetujui pemilik proyek (poin 5). Hak akses kelola adalah asumsi; bisa diperluas ke Admin bila diminta.

### D-042 · Lain-lain Fase 3
- Model ditempatkan di domain yang sudah ada: `Sales` (pelanggan), `Purchasing` (supplier), `Inventory` (produk, kategori, satuan), `CashBank` (rekening), `Tax` (tarif, pengaturan, kalkulator). Aturan pilihan akun & kode bersama di `app/Domain/Shared`.
- Hak akses: master pelanggan/supplier/produk/kategori/satuan → `master.view` / `master.manage` (Kasir lihat saja); Tarif Pajak → dikelola `tax.manage`, dilihat peran dengan `master.view`; Pengaturan Pajak → `tax.manage`.
- Batas kredit pelanggan kosong = tanpa batas. Peringatan/blokir batas kredit dikerjakan di fase penjualan (PRD 7.2).
- Hapus pelanggan, supplier, produk, dan tarif pajak memakai soft delete. Pemeriksaan "sudah dipakai transaksi" ditambahkan di fase transaksi terkait.
- Perusahaan yang dibuat sebelum Fase 3 dilengkapi dengan `php artisan lumbungos:sync-company-defaults` (idempoten).
- `App\Filament\Support\DomainAction::run()` menampilkan pelanggaran aturan bisnis sebagai notifikasi, juga di aksi tabel dan modal.

## Fase 4 — Persediaan (6 Des 2026)

### D-043 · Presisi biaya rata-rata
- Rata-rata tertimbang bergerak (PRD 7.6): `avg = (nilai lama + nilai masuk) / (qty lama + qty masuk)`.
- Biaya rata-rata dan biaya per unit disimpan 6 desimal (`DECIMAL(20,6)`, HALF_UP); nilai rupiah 2 desimal; qty 4 desimal. Semua hitungan memakai brick/math, tanpa float.
- Biaya barang keluar = `bulat(qty × avg, 2)`. Bila barang keluar menghabiskan stok, biaya = **seluruh sisa nilai**, sehingga tidak ada sisa sen (contoh 3 unit senilai Rp 1.000 → 333,33 + 333,33 + 333,34).
- Nilai sisa stok positif tidak boleh menjadi negatif karena pembulatan (biaya dibatasi sisa nilai).
- **Status:** disetujui pemilik proyek.

### D-044 · Saldo awal stok
- Saldo awal stok per gudang adalah dokumen penyesuaian berjenis `opening` (nomor ADJ), selalu barang masuk dengan biaya per satuan wajib.
- Jurnal: (D) Persediaan, (K) Saldo Awal Ekuitas (`opening_balance_equity`, 3-9000).
- Hak akses sama dengan saldo awal akun (D-032): dibuat/diposting Owner & Akuntan (`inventory.manage` + `journal.create`/`journal.post`), dilihat dengan `inventory.view` + `journal.view`. Admin tidak melihat menu ini.
- **Status:** disetujui pemilik proyek.

### D-045 · Status dokumen persediaan
- Dokumen persediaan (penyesuaian, saldo awal, transfer, opname) berstatus `draft` → `posted`. Draft boleh diubah/dihapus; dokumen posted final.
- Nomor dokumen diambil saat posting (bukan saat draft).
- Void dokumen persediaan (jurnal pembalik + mutasi balik) dikerjakan di Fase 8 bersama void dokumen lain.
- **Status:** disetujui pemilik proyek.

### D-046 · Transaksi mundur (backdate) & hitung ulang
- Mutasi dihitung terhadap posisi stok **pada tanggalnya** (ledger `stock_movements`, urut tanggal lalu id). Transaksi mundur hanya boleh di periode terbuka.
- Bila ada mutasi bertanggal lebih baru, saldo qty & nilai langsung disesuaikan dan job `RecalculateAverageCostJob` diantrekan (setelah commit). Job menghitung ulang semua mutasi produk-gudang sejak tanggal itu.
- Perubahan biaya barang keluar dibukukan sebagai **jurnal koreksi per dokumen asal**, bertanggal sama dengan mutasi yang berubah, dengan akun lawan dari dokumen asalnya (disimpan di mutasi). Nomor JV sendiri, `reference` = nomor dokumen asal.
- Transfer masuk mengikuti biaya transfer keluarnya, sehingga gudang tujuan ikut dihitung ulang (berantai).
- Antrean tercatat di `inventory_recalculations` (pending/running/done/failed). Bila gagal (mis. periode mutasi sesudahnya sudah ditutup), tidak ada yang berubah, status `failed`, dan kesalahan dicatat di log aktivitas.
- **Status:** disetujui pemilik proyek.

### D-047 · Jurnal persediaan & cabang per baris jurnal
- Jurnal dokumen persediaan mendapat nomor JV sendiri; `reference` = nomor dokumen; `source` = dokumen; asal `document`.
- Penyesuaian & opname: Persediaan vs **Selisih Persediaan** (`inventory_adjustment`, 5-2000). Akun persediaan: override produk → kategori → default `inventory` (D-035).
- Transfer satu cabang: **tanpa jurnal** (nilai pindah antar gudang dalam satu akun dan satu cabang).
- Transfer antar cabang: (D) Persediaan cabang tujuan, (K) Persediaan cabang asal. Untuk itu baris jurnal kini bisa membawa `branch_id` sendiri (`JournalLineData::$branchId`); bila kosong tetap memakai cabang header.
- Baris jurnal digabung per akun dan cabang.
- **Status:** disetujui pemilik proyek.

### D-048 · Biaya masuk & stok minus
- Penyesuaian masuk tanpa biaya memakai biaya rata-rata per tanggal dokumen; bila produk belum punya biaya rata-rata, biaya wajib diisi. Biaya diisi per satuan yang dipilih di baris.
- Stok minus **ditolak** secara bawaan, termasuk bila transaksi mundur membuat saldo sesudahnya minus.
- Pengaturan "Izinkan stok minus" (Owner & Admin, `company.update`): barang keluar memakai biaya rata-rata terakhir. Barang masuk saat stok masih minus memakai rumus PRD yang sama, `(nilai + nilai masuk) / (qty + qty masuk)`, bila qty baru > 0; bila qty baru masih ≤ 0, rata-rata = biaya per unit barang masuk.
  - Catatan: ini sedikit berbeda dari kalimat rencana awal ("rata-rata diambil dari biaya masuk saat stok kembali positif"). Rumus PRD dipilih agar nilai persediaan tetap sama dengan jumlah mutasi. Contoh: stok −3 (nilai −3.000), masuk 5 @1.200 → qty 2, nilai 3.000, rata-rata 1.500.
- **Status:** disetujui pemilik proyek, termasuk rumus PRD untuk barang masuk saat stok minus.

### D-049 · Stok opname
- Tombol "Isi stok sistem" mengisi baris dengan semua produk stok aktif yang pernah bermutasi di gudang itu (sampai tanggal opname), stok fisik awal = stok sistem.
- Saat posting, stok sistem **dihitung ulang** per tanggal opname (termasuk mutasi di tanggal yang sama). Selisih = fisik − sistem: lebih → barang masuk, kurang → barang keluar, dengan biaya rata-rata.
- Biaya per satuan bisa diisi manual; wajib bila produk belum punya biaya rata-rata dan selisihnya lebih.
- **Status:** disetujui pemilik proyek.

### D-050 · Satuan di dokumen persediaan
- Satuan baris penyesuaian/transfer dipilih dari konversi produk; disimpan qty, rasio, dan qty satuan dasar. Mutasi selalu dalam satuan dasar.
- Opname memakai satuan dasar saja.
- Hanya produk bertipe `stock` dan aktif yang bisa dipakai.
- **Status:** disetujui pemilik proyek.

### D-051 · Konkurensi
- Setiap mutasi mengunci baris `stock_balances` produk-gudang (`lockForUpdate`, baris dibuat dulu dengan `INSERT … ON CONFLICT DO NOTHING`). Dokumen berbaris banyak mengunci semua saldo terlebih dulu, urut produk lalu gudang, untuk mencegah deadlock.
- Test konkurensi (`tests/Concurrency`) menjalankan dua proses PHP terpisah yang mengeluarkan barang bersamaan; tanpa kunci test ini gagal (sudah dibuktikan).
- Test ini memakai `DatabaseTruncation` (data harus benar-benar di-commit) dan menjalankan `migrate:fresh --seed` sesudahnya agar test lain tetap bersih. `phpunit.xml` kini memakai `memory_limit` 512M karena suite berurutan melewati 128M.
- **Status:** keputusan teknis.

### D-052 · Saldo Stok & Kartu Stok
- Halaman Saldo Stok (qty, biaya rata-rata, nilai, filter gudang & di bawah minimum) dan Kartu Stok (saldo awal, mutasi, saldo berjalan, saldo akhir; nomor menuju dokumen) dibuat sekarang secara sederhana. Ekspor Excel/PDF di Fase 11.
- **Status:** disetujui pemilik proyek.

### D-053 · Hak akses persediaan
- `inventory.view` / `inventory.manage`: Owner, Admin, Akuntan. Kasir tidak punya akses.
- Gudang dibatasi cabang yang boleh diakses user. Transfer terlihat bila user punya akses ke cabang asal **atau** tujuan, tetapi hanya bisa dibuat/diubah/diposting bila punya akses ke **keduanya**. Gudang asal dan tujuan harus berbeda.
- Pengaturan Persediaan: `company.update` (Owner & Admin).
- **Status:** disetujui pemilik proyek.

## Fase 5 — Penjualan & Piutang

### D-054 · Tanpa SO dan tanpa layar POS
- Pertanyaan terbuka PRD 17 no. 1–2 dijawab dengan default PRD: langsung faktur (SO di v1.1) dan kasir memakai **faktur tunai sederhana**, bukan layar POS khusus.
- **Status:** disetujui pemilik proyek.

### D-055 · Diskon dicatat neto
- Pendapatan = DPP setelah diskon baris dan diskon faktur. Akun 4-1200 (Potongan Penjualan) tidak dipakai jurnal otomatis.
- Diskon baris: persen (dibulatkan HALF_UP ke sen) atau nominal; diskon tidak boleh melebihi nilai baris.
- **Status:** disetujui pemilik proyek.

### D-056 · PPh 23 dipotong pelanggan
- Di faktur kredit, PPh hanya **perkiraan**: piutang tetap sebesar total faktur.
- Nilai final dicatat saat penerimaan per faktur (bisa diubah): (D) Kas/Bank = uang diterima, (D) Pajak Dibayar di Muka = PPh, (K) Piutang = nominal pelunasan.
- Di faktur tunai, PPh langsung dicatat saat posting: (D) Kas/Bank = total − PPh, (D) Pajak Dibayar di Muka = PPh.
- **Status:** disetujui pemilik proyek.

### D-057 · Faktur tunai
- (D) rekening kas/bank yang dipilih; faktur langsung lunas, tanpa dokumen penerimaan terpisah.
- Rekening harus aktif dan berstatus bersama (tanpa cabang) atau milik cabang gudang faktur.
- **Status:** disetujui pemilik proyek.

### D-058 · Harga, satuan, dan baris jasa
- Harga bawaan = harga jual produk × rasio satuan (bisa diubah).
- Baris jasa/non-stok tidak membuat mutasi stok.
- PPh dipotong hanya dihitung dari baris jasa.
- **Status:** disetujui pemilik proyek.

### D-059 · Penerimaan pembayaran & uang muka pelanggan
- Satu penerimaan (RCV) boleh melunasi beberapa faktur, sebagian atau penuh. Pelunasan per faktur tidak boleh melebihi sisa piutangnya, dan tanggal penerimaan tidak boleh sebelum tanggal faktur.
- Uang yang tidak dialokasikan → (K) Uang Muka Pelanggan 2-1700.
- "Alokasikan uang muka" di halaman penerimaan/retur: (D) Uang Muka Pelanggan / (K) Piutang pada **tanggal alokasi**. Tanggal itu tidak boleh sebelum tanggal sumber uang muka maupun tanggal faktur.
- **Status:** disetujui pemilik proyek.

### D-060 · Status pembayaran
- `payment_status` disimpan: belum bayar / sebagian / lunas. "Lewat tempo" dihitung saat ditampilkan (posted, sisa > 0, jatuh tempo < hari ini).
- Status mengikuti **uang yang diterima**. Retur hanya mengurangi sisa piutang: faktur yang diretur sebagian tanpa pembayaran tetap "belum bayar", dan menjadi "lunas" bila sisanya nol. (Keputusan implementasi.)
- **Status:** disetujui pemilik proyek.

### D-061 · Retur penjualan
- Retur wajib merujuk faktur posted (bukan saldo awal). Qty per baris ≤ qty terjual − qty yang sudah diretur, dalam satuan baris faktur. Baris dengan qty kosong/nol dilewati.
- Nilai: DPP & PPN proporsional; retur atas seluruh sisa memakai sisa nilai agar tidak ada selisih sen.
- Jurnal: (D) Retur Penjualan 4-1100 = DPP, (D) PPN Keluaran = PPN; (K) Piutang sampai sisa piutang faktur, kelebihannya (K) Uang Muka Pelanggan.
- Barang stok masuk kembali dengan HPP faktur asal: (D) Persediaan / (K) HPP.
- Pengembalian uang tunai ke pelanggan → Fase 7.
- **Status:** disetujui pemilik proyek.

### D-062 · Saldo awal piutang
- Per faktur lama: jenis faktur `opening`, tanpa baris dan pajak. Jurnal (D) Piutang / (K) Saldo Awal Ekuitas.
- Hanya Owner & Akuntan (butuh `journal.create`/`journal.post`), sama seperti D-044.
- **Status:** disetujui pemilik proyek.

### D-063 · Batas kredit
- Diperiksa saat memposting faktur **kredit**: sisa piutang pelanggan + total faktur baru dibandingkan dengan batas kredit. Batas kosong = tanpa batas.
- Bawaan: peringatan di modal posting, posting tetap jalan. Pengaturan `sales.block_over_credit_limit` (Pengaturan Penjualan, `company.update`) mengubahnya menjadi blokir. Perubahan pengaturan tercatat di log aktivitas.
- **Status:** disetujui pemilik proyek.

### D-064 · Akun jurnal penjualan
- Piutang: akun override pelanggan → akun default.
- Pendapatan & HPP: produk → kategori → akun default.
- Akun tarif pajak dipakai hanya bila tipenya cocok dengan sisi penjualan (PPN Keluaran = kewajiban, PPh dipotong = aset); selain itu akun default.
- Baris jurnal piutang dan uang muka menyimpan partner = pelanggan. Kartu piutang dibaca dari buku besar (akun piutang + partner), bukan dari tabel faktur.
- **Status:** disetujui pemilik proyek.

### D-065 · Pajak di faktur penjualan
- Dihitung per dokumen dengan `TaxCalculator`, dan dihitung ulang saat posting dengan tarif yang berlaku pada tanggal faktur.
- Harga termasuk/tidak termasuk PPN dan tarif PPN bawaan diambil dari pengaturan pajak, bisa diubah per faktur. Perusahaan non-PKP tidak memungut PPN.
- Nomor & tanggal faktur pajak diisi manual. Rincian pajak disimpan di `document_taxes`.
- **Status:** disetujui pemilik proyek.

### D-066 · Hak akses penjualan
- `sales.view/create/post`: Owner, Admin, Akuntan, Kasir. Dokumen dibatasi cabang (kasir hanya cabangnya). Kartu & umur piutang memakai `sales.view` dengan cabang yang boleh diakses.
- Draft boleh diubah/dihapus; dokumen posted final. Void → Fase 8.
- **Status:** disetujui pemilik proyek.

### D-067 · PDF faktur
- dompdf, A4. Logo perusahaan bila ada, selain itu logo mono LumbungOS, disematkan sebagai data URI (tanpa akses jaringan).
- Font: Inter belum dibundel untuk dompdf, jadi PDF memakai DejaVu Sans sebagai cadangan. Warna utama #0F3D3E.
- **Status:** keputusan teknis, disetujui pemilik proyek.

### D-068 · Data demo penjualan
- Toko Maju Jaya di data demo diset **PKP** agar PPN terlihat di faktur demo. Ini hanya data demo, bukan aturan.
- **Status:** keputusan teknis, disetujui pemilik proyek.

### D-069 · Lingkup dokumen pembelian
- Tidak ada Purchase Order dan tidak ada faktur pembelian tunai. Pembelian tunai dicatat sebagai faktur pembelian (BILL) lalu pembayaran (PAY) di hari yang sama.
- Enum status dokumen (`SalesDocumentStatus`) dan status bayar (`PaymentStatus`) dari penjualan dipakai juga di pembelian.
- **Status:** disetujui pemilik proyek.

### D-070 · Jurnal faktur pembelian
- (D) Persediaan atau Beban = DPP + biaya tambahan (+ PPN bila dikapitalisasi).
- (D) PPN Masukan.
- (K) Utang PPh (partner = supplier).
- (K) Utang Usaha = total − PPh (partner = supplier).
- Kartu utang dibaca dari buku besar (akun utang + partner supplier).
- **Status:** disetujui pemilik proyek.

### D-071 · Akun beban pembelian non-stok
- Urutan pencarian akun: akun beban produk → `expense_account_id` kategori → pemetaan baru `purchase_expense` (bawaan 6-9000 Beban Lain-lain, bisa diubah di Pemetaan Akun).
- Akibatnya 6-9000 kini menjadi akun sistem (`is_system`) dan tidak bisa dihapus.
- **Status:** disetujui pemilik proyek.

### D-072 · PPN pembelian
- PPN Masukan hanya bila supplier PKP. Bila perusahaan non-PKP, PPN dikapitalisasi ke nilai perolehan barang/beban (`vat_capitalized`), bukan ke PPN Masukan.
- Harga termasuk/tidak termasuk PPN bawaan dari pengaturan pajak, bisa diubah per faktur. Nomor faktur pajak supplier diisi manual.
- PPh dipotong hanya untuk baris jasa (tarif PPh 23/PPh 4(2)), dicatat sebagai utang PPh.
- **Status:** disetujui pemilik proyek.

### D-073 · Biaya tambahan (ongkir)
- Dialokasikan proporsional terhadap DPP baris. Sisa pembulatan masuk ke baris dengan DPP terbesar.
- Tidak dikenai PPN maupun PPh.
- **Status:** disetujui pemilik proyek.

### D-074 · Harga beli terakhir
- Harga bawaan di form = `last_purchase_price` × rasio satuan.
- Saat posting, `last_purchase_price` = DPP baris / qty dasar.
- Faktur bertanggal mundur tidak menimpa harga bila sudah ada faktur posted yang lebih baru.
- **Status:** disetujui pemilik proyek.

### D-075 · Retur pembelian
- Wajib merujuk faktur asal. Hanya barang; baris jasa ditolak.
- Stok keluar dengan biaya rata-rata saat itu.
- Jurnal: (D) Utang sampai sebesar sisa utang faktur, kelebihannya ke (D) Uang Muka Pembelian 1-1600; (K) PPN Masukan (kecuali dikapitalisasi); (K) Persediaan sebesar biaya rata-rata; selisih ke 5-2000 Selisih Persediaan.
- Baris non-stok: kredit akun beban baris asal.
- Biaya tambahan tidak dikembalikan.
- Gudang retur harus milik cabang faktur.
- **Status:** disetujui pemilik proyek.

### D-076 · Saldo awal utang
- Per faktur lama: jenis faktur `opening`, jurnal (D) 3-9000 Saldo Awal Ekuitas / (K) Utang Usaha.
- Hanya Owner & Akuntan (butuh hak jurnal), sama seperti D-062.
- **Status:** disetujui pemilik proyek.

### D-077 · Pembayaran supplier & uang muka
- Satu pembayaran bisa untuk banyak faktur dan sebagian. Kelebihan bayar menjadi uang muka pembelian (1-1600).
- Aksi "Alokasikan uang muka" (dari pembayaran atau retur): (D) Utang / (K) Uang Muka Pembelian.
- Akun kas/bank harus akun bersama atau milik cabang yang sama.
- Status bayar disimpan; lewat tempo dihitung saat tampil. Umur utang dihitung per tanggal.
- **Status:** disetujui pemilik proyek.

### D-078 · Model & hak akses pembelian
- `SupplierPayment` adalah subclass `Payment` (tabel `payments`) dengan global scope `type = pay`, agar `PurchaseDocumentPolicy` berlaku terpisah dari penerimaan penjualan.
- `purchase.*`: Owner, Admin, Akuntan, dibatasi cabang. Kasir tidak punya akses pembelian.
- Faktur pembelian tidak punya PDF.
- **Status:** disetujui pemilik proyek.

### D-079 · Tabel & alur transaksi kas
- Satu tabel `cash_transactions` (jenis `in`/`out`/`transfer`) plus `cash_transaction_lines`, sesuai PRD 13. Model `CashIn`, `CashOut`, dan `CashTransfer` adalah subclass dengan global scope `type`, sehingga resource dan policy terpisah per jenis.
- Penomoran CI/CO/TRF per cabang header (transfer: cabang asal).
- Alur draft → posting. Draft boleh diubah/dihapus; dokumen posted final. Void → Fase 8.
- Saat posting, pajak kas keluar dihitung ulang dengan tarif yang berlaku pada tanggal transaksi; rincian pajak disimpan di `document_taxes`.
- **Status:** disetujui pemilik proyek.

### D-080 · Kas masuk
- Jurnal: (D) Kas/Bank = total, (K) akun per baris.
- Header: tanggal, cabang, rekening, pelanggan (opsional), "diterima dari" (teks bebas), referensi, catatan.
- Kas masuk **tanpa pajak**. Penjualan kena PPN tetap lewat faktur penjualan.
- **Status:** disetujui pemilik proyek.

### D-081 · Kas keluar dengan pajak
- Jurnal: (D) akun per baris = DPP (+ PPN bila dikapitalisasi), (D) PPN Masukan, (K) Utang PPh, (K) Kas/Bank = DPP + PPN − PPh.
- PPN mengikuti aturan faktur pembelian (D-072): hanya bila supplier PKP; bila perusahaan non-PKP, PPN dibebankan ke akun baris. Termasuk/tidak termasuk PPN bawaan dari pengaturan pajak.
- PPh dipotong per dokumen dari baris yang dicentang "PPh". Tarif yang bisa dipilih: PPh 23, PPh 4(2), dan **PPh 21 sebagai tarif tetap** dari `tax_rates`, tanpa perhitungan progresif. Tarif PPh 21 tidak ada di tarif bawaan PRD 9.2; perusahaan menambahkannya sendiri di Tarif Pajak.
- Supplier wajib diisi bila ada PPN atau PPh (untuk laporan pajak & bukti potong). Baris jurnal PPN dan PPh membawa partner = supplier.
- **Status:** disetujui pemilik proyek, termasuk PPh 21 tarif tetap.

### D-082 · Akun yang boleh dipakai di baris kas masuk/keluar
- Akun detail aktif, kecuali: akun kas/bank (pakai Transfer); Piutang, Utang Usaha, Persediaan beserta override di pelanggan/kategori/produk; Uang Muka Pelanggan & Uang Muka Pembelian (lewat pengembalian uang muka, D-085); Laba Tahun Berjalan.
- Diperiksa di domain (`CashAccounts`) dan disaring di pilihan form.
- **Status:** disetujui pemilik proyek.

### D-083 · Cabang & hak akses kas
- `cash.view/create/post`: Owner, Admin, Akuntan, Kasir (PRD 5).
- Rekening harus rekening bersama atau milik cabang dokumen (konsisten dengan D-041/D-077). User yang dibatasi cabang hanya memakai cabangnya.
- Lihat dokumen: cukup salah satu cabang dokumen (transfer antar cabang terlihat di cabang tujuan). Ubah/hapus/posting: user harus mengakses **semua** cabang dokumen. Jadi kasir boleh transfer bila asal dan tujuan sama-sama cabangnya.
- Periode tertutup ditolak.
- **Status:** disetujui pemilik proyek.

### D-084 · Transfer kas/bank
- Jurnal: (D) rekening tujuan [cabang tujuan] / (K) rekening asal [cabang asal]. Biaya admin opsional: (D) Beban Administrasi Bank (`bank_charges`, 6-6000) / (K) rekening asal, di cabang asal.
- Transfer antar cabang tidak memakai akun antar-cabang (pola sama dengan transfer stok, D-047); setiap baris jurnal membawa cabangnya sendiri.
- Rekening asal ≠ tujuan. Cabang tujuan kosong = cabang asal.
- **Status:** disetujui pemilik proyek.

### D-085 · Pengembalian uang muka secara tunai
- Uang muka pelanggan (sisa penerimaan atau retur penjualan) → **kas keluar (CO)**: (D) Uang Muka Pelanggan 2-1700 / (K) Kas/Bank.
- Uang muka pembelian (sisa pembayaran supplier atau retur pembelian) → **kas masuk (CI)**: (D) Kas/Bank / (K) Uang Muka Pembelian 1-1600.
- Aksi "Kembalikan uang muka" di halaman dokumen sumber, langsung diposting, merujuk dokumen sumber (`source`). Nilai ≤ sisa uang muka; tanggal ≥ tanggal sumber; rekening cabang sumber atau bersama. Sisa uang muka sumber berkurang.
- Butuh `cash.create` + `cash.post` dan akses lihat dokumen sumber.
- **Status:** disetujui pemilik proyek.

### D-086 · Data master yang sudah dipakai transaksi
- Pelanggan, supplier, produk, tarif pajak, dan rekening kas/bank tidak bisa dihapus bila sudah dirujuk dokumen (draft maupun posted), baris jurnal (partner), atau mutasi stok (`MasterUsageService`). Cukup dinonaktifkan.
- Tombol hapus tarif pajak disembunyikan bila tarif sudah dipakai.
- **Status:** disetujui pemilik proyek.

### D-087 · Void dokumen: aturan umum
- Semua dokumen transaksi (faktur, retur, dan penerimaan penjualan; faktur, retur, dan pembayaran pembelian; kas masuk/keluar/transfer; penyesuaian stok termasuk saldo awal, transfer, dan opname; saldo awal piutang/utang) bisa di-void bila berstatus **posted**. Draft cukup dihapus.
- Alasan wajib (maks. 255 karakter). Hanya pemegang `journal.void` (Owner & Akuntan, PRD 5) yang bisa mengakses **semua** cabang dokumen. Mode baca-saja menolak void.
- Semua jurnal posted milik dokumen (jurnal asli dan jurnal koreksi HPP) dibalik dengan `JournalService::reverse`, bertanggal sama dengan jurnal aslinya.
- **Periode tertutup: void ditolak** (default PRD 8, sama dengan D-027). Tidak ada void bertanggal hari ini.
- Dokumen berstatus `void` dengan `void_reason`, `voided_at`, `voided_by`. Nomor tetap terpakai. CHECK di database memastikan status `void` selalu punya alasan dan waktu.
- Dokumen void tidak dihitung di piutang/utang, umur, kartu, dan saldo (semua laporan memakai status `posted` atau buku besar yang sudah berisi jurnal pembalik).
- Rincian pajak dokumen (`document_taxes`) tidak dihapus. Laporan pajak (Fase 11) wajib menyaring dokumen berstatus `posted`.
- Harga beli terakhir produk tidak dikembalikan saat faktur pembelian di-void (informasi saja, tidak memengaruhi akuntansi).
- **Status:** disetujui pemilik proyek.

### D-088 · Urutan void (dokumen turunan dulu)
- Faktur penjualan/pembelian ditolak bila masih punya pelunasan posted (penerimaan/pembayaran atau alokasi uang muka) atau retur posted. Pesan menyebut nomor dokumen yang harus di-void dulu.
- Penerimaan, pembayaran supplier, dan retur ditolak bila uang muka hasil dokumen itu sudah dialokasikan ke faktur atau dikembalikan tunai (sisa uang muka ≠ uang muka awal).
- Void penerimaan/pembayaran: alokasi pelunasannya ditandai batal (`is_posted = false`, `voided_at`), lalu sisa piutang/utang faktur dihitung ulang.
- Void retur: qty retur di baris faktur dikurangi, sisa piutang/utang faktur dihitung ulang.
- Void kas pengembalian uang muka: sisa uang muka dokumen sumber bertambah kembali.
- **Status:** disetujui pemilik proyek.

### D-089 · Void alokasi uang muka
- Alokasi uang muka (dari penerimaan, retur penjualan, pembayaran supplier, atau retur pembelian) ke faktur bisa di-void sendiri lewat aksi "Void alokasi uang muka" di halaman dokumen sumbernya.
- Jurnal alokasi dibalik bertanggal sama, sisa uang muka sumber bertambah, sisa faktur dihitung ulang. Periode tanggal alokasi harus terbuka.
- Tanpa fitur ini faktur yang dilunasi dari uang muka tidak akan pernah bisa di-void.
- **Status:** disetujui pemilik proyek.

### D-090 · Void dokumen stok: mutasi pembalik
- Mutasi stok tidak dihapus. Void menulis mutasi baru bertipe `void` (`reversed_movement_id` → mutasi asli, unik) bertanggal sama, arah berlawanan, dan **bernilai sama persis** dengan mutasi aslinya. Qty dan nilai persediaan kembali seperti sebelum dokumen ada.
- Mutasi dibalik urut id terbalik (transfer masuk di gudang tujuan dibalik sebelum transfer keluarnya).
- Pembalik barang masuk (pembelian, retur penjualan, penyesuaian/opname masuk, transfer masuk) ditolak bila stoknya sudah terpakai sehingga saldo menjadi minus, kecuali pengaturan "izinkan stok minus" aktif. Pasangan mutasi asli + pembaliknya diabaikan saat mencari saldo terendah sesudahnya.
- Bila ada mutasi bertanggal sesudahnya, biaya rata-rata dihitung ulang (job antrean D-046). Saat dihitung ulang, pembalik mengikuti nilai baru mutasi aslinya, sehingga koreksi HPP dokumen yang di-void saling meniadakan. Mutasi dokumen lain di tanggal yang lebih akhir dihitung seolah dokumen itu tidak pernah ada; mutasi lain di **tanggal yang sama** yang diposting di antara dokumen asli dan void-nya tetap melihat dokumen itu (batas yang disengaja, sejalan dengan urutan ledger tanggal + id).
- **Status:** disetujui pemilik proyek.

### D-091 · Audit log
- spatie/laravel-activitylog dengan model `App\Domain\Audit\Models\Activity`: kolom `company_id` (diisi dari subjek atau perusahaan aktif) dan CompanyScope gagal-tertutup, sehingga log terisolasi per tenant.
- Model header master & dokumen memakai trait `LogsModelActivity`: event dibuat/diubah/dihapus, hanya kolom yang berubah, nilai sebelum & sesudah disimpan **mentah dari database** (uang = desimal string, tanpa float). Kolom `created_at`, `updated_at`, `company_id`, dan kata sandi tidak dicatat.
- Perubahan status draft → posted dicatat sebagai event **Diposting**; ke void (atau alokasi yang dibatalkan) sebagai **Di-void**, lengkap dengan alasannya.
- Baris dokumen tidak dicatat per baris; jumlah barisnya disimpan di properti `lines_count`.
- Tutup/buka periode belum ada; model `Period`/`FiscalYear` sudah tercatat otomatis sehingga perubahan statusnya di Fase 10 ikut terekam.
- Halaman **Pengaturan → Log Audit** hanya-baca (`audit.view`: Owner, Admin, Akuntan; Kasir tidak): filter tanggal, user, aktivitas, modul; rincian tabel sebelum → sesudah.
- Log **disimpan tanpa batas**: perintah `activitylog:clean` tidak dijadwalkan.
- **Status:** disetujui pemilik proyek.

### D-092 · Impor Excel: alur, validasi, dan batas
- Jenis: COA, pelanggan, supplier, produk, saldo awal akun, saldo awal piutang, saldo awal utang, saldo awal stok, jurnal umum. Template `.xlsx` berisi sheet **Data** (header, kolom wajib bertanda `*`, satu baris contoh bercetak miring, sel berformat teks) dan sheet **Petunjuk**.
- File `.xlsx` atau `.csv`, maks. **10 MB** dan **5.000 baris** data (`config/import.php`). Jenis file dicek dari **ekstensi** di domain action, bukan MIME dari browser, karena MIME CSV tidak konsisten antar-browser/OS.
- Angka dibaca sebagai teks lalu ke desimal string (`brick/money`), tidak pernah lewat float. Tanggal `DD/MM/YYYY`, `DD-MM-YYYY`, atau `YYYY-MM-DD` (sel tanggal Excel dibaca sebagai tanggal). Nilai enum boleh kode atau labelnya.
- Unggah = **pratinjau kering** (semua baris divalidasi di dalam transaksi yang selalu di-rollback); batch berstatus `validated` dengan daftar error per baris & kolom dan file error yang bisa diunduh (kolom template + "Kesalahan"). Proses sebenarnya dijalankan lewat tombol **Proses** → job antrean `ProcessImportJob`.
- Data master (COA, pelanggan, supplier, produk) disimpan **per baris**: baris valid tersimpan, baris error dilewati dan masuk file error. Jurnal & semua saldo awal **atomik**: satu error saja → seluruh file di-rollback, status `failed`.
- Kode yang sudah ada = **error**, tidak menimpa data. Konversi satuan produk tidak ikut diimpor (diatur di form produk).
- Jurnal dikelompokkan per `no_bukti` (tanggal & cabang harus sama dalam satu bukti, wajib seimbang). Default disimpan **draft**; opsi "langsung posting" butuh izin `journal.post`. Saldo awal akun dikelompokkan per cabang, saldo awal stok per gudang; tanggal saldo awal dipilih di form.
- **Status:** disetujui pemilik proyek.

### D-093 · Hak akses impor
- Impor Excel butuh `import.run` **dan** izin membuat data tujuannya (mis. impor pelanggan butuh izin kelola pelanggan, saldo awal stok butuh izin saldo awal stok). Jenis impor yang tidak diizinkan tidak muncul di pilihan; riwayat batch hanya bisa dilihat bila user berhak atas jenis itu.
- Impor mutasi bank & profil impor: `import.run`. Pencocokan, buat transaksi dari mutasi, aturan bank, dan rekonsiliasi: `bank.reconcile`; "buat transaksi" juga butuh izin buat & posting dokumen yang dibuat.
- **Status:** disetujui pemilik proyek.

### D-094 · Profil impor bank & deteksi duplikat
- Profil menyimpan mapping per huruf kolom: baris mulai, format tanggal, kolom keterangan (bisa lebih dari satu), mode nominal (`split` debit/kredit, `signed` satu kolom bertanda, `flag` nominal + kolom penanda D/K), kolom saldo, pemisah desimal, dan delimiter CSV.
- Profil bawaan "Format umum LumbungOS", "BCA (CSV)", "Mandiri (CSV)", "BRI (CSV)", "BNI (CSV)" dibuat saat setup perusahaan dan ditandai **perlu diverifikasi** dengan contoh file nyata klien (PRD 10.2). Bisa disalin & disesuaikan. Perusahaan yang sudah ada sebelum fase ini tidak otomatis mendapat preset (hanya langkah setup perusahaan baru).
- Baris tanpa tanggal valid atau bernominal nol dilewati (nomor barisnya dilaporkan). Nominal yang tidak terbaca menggagalkan seluruh file.
- Hash duplikat = sha256(akun bank | tanggal | masuk | keluar | keterangan dinormalisasi | saldo | **urutan kemunculan**). Urutan kemunculan membuat dua transaksi identik di hari yang sama tetap tersimpan dua-duanya, sedangkan file yang sama diunggah ulang terdeteksi duplikat. File yang seluruhnya duplikat ditolak.
- Rekening koran yang punya baris sudah cocok tidak bisa dihapus.
- **Status:** disetujui pemilik proyek.

### D-095 · Pencocokan mutasi bank
- Kandidat: baris jurnal **posted** di akun bank itu, sisi sesuai arah (masuk = debit, keluar = kredit), nominal sama persis, dan belum dicocokkan ke mutasi lain. Jurnal pembalik (void) dan jurnal saldo awal tidak menjadi kandidat.
- Otomatis: tanggal ±3 hari, pilih yang tanggalnya paling dekat; bila ada lebih dari satu kandidat dengan jarak sama, dibiarkan untuk dicocokkan manual.
- Manual: pilih kandidat (tanpa batas tanggal), atau **buat transaksi** (kas masuk/keluar, penerimaan pelanggan, pembayaran supplier) yang langsung diposting dan dicocokkan (status `created`). Bisa diabaikan, dibatalkan pengabaiannya, atau dilepas.
- Bila jurnal yang dicocokkan kemudian di-void, kecocokannya dilepas otomatis saat pencocokan otomatis atau laporan rekonsiliasi berikutnya.
- Aturan bank: keterangan mengandung kata kunci (tanpa beda huruf besar/kecil) + arah → saran akun lawan; prioritas terkecil menang.
- **Status:** disetujui pemilik proyek.

### D-096 · Laporan rekonsiliasi bank
- Saldo bank per tanggal: dari saldo baris terakhir rekening koran pada/sebelum tanggal itu, atau diisi manual.
- Saldo buku: saldo akun di buku besar sampai tanggal itu (semua cabang).
- Saldo bank disesuaikan = saldo bank − mutasi bank masuk belum tercatat + mutasi bank keluar belum tercatat + setoran buku belum di bank − pengeluaran buku belum di bank. Selisih = saldo disesuaikan − saldo buku.
- "Bank belum di buku" = baris `unmatched` sampai tanggal itu (baris diabaikan tidak dihitung). "Buku belum di bank" = kandidat jurnal yang belum dicocokkan sejak tanggal rekening koran pertama sampai tanggal itu.
- Rekonsiliasi hanya bisa **disimpan bila selisih 0**, satu per akun per tanggal.
- **Status:** disetujui pemilik proyek.

### D-097 · Tutup bulan & buka kembali periode
- Periode ditutup **berurutan** (semua periode sebelumnya, termasuk tahun buku sebelumnya, harus sudah tertutup) dan **baru bisa ditutup setelah berakhir** (akhir periode < hari ini menurut zona waktu perusahaan). Aturan kedua tidak tertulis di PRD; dipilih sebagai opsi paling aman.
- Checklist 🔒 (memblokir): periode sebelumnya tertutup, periode sudah berakhir, tidak ada dokumen/jurnal **draft** bertanggal di periode itu (13 jenis dokumen + jurnal; daftar beserta tautannya ditampilkan, user menghapus/memposting/mengubah tanggalnya sendiri — tidak ada hapus massal), semua jurnal posted/void di periode itu seimbang dan neraca saldo per akhir periode seimbang, tidak ada hitung ulang biaya rata-rata berstatus pending/running dengan tanggal mulai ≤ akhir periode.
- Checklist ⚠️ (peringatan): hitung ulang biaya rata-rata yang **gagal**; rekening bank yang punya mutasi impor tetapi masih ada mutasi belum cocok sampai akhir periode atau belum ada rekonsiliasi tersimpan bertanggal di bulan itu; jurnal PPh Final UMKM bulan itu belum ada (hanya bila skema aktif).
- Tutup: snapshot `period_balances` per cabang per akun (mutasi debit/kredit bulan itu + saldo akhir kumulatif debit − kredit, baris nol tidak disimpan), status `closed`, `closed_at`/`closed_by`.
- Buka kembali: hanya Owner (`period.reopen`), alasan wajib. Semua periode sesudahnya yang tertutup ikut dibuka; snapshot dihapus; `reopened_at/by` dan `reopen_reason` disimpan. Periode di tahun buku yang sudah tutup tahun ditolak sampai tahunnya dibuka kembali.
- Audit log: event **Ditutup** dan **Dibuka kembali** (alasan ikut tercatat) untuk periode dan tahun buku.
- Posting mengambil kunci bersama (`FOR SHARE`) pada baris periode, sedangkan tutup/buka buku mengunci tahun buku & periode (`FOR UPDATE`), sehingga posting dan tutup bulan tidak bisa berjalan bersamaan.
- **Status:** disetujui pemilik proyek.

### D-098 · Tutup tahun & jurnal penutup
- Hanya Owner (`period.close_year`). Syarat: 12 periode tertutup, tahun buku sebelumnya sudah tutup tahun.
- Jurnal penutup (asal `closing`) bertanggal hari terakhir tahun buku, diposting langsung ke periode terakhir walaupun periode itu sudah ditutup (satu-satunya jalur: `JournalService::recordClosing`, tanggal wajib sama dengan akhir periode). Saldo **kumulatif** sampai akhir tahun setiap akun bertipe pendapatan, HPP, beban, pendapatan lain, dan beban lain dinolkan **per cabang**, lawannya Laba Ditahan (akun default `retained_earnings`) di cabang yang sama. Akun nonaktif tetap ikut ditutup.
- Prive ke Modal: pengaturan `accounting.close_drawing_to_capital` (bawaan **nonaktif**, diubah Owner di halaman Tutup Buku). Bila aktif, saldo Prive per cabang dinolkan ke Modal Pemilik dalam jurnal penutup yang sama.
- Akun default baru (di luar daftar PRD 6.3, agar tidak di-hardcode): `tax_expense` → 6-7000, `owner_capital` → 3-1000, `owner_drawing` → 3-2000; perusahaan lama diisi lewat migration.
- Setelah jurnal penutup: snapshot periode terakhir diperbarui, tahun buku dikunci, tahun buku + 12 periode berikutnya dibuat bila belum ada. Tahun tanpa saldo laba rugi ditutup tanpa jurnal penutup.
- Jurnal penutup tidak bisa di-void dari menu Jurnal Umum. **Buka kembali tahun** (Owner, alasan wajib): tahun buku & periode terakhirnya dibuka, jurnal penutup dibalik (jurnal pembalik bertanggal sama); ditolak bila tahun berikutnya sudah punya periode tertutup.
- Catatan Fase 11: laporan Laba Rugi periode yang memuat tanggal akhir tahun harus mengabaikan jurnal asal `closing` (dan pembaliknya), agar laba bulan/tahun itu tidak tampil nol.
- **Status:** disetujui pemilik proyek.

### D-099 · Jurnal PPh Final UMKM bulanan (ASUMSI, wajib diverifikasi konsultan pajak)
- **Omzet bruto** = total **kredit** akun-akun pendapatan yang dipilih di Pengaturan Pajak (bawaan 4-1000 Penjualan dan 4-2000 Pendapatan Jasa) pada jurnal **posted** bertanggal di bulan itu: tanpa PPN, **tidak dikurangi** retur maupun diskon. Jurnal yang di-void, jurnal pembalik, saldo awal, dan jurnal penutup tidak dihitung. Dipilih pemilik proyek (opsi A1).
- Pajak = omzet × tarif PPh Final UMKM yang aktif & berlaku di akhir bulan (master tarif), dibulatkan sesuai pengaturan pembulatan pajak, lalu dibagi ke cabang proporsional terhadap omzet cabang (sisa pembulatan ke cabang omzet terbesar).
- Hasilnya **jurnal draft** (asal `pph_final_umkm`) bertanggal akhir bulan: (D) Beban Pajak (`tax_expense`) dan (K) Utang PPh Final UMKM per cabang. Satu jurnal per bulan: menjalankan ulang menghitung ulang draft yang sama; bila sudah diposting harus di-void dulu. Periode harus masih terbuka. Hak: `journal.create`.
- Draft ini bisa diposting atau dihapus dari menu Jurnal Umum, tetapi **tidak diubah lewat form** jurnal umum (form itu satu cabang, sehingga baris per cabang akan hilang); isinya diperbarui dengan menghitung ulang.
- Akun dasar omzet disimpan di `company_settings` (`tax.pph_final_umkm_revenue_account_ids`), hanya akun detail bertipe pendapatan, wajib diisi bila skema aktif.
- **Status:** disetujui pemilik proyek; definisi omzet wajib diverifikasi konsultan pajak klien sebelum produksi.

### D-100 · Kelompok arus kas akun & sumber saldo laporan
- Kolom baru `accounts.cash_flow_category` (operasi/investasi/pendanaan), bisa diubah per akun di form Bagan Akun. Aturan bawaan (keputusan A): kode 1-2xxx (aset tetap) → investasi; tipe ekuitas dan kode 2-2xxx (utang jangka panjang) → pendanaan; selain itu operasi. Akun baru tanpa pilihan mewarisi kelompok induknya.
- Saldo per tanggal = snapshot `period_balances` periode tertutup terakhir + baris jurnal sesudahnya (`AccountBalanceService`). Snapshot selalu sinkron karena periode tertutup terkunci, buka kembali menghapus snapshot, dan tutup tahun memperbaruinya. Test memastikan hasilnya identik dengan menjumlah `journal_lines` langsung.
- Laba Rugi, Perubahan Ekuitas, dan grafik dasbor tidak menghitung jurnal penutup tahun (asal `closing`) maupun pembaliknya (D-098).
- **Status:** disetujui pemilik proyek.

### D-101 · Neraca
- Laba tahun berjalan dihitung dinamis = laba bersih dari awal tahun buku sampai tanggal neraca. Jurnal penutup yang bertanggal di tahun buku itu dikeluarkan dari saldo, sehingga neraca per 31 Desember tetap menampilkan laba tahun berjalan walau tahun sudah ditutup.
- Laba/rugi tahun lalu yang belum ditutup tampil sebagai baris terpisah "Laba (rugi) tahun lalu belum ditutup" (keputusan B).
- Aset dikelompokkan menurut header tingkat kedua bagan akun (mis. Aset Lancar, Aset Tetap).
- Bila difilter per cabang, selisih dari jurnal yang barisnya dicatat di lebih dari satu cabang (transfer antar cabang, D-047, tanpa akun rekening antar cabang) tampil sebagai baris "Selisih antar cabang" di sisi liabilitas & ekuitas. Untuk semua cabang nilainya selalu nol.
- **Status:** disetujui pemilik proyek (keputusan B); baris selisih antar cabang adalah asumsi penyajian.

### D-102 · Arus kas metode langsung
- Hanya jurnal yang menyentuh akun `is_cash_bank`. Per jurnal, mutasi kas bersih dirinci menurut akun lawan (non-kas), lalu dikelompokkan menurut `cash_flow_category` akun lawan. Positif = kas masuk.
- Pasangan baris non-kas yang sama besar dan berlawanan tanda dalam satu jurnal dibatalkan dulu (mis. HPP ↔ Persediaan pada penjualan tunai), agar rincian tidak menampilkan mutasi yang bukan kas. Total kelompok tidak berubah.
- Pemindahan antar rekening kas/bank tidak dihitung. Saat difilter per cabang, sisa yang tidak terjelaskan akun lawan (pemindahan kas antar cabang) tampil sebagai "Mutasi kas antar cabang".
- Laporan selalu rekonsiliasi: saldo kas awal + kenaikan bersih = saldo kas akhir (ditampilkan sebagai badge).
- **Status:** disetujui pemilik proyek (metode); aturan pembatalan pasangan adalah asumsi penyajian.

### D-103 · Laporan penjualan & pembelian
- Nilai = DPP baris dokumen (setelah diskon baris dan dokumen, tanpa PPN) dari dokumen **posted**; dokumen saldo awal tidak dihitung; retur mengurangi pada tanggal returnya. Kelompok: hari, bulan, pelanggan/supplier, produk (dengan qty bersih), cabang, kasir (= pembuat faktur).
- Laporan penjualan memakai hak `report.sales_daily`. User tanpa `report.financial_view` (Kasir) hanya melihat transaksi buatannya sendiri di cabangnya. Laporan pembelian memakai `purchase.view`; laporan persediaan `inventory.view`; kas harian `cash.view`.
- Kartu Penjualan bulan ini di dasbor memakai dasar yang sama.
- **Status:** disetujui pemilik proyek.

### D-104 · Laporan pajak (wajib diverifikasi konsultan pajak)
- Sumber: `document_taxes` dokumen **posted** menurut tanggal dokumen.
- PPN Keluaran = faktur penjualan − retur penjualan. PPN Masukan = faktur pembelian dan kas keluar yang PPN-nya **tidak** dikapitalisasi − retur pembelian (kecuali dari faktur yang PPN-nya dikapitalisasi). Selisih per masa = kurang (lebih) bayar; lebih bayar **tidak** dikompensasikan otomatis ke masa berikutnya.
- Daftar faktur pajak: faktur keluaran/masukan ber-PPN dengan nomor & tanggal faktur pajak (input manual), nota retur bernilai negatif.
- Rekap PPh 23/4(2) dipotong pihak lain: faktur tunai (saat posting) dan alokasi penerimaan faktur kredit (nilai final, D-056); kolom DPP memakai DPP PPh faktur. Yang kita potong: faktur pembelian dan kas keluar (termasuk PPh 21).
- Rekap PPh Final UMKM per bulan memakai kalkulator D-099 untuk satu tahun buku, beserta status jurnalnya.
- Semua laporan pajak memakai hak `report.financial_view` (Owner, Admin, Akuntan; Kasir tidak).
- **Status:** disetujui pemilik proyek; definisi wajib diverifikasi konsultan pajak klien.

### D-105 · Ekspor, cetak, dan antrean
- Satu struktur laporan (`ReportDocument`) dipakai bersama oleh tampilan, PDF (dompdf, DESIGN 8: kop perusahaan, garis header tabel #0F3D3E, teks 10 pt, landscape bila > 6 kolom) dan Excel (PhpSpreadsheet; angka ditulis bertipe numerik dari string desimal, tanpa float).
- **Cetak** membuka PDF inline di tab baru (`/app/{perusahaan}/laporan/cetak/{laporan}`), supaya laporan berhalaman (Jurnal Umum, Buku Besar) tercetak lengkap.
- Ekspor dengan perkiraan > 10.000 baris (`config/reports.php`) diproses `ExportReportJob` di antrean atas nama peminta. File disimpan di disk lokal `exports/{perusahaan}/{user}/`, tautan unduh bertanda tangan berlaku 7 hari dikirim lewat notifikasi database Filament. Unduhan hanya bisa dipakai oleh user pemilik file di perusahaan yang sama. Laporan sebesar itu tidak bisa dicetak langsung.
- Tampilan layar membatasi 1.000 baris per tabel; data lengkap lewat ekspor.
- Ekspor & cetak juga tersedia untuk laporan lama: Jurnal Umum, Buku Besar, Neraca Saldo, Umur Piutang/Utang, Saldo Stok, Kartu Stok.
- **Status:** disetujui pemilik proyek.

### D-106 · Dasbor
- Filter cabang & bulan disimpan di session dan berlaku ke semua widget. Kartu: Kas & Bank (per akhir bulan terpilih atau hari ini), Penjualan bulan ini (+/−% dari bulan lalu), Laba bulan ini (margin terhadap pendapatan), Piutang jatuh tempo (`due_date` < hari ini), Utang jatuh tempo (`due_date` ≤ hari ini + 7). Nilai ringkas, nilai penuh di tooltip, kartu menuju laporan terkait.
- Grafik penjualan 12 bulan (batang bulan terpilih #E0A526, lainnya #0F3D3E, juta Rupiah) dan grafik garis pendapatan vs beban. Nilai per batang tampil di tooltip, bukan di atas batang (Chart.js bawaan Filament tidak memuat plugin label data).
- Faktur jatuh tempo hari ini s.d. 7 hari ke depan (maks. 5) dan stok di bawah minimum per gudang (maks. 5). "Buat pesanan pembelian" membuka form faktur pembelian dengan produk dan qty kekurangan terisi (D-054, belum ada modul PO).
- Menu "+ Transaksi baru" hanya memuat dokumen yang boleh dibuat perannya.
- Dasbor Kasir (user tanpa `report.financial_view`): penjualan (DPP) & jumlah transaksi hari ini di cabangnya, kas di laci (rekening bertipe kas), tombol "+ Penjualan tunai" (form faktur jenis tunai), 10 faktur terakhir buatannya.
- Widget dimuat lazy, cache 5 menit per perusahaan + user + filter; versi cache perusahaan dinaikkan setiap jurnal diposting atau di-void.
- Perbandingan antar periode di laporan ditunda ke v1.1 (PRD 12).
- **Status:** disetujui pemilik proyek.

## Fase 12 — Pengerasan & Rilis

### D-107 · Backup harian
- Memakai `spatie/laravel-backup` (PRD 16). Isi: dump PostgreSQL (`pg_dump`, folder biner diatur lewat `DB_DUMP_BINARY_PATH` agar versinya sama dengan server) + file unggahan `storage/app`. Kode aplikasi tidak ikut karena berasal dari repositori; file ekspor laporan (`exports/`) dikecualikan karena sementara.
- Jadwal: `backup:clean` 01.00, `backup:run` 01.30, `backup:monitor` 07.00 (Asia/Jakarta). Retensi: semua backup disimpan 30 hari lalu dihapus (tanpa backup mingguan/bulanan), batas ukuran `BACKUP_MAX_MEGABYTES`.
- Disk tujuan `BACKUP_DISKS` (bawaan `local`). Salinan ke luar server wajib disiapkan saat deploy (docs/DEPLOY.md). Email hanya untuk kegagalan & backup tidak sehat (`BACKUP_MAIL_TO`, cadangan `MAIL_FROM_ADDRESS`).
- Jadwal lain: hapus file ekspor > 7 hari (`lumbungos:prune-exports`, sesuai masa tautan unduh), `queue:prune-failed` > 30 hari, `queue:prune-batches` > 7 hari.
- **Status:** disetujui pemilik proyek.

### D-108 · Data demo
- "Toko Maju Jaya": 2 cabang, 3 gudang (Utama & Grosir di Pusat, Bandung), 50 produk (48 stok + 2 jasa) dalam 7 kategori, 11 pelanggan, 4 supplier, kas cabang Bandung baru (1-1103).
- 6 bulan transaksi = 5 bulan penuh sebelum bulan berjalan (`Demo\DemoHistory`) + skenario bulan berjalan yang sudah ada (draft, rekonsiliasi bank, impor). Bulan dihitung dari "hari ini" aplikasi dan tidak melewati awal tahun buku, jadi bila di-seed pada awal tahun riwayatnya lebih pendek.
- Riwayat dibuat lewat Action aplikasi, diproses berurutan per hari (tanpa transaksi stok mundur), dengan benih acak tetap: isi ulang stok & distribusi tanggal 1 dan 15, eceran Pusat & Bandung (oleh kasir), grosir kredit, penerimaan/pembayaran saat jatuh tempo (sebagian terlambat/sebagian dibayar), beban rutin, setoran kas, kredit modal kerja bank Rp100 juta (+ bunga bulanan), serta contoh retur, penyesuaian rusak, dan void.
- Harga jual demo minimal 140% harga pokok agar usaha demo berlaba. Semua produk memakai pengaturan PPN bawaan (dikenakan PPN); ini hanya data contoh, bukan penetapan barang bebas PPN.
- Saldo awal stok, piutang, dan utang dipindah ke awal riwayat (sebelumnya awal bulan berjalan).
- Test `DemoSeederTest` (grup `demo`, ±4 menit) dijalankan terpisah: `php artisan test --group=demo`.
- **Status:** disetujui pemilik proyek (opsi C: tanggal mengikuti hari ini aplikasi).

### D-109 · Performa, indeks & N+1
- Migration indeks: semua foreign key baris dokumen → induk (`journal_lines.journal_id`, baris faktur/retur/kas/stok/mutasi bank), `journals.reversed_journal_id` & `period_id`, retur → faktur, `sales_invoices`/`purchase_invoices (company_id, status, due_date)`, pembayaran per pelanggan/supplier, `accounts.parent_id`, `warehouses.branch_id`, `branch_user.user_id`. Kolom audit (`created_by` dll.) sengaja tidak diindeks.
- `Model::preventLazyLoading()` aktif di luar produksi; N+1 yang ketahuan diperbaiki (hitung ulang biaya rata-rata, jumlah Owner aktif, seeder). Di produksi tidak diblokir agar pengguna tidak melihat error.
- AC "Buku Besar 100.000 baris < 3 detik": test `tests/Performance/GeneralLedgerPerformanceTest.php` (grup `performance`, dijalankan terpisah dengan `php artisan test --group=performance`) mengisi 100.000 baris Kas Besar lewat SQL (tetap melewati trigger seimbang). Hasil lokal: halaman HTTP 0,44 dtk; setahun penuh halaman pertama 0,20 dtk, halaman terakhir 0,21 dtk.
- **Status:** disetujui pemilik proyek (opsi B).

### D-110 · Rate limiting & keamanan
- Masuk, reset kata sandi, verifikasi email, dan tantangan 2FA memakai batas bawaan Filament (masuk 5×/menit).
- Tambahan (`config/throttle.php`): daftar perusahaan berhasil 3×/jam per IP; cetak & unduh laporan 30×/menit per user (route `throttle:report-files`, HTTP 429); ekspor laporan 10×/menit per user; unggah impor Excel & mutasi bank 10×/menit per user. Aksi Livewire memakai `ActionThrottle`; pelanggaran tampil sebagai notifikasi berbahasa Indonesia.
- Produksi: semua URL dibuat HTTPS (`URL::forceHttps`); header keamanan, HSTS, firewall, dan SSL diatur di Nginx/server (docs/DEPLOY.md).
- Halaman **Bantuan** (`/bantuan`) untuk semua peran: panduan singkat per topik dari `lang/id/help.php`; tautan hanya tampil bila pengguna boleh membuka halaman tujuan.
- **Status:** disetujui pemilik proyek.

### D-111 · Server demo gratis (Render + Neon)
- Klien perlu melihat aplikasi sebelum VPS dibeli, tanpa biaya. Vercel ditolak: serverless tanpa queue worker, scheduler, dan filesystem yang dapat ditulis, sehingga impor Excel, hitung ulang biaya rata-rata, dan ekspor tidak berjalan.
- Dipilih Render Web Service Docker (gratis) + PostgreSQL Neon (gratis). Apache, queue worker, dan scheduler berjalan dalam satu container (`Dockerfile`, `docker/entrypoint.sh`, `render.yaml`); panduan di `docs/DEPLOY-DEMO.md`.
- Data demo di-seed sekali dari laptop ke Neon karena instance gratis terlalu kecil dan tidur setelah 15 menit. Container hanya menjalankan `migrate --force`.
- `trustProxies(at: '*')` di `bootstrap/app.php`: aplikasi berada di belakang proxy TLS. Tanpa ini skema terbaca `http` dan URL bertanda tangan (unggahan Livewire, unduhan laporan) gagal divalidasi. Aman di VPS karena PHP-FPM hanya dapat diakses lewat Nginx lokal.
- Batasan yang diterima untuk demo: file di `storage/` tidak permanen, backup harian tidak aktif, dan akun demo berkata sandi `password`. Server demo tidak boleh berisi data asli.
- **Status:** asumsi; berlaku hanya untuk demo, produksi tetap `docs/DEPLOY.md`.
