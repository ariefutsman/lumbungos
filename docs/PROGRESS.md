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
- Langkah onboarding 3 (pengaturan pajak default) → Fase 3.
- Tutup/buka periode & tahun, `period_balances` → Fase 10.
- Ekspor PDF/Excel laporan → Fase 11. Audit log lengkap → Fase 8.
- Jurnal berulang (opsional v1.1) belum dikerjakan.

## Langkah berikutnya
Fase 3 — Master Data & Pajak (PRD Bagian 14).

## Catatan lingkungan lokal
- PHP default di PATH masih 8.2; jalankan perintah dengan PHP 8.4, mis. `export PATH=/opt/homebrew/opt/php@8.4/bin:$PATH` atau `brew link php@8.4`.
- PostgreSQL lokal: server EDB 17 di `127.0.0.1:5432`.
- Setelah mengubah CSS tema: `npm run build` (atau `npm run dev`).
