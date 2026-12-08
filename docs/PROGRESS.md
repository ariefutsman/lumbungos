# Progres Pengerjaan — LumbungOS

## Fase 0 — Fondasi Proyek ✅ Selesai (5 Des 2026)

### Selesai
- Laravel 12 (12.75) di PHP 8.4.8, database PostgreSQL (`lumbungos`, test: `lumbungos_test`).
- Paket: Filament 5.12 (+ Livewire 4), spatie/laravel-permission, spatie/laravel-activitylog, maatwebsite/excel, barryvdh/laravel-dompdf, brick/money, Pest 4, Pint.
- Konfigurasi: `APP_LOCALE=id`, `APP_TIMEZONE=Asia/Jakarta`, `QUEUE_CONNECTION=database`; `phpunit.xml` memakai PostgreSQL `lumbungos_test`.
- Struktur `app/Domain/{Accounting,Sales,Purchasing,Inventory,CashBank,Tax,Import,Period,Reporting}/{Models,Services,Actions,Enums,DTOs}`.
- Helper:
  - `App\Support\Money\Money` — value object Rupiah (skala 2, HALF_UP, menolak float).
  - `App\Support\Formatting\Rupiah` — `format()` `Rp 1.234.567,00`, `display()` `Rp 1.234.567`, `compact()` `Rp 248,7 jt`.
  - `App\Support\Formatting\TanggalIndonesia` — `d/m/Y`, `8 Des 2026`, `8 Desember 2026`, `Desember 2026`.
- Bahasa: `lang/id/{app,auth,passwords,pagination,validation}.php`; Filament memakai terjemahan `id` bawaan.
- Brand (DESIGN 3): `public/images/brand/` berisi `logo-mark.svg`, `logo-mark-light.svg`, `logo-mark-mono.svg`, `app-icon.svg`, `favicon.svg`, `favicon.ico`, `apple-touch-icon.png`; `public/favicon.ico` diganti.
- Komponen `<x-brand-logo variant="dark-text|light-text|mono" size="sm|md|lg" />`.
- Panel Filament `app` di `/app`: login bawaan, warna merek, favicon, sidebar hijau, menu aktif Putih Beras, kartu tanpa bayangan, judul Space Grotesk, urutan grup navigasi DESIGN 4.3, Dasbor dengan ikon `squares-2x2`, avatar inisial lokal (emas/hijau).
- Tema kustom `resources/css/filament/app/theme.css` (Vite).
- Seeder user demo lokal: `admin@lumbungos.test` / `password`.
- `/` dialihkan ke `/app`.

### Acceptance Criteria Fase 0
| AC | Status | Bukti |
|---|---|---|
| Aplikasi jalan | ✅ | `php artisan serve` → `/app/login` tampil; dicek dengan Chrome headless (1440 px & 390 px) |
| Login berfungsi | ✅ | `tests/Feature/Auth/LoginTest.php` + uji manual masuk dengan user demo |
| `php artisan test` hijau | ✅ | 81 test lulus (193 asersi) di PostgreSQL |
| Pint bersih | ✅ | `./vendor/bin/pint` → passed |

Checklist DESIGN 9 yang relevan untuk Fase 0: file logo lengkap & favicon tampil ✅, `<x-brand-logo>` 3 varian × 3 ukuran ✅, sidebar hijau & menu aktif Putih Beras ✅ (urutan menu baru terlihat lengkap saat modul dibuat).

### Belum / ditunda (sesuai rencana)
- Migration & konfigurasi tim `spatie/laravel-permission` → Fase 1 (butuh tabel `companies`, `teams = true`).
- Halaman masuk kustom (DESIGN 5), registrasi perusahaan, multi-tenancy → Fase 1.
- Self-host font Space Grotesk → Fase 12.
- Cek kontras otomatis (Lighthouse/axe) → saat halaman masuk & dasbor final (Fase 1 / 11).

## Fase 1 — Multi-Tenant, User & Hak Akses ✅ Selesai (5 Des 2026)

### Selesai
- **Database:** `companies`, `company_user`, `branches`, `warehouses`, `branch_user`, `company_settings`, `plans`, `subscriptions`, tabel spatie/permission dengan teams (`company_id`), kolom `is_super_admin` + MFA di `users`. Semua kompatibel PostgreSQL; kode cabang/gudang unik per perusahaan (partial index).
- **Isolasi tenant** (`app/Domain/Tenancy`): `CurrentCompany`, `CompanyScope` gagal-tertutup, trait `BelongsToCompany` (isi otomatis, tolak data asing, tolak pemindahan), trait `Blameable`.
- **Peran & hak akses:** Owner, Admin, Akuntan, Kasir (matriks PRD 5) lewat spatie teams; `AccessGate` + policy per resource; akses cabang (`BranchAccess`): kasir hanya cabangnya.
- **Paket & langganan:** paket Uji Coba 30 hari/Dasar/Bisnis, batas cabang/gudang/pengguna dengan `lockForUpdate`, mode baca-saja + banner saat langganan habis, penangguhan perusahaan.
- **Onboarding:** registrasi usaha (DESIGN 5) → perusahaan + cabang "Pusat" + "Gudang Utama" + Owner + uji coba (`CompanySetupService` berbasis langkah).
- **Panel `/app`:** halaman masuk & daftar kustom (DESIGN 5), pilih perusahaan, pengalih perusahaan, profil perusahaan, daftarkan perusahaan lain, menu Pengaturan → Cabang, Gudang, Pengguna; lupa kata sandi; profil user dengan 2FA (aplikasi authenticator + kode pemulihan).
- **Panel `/platform`** (Super Admin): Perusahaan (catat langganan, tangguhkan/aktifkan), Paket, Langganan. Perintah `php artisan lumbungos:make-super-admin {email}`.
- **Seeder:** `ReferenceDataSeeder` (peran, permission, paket) untuk semua lingkungan; `DemoSeeder` hanya non-production.
- **Test:** 168 test lulus (481 asersi) di PostgreSQL; Pint bersih.

### Akun demo (`php artisan migrate:fresh --seed`, kata sandi `password`)
| Email | Peran |
|---|---|
| `superadmin@lumbungos.test` | Super Admin, panel `/platform` |
| `admin@lumbungos.test` | Owner "Toko Maju Jaya" (paket Bisnis, cabang PST & BDG) dan "CV Sentosa Abadi" |
| `kasir@lumbungos.test` | Kasir "Toko Maju Jaya", hanya cabang BDG |

### Acceptance Criteria Fase 1
| AC | Status | Bukti |
|---|---|---|
| User perusahaan A tidak bisa mengakses data B lewat URL | ✅ | `tests/Feature/Tenancy/TenantIsolationTest.php` (dasbor, daftar, dan halaman edit record perusahaan lain → 404; record asing di komponen Livewire ditolak) |
| …maupun lewat query | ✅ | `TenantIsolationTest` (query hanya mengembalikan data perusahaan aktif, gagal-tertutup tanpa konteks, `company_id` asing/pemindahan ditolak, peran terpisah per perusahaan) |
| Kasir hanya melihat cabangnya | ✅ | `tests/Feature/Tenancy/BranchAccessTest.php`; uji manual Chrome headless: kasir demo hanya melihat Dasbor, `/cabang` → 403 |
| Matriks peran PRD 5 | ✅ | `tests/Feature/Tenancy/PermissionMatrixTest.php` |
| `php artisan test` hijau & Pint bersih | ✅ | 168 lulus; Pint passed |

Tampilan dicek dengan Chrome headless (1440 px; halaman masuk juga 390 px): halaman masuk & daftar, pilih perusahaan, Cabang, Pengguna, dasbor kasir, dan panel platform sesuai DESIGN.

### Belum / ditunda
- Langkah onboarding 2–6 (bagan akun, akun default, pajak, penomoran, periode) → Fase 2–3.
- Isi dasbor (KPI, grafik) → Fase 11; dasbor saat ini masih widget sambutan bawaan.
- Undangan pengguna lewat email dan payment gateway: belum diatur PRD, tidak dikerjakan (D-025, D-017).
- Log aktivitas untuk perubahan cabang/gudang/pengguna (`spatie/laravel-activitylog`) belum dipasang ke model; direncanakan bersama audit trail jurnal.

## Fase 2 — Inti Akuntansi ✅ Selesai (6 Des 2026)

### Selesai
- **Database:** `accounts` (pohon header/detail, soft delete), `account_mappings`, `fiscal_years`, `periods`, `document_number_formats`, `document_sequences`, `journals`, `journal_lines`. Uang `DECIMAL(20,2)`, CHECK constraint, index laporan `(company_id, account_id, date)` & `(company_id, branch_id, date)`, serta trigger PostgreSQL yang menolak jurnal tidak seimbang dan perubahan jurnal posted (D-033).
- **Onboarding** (`CompanySetupService`): langkah 2 salin COA PRD 6.2, langkah 4 akun default PRD 6.3, langkah 5 tahun buku + 12 periode, langkah 6 format penomoran 15 jenis dokumen.
- **Domain** (`app/Domain/Accounting`, `app/Domain/Period`):
  - `JournalService`: `createDraft`, `updateDraft`, `deleteDraft`, `post`, `record`, `reverse` (validasi seimbang, akun detail aktif, periode terbuka, mode baca-saja, `DB::transaction` + `lockForUpdate`).
  - `DocumentNumberService` + `DocumentNumberFormatter`, `PeriodService`, `AccountMappingService`, `LedgerService` (neraca saldo, buku besar dengan saldo berjalan, jurnal umum).
  - Action: jurnal manual (buat/ubah/hapus draft/posting/void), saldo awal, simpan/hapus akun, akun default, format penomoran, tahun buku, bulan awal tahun buku.
- **UI Filament:**
  - Jurnal & Buku Besar: Jurnal Umum (daftar, form baris debit/kredit dengan total langsung, lihat, Posting, Void dengan alasan), Bagan Akun (pohon), Akun Default, Saldo Awal, Buku Besar.
  - Laporan: Jurnal Umum, Neraca Saldo (filter tanggal & cabang).
  - Pengaturan: Tahun Buku & Periode, Penomoran Dokumen.
- **Policy:** Account, Journal (termasuk `post`/`void`), FiscalYear, DocumentNumberFormat; `post`/`void` ikut diblokir dalam mode baca-saja.
- **Data demo:** Toko Maju Jaya berisi saldo awal, 4 jurnal posted (PST & BDG), 1 draft; user baru `akuntan@lumbungos.test`.
- **Test:** 332 test lulus (986 asersi) di PostgreSQL; Pint bersih. Migration Fase 2 bisa di-rollback.

### Akun demo (`php artisan migrate:fresh --seed`, kata sandi `password`)
| Email | Peran |
|---|---|
| `superadmin@lumbungos.test` | Super Admin, panel `/platform` |
| `admin@lumbungos.test` | Owner "Toko Maju Jaya" dan "CV Sentosa Abadi" |
| `akuntan@lumbungos.test` | Akuntan "Toko Maju Jaya", semua cabang |
| `kasir@lumbungos.test` | Kasir "Toko Maju Jaya", hanya cabang BDG |

### Acceptance Criteria Fase 2
| AC | Status | Bukti |
|---|---|---|
| Jurnal tidak seimbang ditolak | ✅ | `tests/Feature/Accounting/JournalPostingTest.php` (service, termasuk selisih 1 sen); `DatabaseGuardTest.php` (ditolak juga oleh trigger database saat commit); `AccountingUiTest.php` (notifikasi di UI, jurnal tetap draft) |
| Jurnal di periode tertutup ditolak | ✅ | `JournalPostingTest.php` → describe "periode" (posting dan void di periode tertutup ditolak, tanggal tanpa periode ditolak) |
| Jurnal posted tidak bisa diedit | ✅ | `JournalPostingTest.php` → describe "jurnal posted" (service, model, baris, hapus); `DatabaseGuardTest.php` (query mentah); `AccountingAccessTest.php` (halaman ubah → 403) |
| Neraca saldo selalu seimbang | ✅ | `LedgerReportTest.php` (40 jurnal acak di 2 cabang + 5 void, diperiksa di beberapa tanggal, gabungan & per cabang, saldo gabungan = jumlah per cabang) |
| `php artisan test` hijau & Pint bersih | ✅ | 332 lulus; Pint passed |

Tampilan dicek dengan Chrome headless (1440 px; Neraca Saldo juga 390 px): Jurnal Umum, form jurnal, detail jurnal, Bagan Akun, Akun Default, Saldo Awal, Tahun Buku, laporan Jurnal Umum & Neraca Saldo. Angka uang rata kanan dengan angka tabular, badge Draft/Posted/Void sesuai DESIGN 7.

### Belum / ditunda
- **Asumsi D-028 (akun kontra & saldo normal) perlu diverifikasi akuntan** sebelum produksi.
- ~~Langkah onboarding 3 (pengaturan pajak default)~~ → selesai di Fase 3.
- Tutup/buka periode & tahun, `period_balances` → Fase 10.
- Ekspor PDF/Excel laporan → Fase 11. Audit log lengkap → Fase 8.
- Jurnal berulang (opsional v1.1) belum dikerjakan.

## Fase 3 — Master Data & Pajak ✅ Selesai (6 Des 2026)

### Selesai
- **Database:** `units`, `product_categories`, `products`, `product_units`, `customers`, `suppliers`, `cash_bank_accounts`, `tax_rates`. Semua punya `company_id`, blame, soft delete (kecuali `product_units`), kode unik per perusahaan (partial index), CHECK constraint untuk tipe, nilai ≥ 0, rasio > 0, tarif 0–100, dan masa berlaku. Uang `DECIMAL(20,2)`, qty/rasio `DECIMAL(20,4)`. Migration bisa di-rollback.
- **Pajak** (`app/Domain/Tax`):
  - `TaxCalculator`: inclusive/exclusive, pengali DPP, diskon baris & dokumen, PPN per dokumen, PPh dari DPP, pembulatan sesuai pengaturan, rincian per baris yang jumlahnya selalu sama dengan total (D-038, D-039).
  - `TaxSettingsService` (PKP, harga termasuk PPN, PPh Final UMKM, tarif PPN default, pembulatan), action simpan/hapus tarif & simpan pengaturan.
- **Onboarding:** langkah 3 (7 tarif PRD 9.2 + pengaturan pajak default), satuan bawaan, detail rekening kas/bank untuk akun template. Perintah `php artisan lumbungos:sync-company-defaults` untuk perusahaan lama.
- **Master data:** action simpan/hapus pelanggan, supplier, kategori (akun override), satuan, produk (konversi satuan), rekening kas/bank (buat akun COA baru atau tautkan). Akun COA yang dipakai master data terlindungi dari hapus/nonaktif (D-035, D-041).
- **UI Filament:**
  - Penjualan → Pelanggan; Pembelian → Supplier; Kas & Bank → Rekening Kas & Bank; Persediaan → Produk, Kategori Produk, Satuan (modal).
  - Pajak → Tarif Pajak (tarif, pengali DPP, tarif efektif, penanda PPN default), Pengaturan Pajak.
- **Policy:** Customer, Supplier, Product, ProductCategory, Unit (`master.*`), CashBankAccount (`cash.view` / `coa.manage`), TaxRate (`tax.manage`).
- **Data demo:** Toko Maju Jaya berisi 3 pelanggan, 2 supplier, 3 kategori, 4 produk (dengan konversi BOX), rekening Bank Mandiri & BCA Bandung.
- **Test:** 476 test lulus (1.398 asersi) di PostgreSQL; Pint bersih.

### Acceptance Criteria Fase 3
| AC | Status | Bukti |
|---|---|---|
| Unit test `TaxCalculator` minimal 10 skenario | ✅ | `tests/Unit/TaxCalculatorTest.php`: 20 skenario (29 kasus dengan dataset) |
| — inclusive | ✅ | inclusive DPP nilai lain 11/12, inclusive DPP penuh, pembulatan DPP inclusive, PPh pada harga inclusive |
| — exclusive | ✅ | exclusive DPP nilai lain 11/12, exclusive DPP penuh (barang mewah) |
| — diskon | ✅ | diskon baris, diskon dokumen proporsional, sisa pembulatan diskon ke baris terbesar, validasi diskon > nilai |
| — non-PKP | ✅ | penjual bukan PKP (exclusive & inclusive), PPh 4(2) sewa dari pemilik non-PKP |
| — PPh 23 | ✅ | PPh 23 dari DPP (exclusive & inclusive), PPh hanya pada baris jasa |
| — DPP nilai lain | ✅ | pengali 11/12 (DPP pajak 916.666,67, PPN 110.000), tarif efektif 11% |
| Tambahan | ✅ | PPN 0%, campuran baris kena/tidak kena PPN, HALF_UP vs pembulatan bankir, 4 aturan pembulatan, pajak per dokumen ≠ jumlah pembulatan per baris, qty desimal tanpa float, tolak tarif salah jenis & PPh Final UMKM |
| Tarif & pengaturan dari database, tidak di-hardcode | ✅ | `tests/Feature/MasterData/TaxRateTest.php`, `MasterSetupTest.php` |
| Master data terisolasi per perusahaan & matriks PRD 5 | ✅ | `MasterDataAccessTest.php` (52 kombinasi halaman × peran, URL perusahaan lain → 404, mode baca-saja), `MasterSetupTest.php`, `ProductTest.php` |
| `php artisan test` hijau & Pint bersih | ✅ | 476 lulus; Pint passed |

Tampilan dicek dengan Chrome headless (1440 px; daftar Produk juga 390 px): Pelanggan, Supplier, Produk (form + konversi satuan), Kategori, Satuan, Rekening Kas & Bank (daftar, buat, ubah), Tarif Pajak, Pengaturan Pajak.

### Belum / ditunda
- **Verifikasi konsultan pajak** untuk tarif bawaan (PRD 9) dan rumus DPP inclusive (D-039) sebelum produksi.
- Pemakaian akun override, batas kredit, dan tarif pajak di transaksi → Fase 4–7 (persediaan, penjualan, pembelian, kas & bank).
- Pemeriksaan "sudah dipakai transaksi" sebelum menghapus pelanggan/supplier/produk/tarif/satuan dasar → Fase 4–7.
- Saldo rekening kas/bank real-time (PRD 7.4) → Fase 7.
- PPh Final UMKM bulanan (PRD 9.3) → Fase 10; laporan pajak (PRD 9.4) → Fase 11.
- Impor Excel master data (PRD 10.1) → Fase 9.

## Fase 4 — Persediaan ✅ Selesai (6 Des 2026)

### Selesai
- **Database:**
  - `stock_movements`: ledger mutasi berisi qty masuk/keluar, biaya per unit 6 desimal, nilai, saldo berjalan, biaya rata-rata, akun jurnal, dan pasangan transfer.
  - `stock_balances`: saldo per produk-gudang, dikunci saat mutasi.
  - `inventory_recalculations`: antrean hitung ulang biaya rata-rata.
  - Dokumen: `stock_adjustments` (+ lines, termasuk saldo awal stok), `stock_transfers` (+ lines), `stock_opnames` (+ lines).
  - CHECK constraint untuk status, arah, dan qty > 0; nomor unik per perusahaan; migration bisa di-rollback.
- **Domain** (`app/Domain/Inventory`):
  - `InventoryService` (`receive`/`issue`): kunci saldo, posisi stok per tanggal, tolak stok minus (termasuk transaksi mundur), antrekan hitung ulang.
  - `AverageCost`: rumus rata-rata tertimbang bergerak tanpa float (D-043).
  - `AverageCostRecalculator` + `RecalculateAverageCostJob`: hitung ulang berantai ke gudang tujuan transfer, plus jurnal koreksi per dokumen (D-046).
  - `StockJournalBuilder`: jurnal persediaan digabung per akun & cabang.
  - Baris jurnal kini bisa membawa cabang sendiri (D-047).
  - Action: simpan/posting penyesuaian & saldo awal stok, transfer, opname, isi stok sistem opname, hapus draft, pengaturan persediaan.
- **UI Filament (grup Persediaan):**
  - Saldo Stok, Kartu Stok.
  - Penyesuaian Stok, Transfer Stok, Stok Opname, Saldo Awal Stok (daftar, buat, ubah draft, lihat + Posting, hapus draft).
  - Pengaturan Persediaan (izinkan stok minus).
  - Satuan baris dipilih dari konversi produk.
- **Policy:** `StockDocumentPolicy` untuk ketiga jenis dokumen, dengan aturan cabang dan aturan saldo awal stok (D-044, D-053).
- **Data demo:** saldo awal stok gudang utama (beras, minyak, air mineral), transfer ke Gudang Bandung (jurnal antar cabang), penyesuaian minyak bocor, draft opname Bandung.
- **Test:** 549 test lulus (1.612 asersi) di PostgreSQL, baik paralel maupun berurutan; Pint bersih.

### Acceptance Criteria Fase 4
| AC | Status | Bukti |
|---|---|---|
| Biaya rata-rata untuk urutan masuk-keluar-masuk | ✅ | `tests/Feature/Inventory/AverageCostTest.php` (10@1.000 → keluar 4 → masuk 6@1.500 → avg 1.250 → keluar 2, saldo nilai tiap langkah), tanpa sisa sen, konversi satuan; `tests/Unit/AverageCostTest.php` |
| Stok tidak bisa minus | ✅ | tolak keluar melebihi stok; tolak keluar mundur yang membuat saldo sesudahnya minus; transfer melebihi stok; mode "izinkan stok minus" |
| Transfer antar gudang menjaga total nilai | ✅ | `StockDocumentTest.php`: satu cabang (total nilai sama, tanpa jurnal), antar cabang (D Persediaan cabang tujuan / K Persediaan cabang asal), koreksi berantai ke gudang tujuan setelah transaksi mundur |
| Test konkurensi: dua pengeluaran bersamaan tidak membuat stok minus | ✅ | `tests/Concurrency/ConcurrentIssueTest.php`: dua proses PHP terpisah, stok 5, masing-masing keluar 4 → satu berhasil, satu ditolak, sisa 1. Bila `lockForUpdate` dibuang, test ini gagal (D-051) |
| Tambahan | ✅ | jurnal koreksi transaksi mundur, saldo awal stok ke Saldo Awal Ekuitas, opname (stok sistem dihitung ulang saat posting), periode tertutup, produk jasa/satuan salah ditolak, draft vs posted, akses cabang, matriks hak akses 36 kombinasi (`InventoryAccessTest.php`), alur UI (`InventoryUiTest.php`) |
| `php artisan test` hijau & Pint bersih | ✅ | 549 lulus; Pint passed |

### Belum / ditunda
- Void dokumen persediaan (D-045) → Fase 8.
- Ekspor Saldo Stok/Kartu Stok → Fase 11.
- Pemeriksaan "sudah dipakai transaksi" sebelum menghapus produk/gudang yang punya mutasi stok → bersama Fase 5–7.
- Mutasi dari penjualan (HPP) dan pembelian memakai `InventoryService` yang sama → Fase 5–6.

## Fase 5 — Penjualan & Piutang ✅ Selesai (6 Des 2026)

### Selesai
- **Database:**
  - `sales_invoices` (+ lines): jenis kredit/tunai/saldo awal, total & pajak, dibayar/diretur/sisa, status bayar.
  - `sales_returns` (+ lines), `payments`, `payment_allocations` (pelunasan & alokasi uang muka), `document_taxes`.
  - CHECK constraint untuk status, jenis, nominal ≥ 0, jatuh tempo ≥ tanggal; nomor unik per perusahaan.
  - Jenis mutasi stok `sale` dan `sales_return`. Migration bisa di-rollback.
- **Domain** (`app/Domain/Sales`):
  - `SalesInvoiceCalculator` (pakai `TaxCalculator`), `SalesReturnCalculator`.
  - `SalesAccounts` (D-064), `ReceivableService` (status bayar, sisa piutang, kartu piutang dari buku besar, faktur terbuka per tanggal, umur piutang), `CreditLimitService`, `SalesSettingsService`, `SalesInvoicePdf`.
  - Action: simpan/posting faktur (kredit, tunai, saldo awal), penerimaan, retur, alokasi uang muka, hapus draft, pengaturan penjualan.
  - `JournalLines` (`app/Domain/Accounting/Support`): penggabung baris jurnal per akun, cabang, dan partner.
- **UI Filament (grup Penjualan):**
  - Faktur Penjualan: total & pajak live, peringatan batas kredit di modal posting, tombol Terima pembayaran, Buat retur, dan Cetak PDF.
  - Penerimaan Pembayaran: tombol "Isi faktur terbuka", PPh dipotong per faktur, ringkasan uang muka, aksi Alokasikan uang muka.
  - Retur Penjualan: pilih faktur asal, qty per baris.
  - Saldo Awal Piutang, Kartu Piutang, Umur Piutang, Pengaturan Penjualan.
  - Kartu Stok kini menautkan dokumen penjualan.
- **Policy:** `SalesDocumentPolicy` untuk faktur, retur, dan penerimaan (D-062, D-066).
- **Data demo:** perusahaan demo PKP; saldo awal piutang Warung Bu Tini; faktur kredit PT Sinar Jaya (beras + jasa antar, PPN, PPh 23); faktur tunai; penerimaan sebagian; retur 1 box; satu draft faktur.
- **Test:** 606 test lulus (1.830 asersi) di PostgreSQL (paralel); Pint bersih.

### Acceptance Criteria Fase 5
| AC | Status | Bukti |
|---|---|---|
| Jurnal otomatis sesuai PRD 7.2 | ✅ | `SalesPostingTest.php`: faktur kredit (D Piutang / K Penjualan, K PPN Keluaran, D HPP / K Persediaan), faktur tunai + PPh, diskon neto, saldo awal piutang, penerimaan dengan PPh 23 dan kelebihan ke uang muka. `ReceivablesTest.php`: retur (D Retur Penjualan & PPN Keluaran / K Piutang, D Persediaan / K HPP), retur atas faktur lunas → uang muka, alokasi uang muka |
| Status pembayaran berubah benar | ✅ | belum bayar → sebagian → lunas; faktur tunai langsung lunas; alokasi uang muka melunasi faktur; lewat tempo dihitung saat tampil |
| Kartu piutang & aging benar | ✅ | kartu piutang dari buku besar: saldo awal, saldo berjalan, pelanggan lain tidak ikut; aging per tanggal |
| Skenario PRD 15.1 | ✅ | stok masuk 10 @10.000 (lewat penyesuaian, pembelian di Fase 6) → jual 4 @15.000 + PPN kredit → terima penuh: stok 6, avg 10.000, HPP 40.000, piutang 0, laba kotor 20.000, PPN Keluaran 6.600. PPN Masukan diuji di Fase 6 |
| Skenario PRD 15.3 | ✅ | faktur 1.000.000 lewat tempo 45 hari, bayar 400.000 → 600.000 di kolom 31–60 |
| Skenario PRD 15.4 | ✅ | jasa 1.000.000, PPh 23 2% → kas 980.000, Pajak Dibayar di Muka 20.000 |
| Skenario PRD 15.9 | ✅ | `SalesAccessTest.php`: user perusahaan lain → 404; kasir cabang lain → 404 |
| Tambahan | ✅ | batas kredit (peringatan/blokir), validasi pelunasan, qty retur, matriks hak akses 36 kombinasi, mode baca-saja, alur UI Livewire (`SalesUiTest.php`) termasuk unduh PDF |
| `php artisan test` hijau & Pint bersih | ✅ | 606 lulus; Pint passed |

### Belum / ditunda
- Void faktur/penerimaan/retur (skenario 15.6) → Fase 8.
- Pengembalian uang tunai atas uang muka/retur → Fase 7.
- Ekspor kartu & umur piutang → Fase 11.
- Font Inter di PDF (D-067).
- Pemeriksaan "sudah dipakai transaksi" sebelum menghapus pelanggan/produk → bersama Fase 6–7.

## Fase 6 — Pembelian & Utang ✅ Selesai (6 Des 2026)

### Selesai
- **Database:**
  - `purchase_invoices` (+ lines): jenis kredit/saldo awal, DPP, PPN (termasuk kapitalisasi), PPh, biaya tambahan, total, utang, dibayar/diretur/sisa, status bayar.
  - `purchase_returns` (+ lines). `payments` dan `payment_allocations` diperluas untuk pembayaran supplier (`supplier_id`, `purchase_invoice_id`, `purchase_return_id`).
  - Pemetaan akun baru `purchase_expense` (bawaan 6-9000, kini akun sistem).
  - Jenis mutasi stok `purchase` dan `purchase_return`. Migration bisa di-rollback.
- **Domain** (`app/Domain/Purchasing`):
  - `PurchaseInvoiceCalculator` (PPN hanya supplier PKP, kapitalisasi PPN bila perusahaan non-PKP, PPh baris jasa, alokasi biaya tambahan), `PurchaseReturnCalculator`.
  - `PurchaseAccounts` (D-070, D-071), `PayableService` (status bayar, sisa utang, kartu utang dari buku besar, faktur terbuka per tanggal, umur utang), `PurchaseDocumentRules`.
  - Action: simpan/posting faktur (kredit, saldo awal), retur, pembayaran supplier, alokasi uang muka, hapus draft.
  - Posting faktur memperbarui biaya rata-rata dan harga beli terakhir. Faktur bertanggal mundur memicu hitung ulang HPP.
- **UI Filament (grup Pembelian):**
  - Faktur Pembelian: total & pajak live, harga bawaan dari harga beli terakhir, tombol Bayar dan Buat retur.
  - Pembayaran Supplier: tombol "Isi faktur terbuka", ringkasan uang muka, aksi Alokasikan uang muka.
  - Retur Pembelian: pilih faktur asal, qty per baris (baris jasa tidak ditampilkan).
  - Saldo Awal Utang, Kartu Utang, Umur Utang.
  - Kartu Stok kini menautkan dokumen pembelian; tabelnya memakai tata letak ringkas agar nilai bersen tidak terpotong.
- **Policy:** `PurchaseDocumentPolicy` untuk faktur, retur, dan pembayaran supplier (D-076, D-078).
- **Data demo:** saldo awal utang supplier S-0002; faktur dari supplier PKP (PPN + ongkir, 2 baris); faktur dari supplier non-PKP; pembayaran 1.500.000 via Mandiri; retur 1 box; satu draft faktur.
- **Test:** 663 test lulus (2.080 asersi) di PostgreSQL (paralel 4 proses); Pint bersih.

### Acceptance Criteria Fase 6
| AC | Status | Bukti |
|---|---|---|
| Jurnal sesuai PRD 7.3 | ✅ | `PurchasePostingTest.php`: faktur barang (D Persediaan, D PPN Masukan / K Utang), PPN dikapitalisasi, supplier non-PKP, biaya tambahan teralokasi + beban kategori, PPh 23 baris jasa (K Utang PPh 23), saldo awal utang. `PayablesTest.php`: retur (D Utang / K PPN Masukan, K Persediaan, selisih 5-2000), retur atas faktur lunas → uang muka, retur non-stok, pembayaran multi-faktur + uang muka, alokasi uang muka |
| Biaya rata-rata ter-update | ✅ | skenario 15.2: avg 11.000, HPP 55.000; faktur bertanggal mundur → koreksi HPP 7.500 lewat hitung ulang |
| Aging utang benar | ✅ | kartu utang dari buku besar (saldo berjalan, supplier lain tidak ikut); umur utang per tanggal di kolom yang tepat |
| Skenario PRD 15.1 (sisi pembelian) | ✅ | beli 10 @10.000 + PPN → PPN Masukan 11.000; jual 4 @15.000 → PPN Keluaran 6.600 |
| Skenario PRD 15.2 | ✅ | dua pembelian harga berbeda → rata-rata 11.000, HPP penjualan 5 unit 55.000 |
| Skenario PRD 15.9 | ✅ | `PurchasingAccessTest.php`: user perusahaan lain → 404; kasir → 403 |
| Tambahan | ✅ | harga beli terakhir, validasi, matriks hak akses, alur UI Livewire (`PurchasingUiTest.php`) |
| `php artisan test` hijau & Pint bersih | ✅ | 663 lulus; Pint passed |

### Belum / ditunda
- Void faktur/pembayaran/retur pembelian → Fase 8.
- Pengembalian uang tunai dari supplier atas uang muka/retur → Fase 7.
- Ekspor kartu & umur utang → Fase 11.
- Pemeriksaan "sudah dipakai transaksi" sebelum menghapus supplier/produk → Fase 7.

## Fase 7 — Kas & Bank ✅ Selesai (7 Des 2026)

### Selesai
- **Database:** `cash_transactions` (jenis masuk/keluar/transfer, rekening & cabang tujuan, pelanggan/supplier, pajak, biaya admin, sumber pengembalian uang muka) dan `cash_transaction_lines`; CHECK constraint untuk jenis, status, nominal, aturan transfer; nomor unik per perusahaan. Migration bisa di-rollback.
- **Domain** (`app/Domain/CashBank`):
  - `CashTransactionCalculator` (pakai `TaxCalculator`), `CashAccounts` (akun pajak & daftar akun terlarang, D-082), `CashDocumentRules`, `CashBalanceService` (saldo per rekening × cabang dari buku besar).
  - Action: simpan, posting, hapus draft kas masuk/keluar/transfer; `RefundDepositAction` (pengembalian uang muka, D-085).
  - `MasterUsageService` (`app/Domain/Shared/Services`): hapus pelanggan, supplier, produk, tarif pajak, dan rekening kas/bank kini menolak data yang sudah dipakai (D-086).
- **UI Filament (grup Kas & Bank):**
  - Kas Masuk, Kas Keluar (PPN Masukan, potong PPh, total live), Transfer Kas/Bank (antar cabang, biaya admin). Rekening menampilkan saldo saat ini.
  - Saldo Kas & Bank: per rekening dan cabang per tanggal, tautan ke Buku Besar (Buku Besar kini menerima parameter `account`, `branch`, `until` dari URL).
  - Aksi "Kembalikan uang muka" di Penerimaan, Retur Penjualan, Pembayaran Supplier, dan Retur Pembelian.
  - Tautan dokumen sumber (`SalesDocumentLinks`) kini mengenali dokumen kas.
- **Policy:** `CashDocumentPolicy` (D-083).
- **Data demo:** bunga bank (CI), listrik & internet (CO), jasa servis dengan PPN + PPh 23 (CO), tarik tunai Mandiri → Kas Besar (TRF), modal kerja Mandiri → BCA Bandung dengan biaya admin (TRF antar cabang), sewa ruko Bandung (CO), satu draft kas masuk.
- **Test:** 739 test lulus (2.397 asersi) di PostgreSQL (paralel 4 proses); Pint bersih.

### Acceptance Criteria Fase 7
| AC | Status | Bukti |
|---|---|---|
| Semua transaksi kas menghasilkan jurnal seimbang | ✅ | `CashPostingTest.php`: setiap dokumen diperiksa debit = kredit, jurnal posted, sumber & referensi = dokumen. Kas masuk multi-baris, kas keluar tanpa pajak, dengan PPN (exclusive & inclusive), PPN dikapitalisasi, supplier non-PKP, PPh 23 / PPh 4(2) / PPh 21 tarif tetap, transfer + biaya admin. `DepositRefundTest.php`: empat jenis pengembalian uang muka |
| `branch_id` benar | ✅ | Setiap baris jurnal diperiksa kode cabangnya; transfer antar cabang: rekening tujuan di cabang tujuan, rekening asal & biaya admin di cabang asal (dua arah); saldo per cabang via `CashBalanceService` |
| Saldo real-time per akun & cabang | ✅ | `CashPostingTest` (saldo per tanggal, per cabang, total) dan `CashUiTest` (halaman Saldo Kas & Bank, tautan Buku Besar) |
| Hak akses & isolasi tenant (15.9) | ✅ | `CashAccessTest.php`: matriks 4 peran × 7 halaman; kasir hanya cabang & rekening cabangnya; transfer antar cabang hanya bisa diubah user dengan akses kedua cabang; perusahaan lain → 404; mode baca-saja |
| Tambahan | ✅ | validasi akun baris, rekening cabang lain, periode tertutup, draft vs posted; pemeriksaan pemakaian master (`MasterUsageTest.php`); alur UI Livewire (`CashUiTest.php`) |
| `php artisan test` hijau & Pint bersih | ✅ | 739 lulus; Pint passed |

### Belum / ditunda
- Void kas masuk/keluar/transfer → Fase 8.
- Mutasi bank & rekonsiliasi → Fase 9.
- Dasbor (kartu Kas & Bank, "Kas di laci" kasir) → Fase 11.
- Ekspor saldo kas → Fase 11.

## Fase 8 — Void & Audit ✅ Selesai (7 Des 2026)

### Selesai
- **Database:** status `void` dan kolom `void_reason`, `voided_at`, `voided_by` di semua tabel dokumen (CHECK status & alasan); `payment_allocations` bisa dibatalkan; `stock_movements.reversed_movement_id` + tipe `void`; `activity_log.company_id`. Kedua migration bisa di-rollback.
- **Domain:**
  - `DocumentVoider` (`app/Domain/Shared/Services`): alasan, wewenang & cabang, kunci dokumen posted, periode terbuka, balik mutasi stok, balik semua jurnal dokumen, tandai void.
  - Action: `VoidSalesDocumentAction`, `VoidPurchaseDocumentAction`, `VoidCashTransactionAction`, `VoidStockDocumentAction`, `VoidDepositAllocationAction` (D-087 s.d. D-089).
  - `InventoryService::reverse` dan `AverageCost::outAt`; hitung ulang biaya rata-rata mengikuti nilai mutasi aslinya untuk pembalik (D-090).
  - Audit: model `Activity` per perusahaan, trait `LogsModelActivity` di 28 model header master & dokumen (D-091).
- **UI Filament:**
  - Tombol **Void** (alasan wajib) di halaman lihat 12 jenis dokumen + saldo awal piutang/utang/stok; info alasan, waktu, dan pelaku void di halaman dokumen; badge status Void.
  - Aksi **Void alokasi uang muka** di Penerimaan, Retur Penjualan, Pembayaran Supplier, Retur Pembelian.
  - **Pengaturan → Log Audit**: daftar (filter tanggal, user, aktivitas, modul) dan rincian sebelum → sesudah, hanya-baca.
- **Policy:** method `void`/`voidDeposit` di policy dokumen penjualan, pembelian, kas, stok; `ActivityPolicy`.
- **Data demo:** satu kas keluar salah input yang sudah di-void; audit log demo tercatat atas nama Owner.
- **Test:** 767 test lulus (2.619 asersi) di PostgreSQL (paralel 4 proses); Pint bersih.

### Acceptance Criteria Fase 8
| AC | Status | Bukti |
|---|---|---|
| Void membuat jurnal pembalik & mengembalikan stok | ✅ | `tests/Feature/Void/*`: faktur penjualan (skenario 15.6: neraca saldo, stok, dan piutang kembali seperti sebelum faktur), void mundur menghitung ulang avg cost, retur, penerimaan, faktur/retur/pembayaran pembelian, kas masuk/keluar ber-PPh/transfer antar cabang, penyesuaian, transfer, opname, saldo awal stok; jurnal pembalik bertanggal sama |
| Aturan void (PRD 8) | ✅ | alasan wajib, hanya posted, periode tertutup ditolak, Owner & Akuntan saja, urutan pembayaran → retur → faktur, uang muka terpakai, stok sudah terpakai ditolak kecuali stok minus diizinkan |
| Audit log mencatat user, waktu, sebelum/sesudah | ✅ | `tests/Feature/Audit/AuditLogTest.php`: create/update master (nilai sebelum & sesudah, user, waktu, perusahaan), event posted & voided beserta alasan, isolasi tenant, matriks akses (Kasir 403), halaman daftar & rincian |
| UI | ✅ | `VoidUiTest.php`: tombol Void di faktur, penerimaan, faktur pembelian, kas keluar, penyesuaian stok; tersembunyi untuk Admin; void alokasi uang muka |
| `php artisan test` hijau & Pint bersih | ✅ | 767 lulus; Pint passed |

### Belum / ditunda
- Event tutup/buka periode → Fase 10 (model `Period`/`FiscalYear` sudah tercatat otomatis).
- Laporan pajak wajib menyaring dokumen posted (D-087) → Fase 11.
- Ekspor audit log → bila diminta.

## Fase 9 — Impor Excel & Mutasi Bank ✅ Selesai (7 Des 2026)

### Selesai
- **Database:** `import_batches`; `bank_import_profiles`, `bank_statements`, `bank_statement_lines` (status `unmatched`/`matched`/`created`/`ignored`, hash duplikat unik, tautan ke baris jurnal & dokumen sumber), `bank_rules`, `bank_reconciliations`. Uang DECIMAL(20,2).
- **Impor Excel** (`app/Domain/Import`, D-092, D-093):
  - 9 jenis: COA, pelanggan, supplier, produk, saldo awal akun, saldo awal piutang, saldo awal utang, saldo awal stok, jurnal umum.
  - Template `.xlsx` (sheet Data + Petunjuk), unggah `.xlsx`/`.csv` (maks. 10 MB, 5.000 baris), pratinjau kering dengan error per baris & kolom, proses di job antrean, riwayat batch, file error yang bisa diunduh.
  - Master per baris; jurnal & saldo awal atomik. Kode yang sudah ada = error (tidak menimpa). Jurnal default draft, opsi langsung posting.
- **Mutasi bank** (`app/Domain/CashBank`, D-094 s.d. D-096):
  - Profil impor per bank (mapping kolom, mode nominal split/signed/flag, format tanggal & desimal) + preset Format umum, BCA, Mandiri, BRI, BNI (perlu diverifikasi).
  - Impor rekening koran dengan deteksi duplikat (hash + urutan kemunculan), pencocokan otomatis ±3 hari, cocokkan manual, buat transaksi (kas masuk/keluar, penerimaan, pembayaran supplier), abaikan, lepas.
  - Aturan bank (kata kunci → saran akun), laporan rekonsiliasi (saldo bank vs buku, daftar belum cocok), simpan bila selisih 0.
- **UI Filament:**
  - Pengaturan → **Impor Data** (pilih jenis, unduh template, unggah) dan **Riwayat Impor** (ringkasan, tabel error, Proses, unduh file error).
  - Kas & Bank → **Mutasi Bank** (impor, cocokkan otomatis, aksi per baris, hapus rekening koran), **Rekonsiliasi Bank**, **Profil Impor Bank**, **Aturan Bank**.
- **Policy:** `ImportBatchPolicy`, `BankStatementPolicy`, `BankRulePolicy`, `BankImportProfilePolicy`.
- **Data demo:** rekening koran Mandiri bulan berjalan (8 baris cocok, biaya admin & bunga belum dicatat, rekonsiliasi selisih 0) dan satu batch impor pelanggan tervalidasi dengan satu baris error.
- **Test:** 812 test lulus (2.902 asersi) di PostgreSQL (paralel 6 proses); Pint bersih.

### Acceptance Criteria Fase 9
| AC | Status | Bukti |
|---|---|---|
| File dengan baris error tidak mengubah data sama sekali (jurnal/saldo awal) | ✅ | `tests/Feature/Import/OpeningImportTest.php`: saldo awal akun, piutang, utang, stok, dan jurnal dengan satu baris error → tidak ada jurnal/dokumen/mutasi stok tersimpan, batch `failed`; jurnal tidak seimbang ditolak |
| Template, pratinjau-validasi, queue, riwayat impor | ✅ | `MasterImportTest.php` (pratinjau tidak menyimpan, error per baris & kolom, kode sudah ada, file error, baca xlsx dari template, simpan per baris), `ImportUiTest.php` (unduh template, unggah, proses lewat job, akses per peran) |
| Duplikat mutasi terdeteksi | ✅ | `tests/Feature/Bank/StatementImportTest.php`: unggah ulang file sama ditolak, file tumpang tindih hanya menyimpan baris baru, dua transaksi identik dalam satu file tetap dua baris |
| Profil mapping, pencocokan otomatis, bank rules | ✅ | `StatementImportTest.php` (mode split/signed/flag, baris dilewati, nominal tak terbaca), `MatchingReconciliationTest.php` (±3 hari, jarak terdekat, seri dibiarkan, jurnal void dilepas, saran aturan) |
| Laporan rekonsiliasi seimbang setelah semua dicocokkan | ✅ | `MatchingReconciliationTest.php`: selisih 0 setelah semua baris cocok/dibuatkan transaksi; tidak bisa disimpan bila selisih ≠ 0; `BankUiTest.php` halaman & aksi |
| `php artisan test` hijau & Pint bersih | ✅ | 812 lulus; Pint passed |

### Belum / ditunda
- Format preset BCA/Mandiri/BRI/BNI perlu diverifikasi dengan contoh file nyata dari klien.
- Impor konversi satuan produk dan pembaruan (overwrite) data master lewat impor → bila diminta.
- Perusahaan yang dibuat sebelum Fase 9 belum punya preset profil & aturan bank (bisa dibuat manual).

## Fase 10 — Tutup Buku ✅ Selesai (7 Des 2026)

### Selesai
- **Database:** tabel `period_balances` (snapshot per periode, cabang, akun; DECIMAL(20,2)); kolom buka kembali (`reopened_at`, `reopened_by`, `reopen_reason`) di periode & tahun buku, `fiscal_years.closing_journal_id`; asal jurnal `closing` dan `pph_final_umkm`; akun default `tax_expense`, `owner_capital`, `owner_drawing` dan pengaturan akun dasar omzet PPh Final UMKM diisi untuk perusahaan lama. Migration bisa di-rollback.
- **Domain** (`app/Domain/Period`, D-097 s.d. D-099):
  - `PeriodChecklistService` (🔒 urutan, sudah berakhir, draft, integritas jurnal & neraca saldo, hitung ulang stok; ⚠️ hitung ulang gagal, rekonsiliasi bank, PPh Final UMKM), `PeriodBalanceSnapshot`, `YearClosingService` (pratinjau & baris jurnal penutup per cabang), `PphFinalUmkmCalculator`, `ClosingSettings`.
  - Action: `ClosePeriodAction`, `ReopenPeriodAction`, `CloseFiscalYearAction`, `ReopenFiscalYearAction`, `CreatePphFinalUmkmJournalAction`, `UpdateClosingSettingsAction`.
  - `JournalService::recordClosing` (satu-satunya jalur posting ke periode tertutup), posting mengunci periode `FOR SHARE`; event audit **Ditutup** / **Dibuka kembali**.
- **UI Filament:**
  - Jurnal & Buku Besar → **Tutup Buku**: checklist periode berikutnya dengan tautan ke draft/rekening bank, tombol Tutup bulan, Buat jurnal PPh Final UMKM, Pengaturan tutup tahun (Prive → Modal), tabel tahun buku (laba bersih, Tutup tahun dengan pratinjau jurnal penutup, Buka kembali tahun), tabel periode tertutup (Buka kembali dengan alasan).
  - Tahun Buku: siapa & kapan ditutup, tautan jurnal penutup, alasan dibuka kembali, tombol ke halaman Tutup Buku.
  - Pengaturan Pajak: pilihan akun dasar omzet PPh Final UMKM. Akun Default: Beban pajak, Modal pemilik, Prive.
- **Policy:** `PeriodPolicy` (close, reopen), `FiscalYearPolicy` (close, reopen); jurnal penutup tidak bisa di-void dari Jurnal Umum; draft PPh Final UMKM bisa dihapus/diposting tetapi tidak diedit.
- **Data demo:** Januari–November 2026 Toko Maju Jaya sudah ditutup (snapshot tersimpan); Desember menjadi periode berikutnya dengan checklist yang menunjukkan draft dan rekonsiliasi bank.
- **Test:** 850 test lulus (3.141 asersi) di PostgreSQL (paralel 6 proses); Pint bersih.

### Acceptance Criteria Fase 10
| AC | Status | Bukti |
|---|---|---|
| Setelah tutup tahun, saldo pendapatan & beban tahun baru = 0 | ✅ | `tests/Feature/Period/YearClosingTest.php`: neraca saldo per 31/01/2027 tanpa akun pendapatan/HPP/beban/lain-lain; transaksi tahun baru mulai dari nol |
| Laba Ditahan bertambah sebesar laba bersih | ✅ | laba bersih 2.800.000 (Pusat +3.000.000, Bandung −200.000) masuk Laba Ditahan per cabang; opsi Prive → Modal; tutup ulang setelah koreksi mengubah Laba Ditahan |
| Neraca tetap seimbang | ✅ | neraca saldo seimbang setelah tutup tahun; jurnal penutup seimbang di pratinjau |
| Tutup bulanan dengan checklist & snapshot `period_balances` | ✅ | `MonthClosingTest.php`: snapshot per cabang = neraca saldo, urutan, belum berakhir, draft, jurnal tidak seimbang, hitung ulang stok, peringatan; skenario 15.7 (transaksi di bulan tertutup ditolak) |
| Buka kembali (Owner) | ✅ | alasan wajib, periode sesudahnya ikut dibuka, snapshot dihapus, audit log; Akuntan/Admin/Kasir ditolak; buka kembali tahun membalik jurnal penutup |
| Jurnal otomatis PPh Final UMKM (draft) | ✅ | `PphFinalUmkmTest.php`: omzet bruto (void/pembalik/retur/pendapatan lain tidak dihitung), pembulatan, per cabang, hitung ulang draft, tidak ganda, draft memblokir tutup bulan |
| UI & akses | ✅ | `ClosingUiTest.php`: tutup bulan, buka kembali, tutup & buka tahun, PPh, pengaturan, akses per peran |
| `php artisan test` hijau & Pint bersih | ✅ | 850 lulus; Pint passed |

### Belum / ditunda
- Laporan memakai `period_balances` dan Laba Rugi mengabaikan jurnal penutup → Fase 11 (D-098).
- Rekap PPh Final UMKM per bulan (PRD 9.4) → Fase 11.
- Definisi omzet bruto PPh Final UMKM wajib diverifikasi konsultan pajak klien (D-099).

## Fase 11 — Laporan & Dashboard ✅ Selesai (7 Des 2026)

### Selesai
- **Database:** kolom `accounts.cash_flow_category` (operasi/investasi/pendanaan/kas, diisi otomatis untuk akun lama dan diatur di Bagan Akun) serta tabel `notifications` untuk notifikasi Filament. Migration bisa di-rollback.
- **Domain** (`app/Domain/Reporting`, D-100 s.d. D-106):
  - `AccountBalanceService` mengambil saldo dari snapshot `period_balances` periode tertutup terakhir, lalu menambah baris jurnal sesudahnya. Jurnal penutup dan pembaliknya bisa dikecualikan.
  - `FinancialStatementService` menghasilkan Laba Rugi, Neraca (dengan Laba tahun berjalan, laba tahun lalu yang belum ditutup, dan selisih antar cabang), Arus Kas metode langsung, dan Perubahan Ekuitas.
  - `InventoryReportService`, `TaxReportService`, `DashboardService` + `DashboardCache` (cache 5 menit per perusahaan, dikosongkan saat jurnal diposting/di-void).
  - Kontrak `Report` + `ReportRegistry` (21 laporan), `ReportDocument` yang dipakai bersama tampilan, PDF (dompdf), dan Excel (PhpSpreadsheet); `ReportExportService` + `ExportReportJob` (di atas 10.000 baris diproses di antrean, lalu tautan unduh bertanda tangan dikirim lewat notifikasi dan berlaku 7 hari).
- **Laporan baru:** Laba Rugi, Neraca, Arus Kas, Perubahan Ekuitas, Laporan Penjualan (per hari/bulan/pelanggan/produk/cabang/kasir), Laporan Pembelian, Nilai Persediaan, Stok di Bawah Minimum, Pergerakan Stok, Kas & Bank Harian; menu **Pajak**: Rekap PPN, Daftar Faktur Pajak, Rekap PPh 23/4(2), Rekap PPh Final UMKM.
- **Laporan lama** (Jurnal Umum, Buku Besar, Neraca Saldo, Umur Piutang/Utang, Saldo Stok, Kartu Stok) mendapat tombol Cetak dan Ekspor PDF/Excel.
- **Dashboard** (DESIGN 6): filter cabang & bulan, 5 kartu ringkasan, grafik penjualan 12 bulan (bulan berjalan berwarna emas), pendapatan vs beban, faktur jatuh tempo 7 hari, stok di bawah minimum (tautan langsung membuat faktur pembelian yang sudah terisi), tombol **+ Transaksi baru**, dan dashboard kasir (penjualan & kas laci hari ini, transaksi terakhir).
- **Akses:** laporan keuangan butuh `report.financial_view`; kasir hanya melihat penjualannya sendiri; pembelian/kas mengikuti hak modulnya; isolasi perusahaan pada cetak dan unduhan.
- **Test:** 887 test lulus (3.443 asersi) di PostgreSQL (paralel 6 proses); Pint bersih.

### Acceptance Criteria Fase 11
| AC | Status | Bukti |
|---|---|---|
| Neraca seimbang (Aset = Liabilitas + Ekuitas) untuk data uji kompleks | ✅ | `tests/Feature/Reporting/FinancialStatementsTest.php`: beberapa tanggal, per cabang & semua cabang, sebelum/sesudah tutup tahun, transfer antar cabang |
| Total Laba Rugi = Laba Tahun Berjalan di Neraca | ✅ | test yang sama, termasuk sesudah jurnal penutup (jurnal penutup tidak dihitung di Laba Rugi) |
| Saldo dari snapshot = hitung langsung = Neraca Saldo | ✅ | `FinancialStatementsTest.php` |
| Arus kas rekonsiliasi dengan saldo kas & bank | ✅ | `FinancialStatementsTest.php`: kategori operasi/investasi/pendanaan, antar cabang |
| Skenario 15.1 & 15.5 lewat laporan | ✅ | `OperationalReportsTest.php` |
| Laporan penjualan/pembelian/pajak/stok/kas | ✅ | `OperationalReportsTest.php`: DPP setelah diskon, retur, per kasir, PPh dipotong, stok minimum, kas harian |
| Ekspor PDF/Excel, cetak, antrean > 10.000 baris | ✅ | `ReportPagesTest.php`: job, notifikasi, unduhan bertanda tangan, user lain 404 |
| Dashboard sesuai DESIGN | ✅ | `DashboardTest.php`: kartu, grafik, jatuh tempo, stok minimum + isi otomatis pembelian, cache, dashboard kasir |
| Akses per peran & isolasi tenant | ✅ | `ReportPagesTest.php`, `DashboardTest.php` |
| `php artisan test` hijau & Pint bersih | ✅ | 887 lulus; Pint passed |

### Belum / ditunda
- Perbandingan periode di laporan keuangan (mis. bulan ini vs bulan lalu berdampingan) → v1.1 (D-106).
- Nilai di atas batang grafik penjualan: saat ini tampil di tooltip (D-106).
- Rekap PPN, faktur pajak, PPh, dan PPh Final UMKM wajib diverifikasi konsultan pajak klien sebelum dipakai untuk pelaporan (D-104).

## Fase 12 — Pengerasan & Rilis ✅ Selesai (8 Des 2026)

### Selesai
- **Data demo** (`database/seeders/DemoSeeder.php` + `database/seeders/Demo/`, D-108): 1 perusahaan utama, 2 cabang, 3 gudang, 50 produk, 11 pelanggan, 4 supplier, dan 6 bulan transaksi (Juli–November lewat generator harian + skenario Desember). ±270 faktur penjualan, ±50 faktur pembelian, ±520 jurnal. Januari–November tertutup, neraca seimbang, tiap bulan berlaba, ada stok di bawah minimum dan faktur jatuh tempo untuk dasbor. `migrate:fresh --seed` ±1 menit.
- **Indeks & N+1** (D-109): migration `2026_12_20_000001_add_performance_indexes` (FK baris dokumen, jatuh tempo, pembayaran per pihak; bisa di-rollback). Lazy loading diblokir di luar produksi; 3 N+1 diperbaiki.
- **Rate limiting** (D-110, `config/throttle.php`): daftar perusahaan, cetak/unduh laporan, ekspor laporan, unggah impor; login tetap bawaan Filament.
- **Backup harian** (D-107): `spatie/laravel-backup` (dump PostgreSQL + `storage/app`, retensi 30 hari) dan jadwal di `routes/console.php`: backup, monitor, hapus ekspor kedaluwarsa (`lumbungos:prune-exports`), bersihkan antrean gagal.
- **Halaman Bantuan** `/bantuan`: 10 topik panduan singkat dengan tautan sesuai hak akses.
- **Dokumentasi deploy** `docs/DEPLOY.md`: VPS Ubuntu 24.04, PostgreSQL, PHP-FPM, Nginx, SSL Let's Encrypt, Supervisor antrean, cron scheduler, backup & pemulihan, prosedur rilis, checklist keamanan. `.env.example` dilengkapi variabel backup.
- **Produksi:** URL dipaksa HTTPS.
- **Test:** 894 test lulus (3.503 asersi) di PostgreSQL (paralel 6 proses); Pint bersih. Grup terpisah: `--group=performance` (1 test) dan `--group=demo` (1 test) lulus.

### Acceptance Criteria Fase 12
| AC | Status | Bukti |
|---|---|---|
| Seeder data demo (1 perusahaan, 2 cabang, 3 gudang, 50 produk, 6 bulan transaksi) | ✅ | `tests/Feature/Release/DemoSeederTest.php` (grup `demo`): jumlah cabang/gudang/produk, penjualan Juli–Desember, 11 periode tertutup, neraca & neraca saldo seimbang, laba, stok tidak minus |
| Optimasi index & N+1 | ✅ | migration indeks (up/down/up diuji); `preventLazyLoading` aktif di seluruh suite tanpa pelanggaran |
| Rate limiting | ✅ | `tests/Feature/Release/HardeningTest.php`: ekspor, cetak (HTTP 429), impor, pendaftaran per IP |
| Backup harian database | ✅ | jadwal & konfigurasi diuji; `php artisan backup:run` lokal menghasilkan zip berisi dump PostgreSQL + `storage/app` |
| Halaman bantuan singkat | ✅ | `HardeningTest.php`: tampil untuk Owner & Kasir, tautan menyesuaikan hak akses |
| `docs/DEPLOY.md` (Nginx, PHP-FPM, PostgreSQL, Supervisor, cron, SSL) | ✅ | dokumen tersedia |
| Buku besar 100.000 baris jurnal tampil < 3 detik (dengan paginasi) | ✅ | `tests/Performance/GeneralLedgerPerformanceTest.php`: HTTP 0,44 dtk; setahun penuh halaman pertama 0,20 dtk, terakhir 0,21 dtk |
| Seluruh test hijau | ✅ | 894 lulus + grup performance & demo lulus; Pint passed |

### Belum / ditunda
- Salinan backup ke luar server (S3/rclone) disiapkan saat deploy; konfigurasi disk tambahan bergantung penyedia (D-107).
- Data demo bulan berjalan hanya berisi skenario kecil, jadi kartu "Penjualan bulan ini" di dasbor tampil turun tajam dibanding bulan lalu (D-108).
- Dari fase sebelumnya: perbandingan periode laporan (v1.1), verifikasi rekap pajak oleh konsultan (D-104).
- Pertanyaan terbuka PRD 17 (paket & harga, domain) diputuskan klien sebelum rilis.

## Server demo (pasca-Fase 12)
- `Dockerfile`, `docker/`, `.dockerignore`, `render.yaml`, dan `docs/DEPLOY-DEMO.md` dibuat untuk demo gratis di Render + Neon (D-111). `bootstrap/app.php` mempercayai proxy.
- Belum: image Docker belum di-build lokal (Docker tidak terpasang); build pertama diverifikasi di Render.

## Langkah berikutnya
Semua fase PRD Bagian 14 selesai. Sebelum rilis: jalankan skenario uji wajib (PRD 15) pada data demo di server staging mengikuti `docs/DEPLOY.md`, uji pemulihan backup, dan putuskan pertanyaan terbuka PRD 17.

## Catatan lingkungan lokal
- PHP default di PATH masih 8.2; jalankan perintah dengan PHP 8.4, mis. `export PATH=/opt/homebrew/opt/php@8.4/bin:$PATH` atau `brew link php@8.4`.
- PostgreSQL lokal: server EDB 17 di `127.0.0.1:5432`.
- Setelah mengubah CSS tema: `npm run build` (atau `npm run dev`).
- Test paralel: `max_locks_per_transaction` PostgreSQL lokal masih 64. Dengan proses bawaan (banyak) bisa muncul `out of shared memory` saat refresh database test, jadi jalankan `php artisan test --parallel --processes=4`, atau naikkan `max_locks_per_transaction` (mis. 256) lalu restart PostgreSQL.
- Hitung ulang biaya rata-rata berjalan di antrean. Di lokal pakai `QUEUE_CONNECTION=sync`, atau jalankan `php artisan queue:work`.
- Backup lokal: `pg_dump` di PATH Homebrew versi 16, sedangkan server EDB versi 17; `.env` lokal memakai `DB_DUMP_BINARY_PATH=/Library/PostgreSQL/17/bin`.
- Uji terpisah: `php artisan test --group=performance` (±15 dtk) dan `php artisan test --group=demo` (±4 menit).
