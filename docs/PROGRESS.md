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

## Langkah berikutnya
Fase 1 — Multi-Tenant, User & Hak Akses (PRD Bagian 14).

## Catatan lingkungan lokal
- PHP default di PATH masih 8.2; jalankan perintah dengan PHP 8.4, mis. `export PATH=/opt/homebrew/opt/php@8.4/bin:$PATH` atau `brew link php@8.4`.
- PostgreSQL lokal: server EDB 17 di `127.0.0.1:5432`.
- Setelah mengubah CSS tema: `npm run build` (atau `npm run dev`).
