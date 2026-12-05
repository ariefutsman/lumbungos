# CLAUDE.md — LumbungOS

Aplikasi SaaS akuntansi (laporan transaksi & buku besar) untuk usaha umum. Multi-tenant, multi-cabang, multi-gudang.

## Sumber kebenaran
- `docs/PRD-Aplikasi-Akuntansi-SaaS.md`: fitur, aturan bisnis, skema database, dan urutan fase (Bagian 14).
- `docs/DESIGN-LumbungOS.md`: logo, warna, font, halaman masuk, dan dasbor.
- Fungsi mengikuti PRD, tampilan mengikuti DESIGN. Jangan menambah fitur di luar dokumen tanpa bertanya.

## Cara kerja
1. **Satu sesi = satu fase.** Jangan mengerjakan fase berikutnya sebelum diminta.
2. Di awal fase: baca bagian PRD/DESIGN yang relevan, lalu buat rencana singkat (daftar file yang akan dibuat/diubah) dan tunggu persetujuan sebelum menulis kode.
3. Urutan kerja per fitur: migration → model → service/action → UI Filament → policy/permission → test.
4. Setelah selesai: jalankan `php artisan test` dan `./vendor/bin/pint`, pastikan semua lulus, lalu periksa *Acceptance Criteria* fase tersebut satu per satu.
5. Perbarui `docs/PROGRESS.md` (apa yang selesai, apa yang belum, langkah berikutnya). Catat keputusan atau asumsi di `docs/DECISIONS.md`.
6. Jangan commit atau push tanpa diminta. Jika diminta commit: satu commit per fase, pesan berbahasa Indonesia, misal `feat(fase-2): inti akuntansi & jurnal`.

## Aturan teknis wajib (ringkasan PRD Bagian 2)
- Uang: `DECIMAL(20,2)`, tidak boleh float. Qty stok: `DECIMAL(20,4)`.
- Setiap data bisnis wajib tersaring `company_id` (global scope + trait `BelongsToCompany`).
- Jurnal `posted` tidak boleh diedit/dihapus, koreksi hanya lewat jurnal pembalik.
- Setiap jurnal wajib seimbang (debit = kredit).
- Posting dibungkus `DB::transaction()`, stok dan penomoran memakai `lockForUpdate()`.
- Periode tertutup terkunci.
- Logika bisnis di `app/Domain/*/Services` atau `Actions`, bukan di controller/komponen UI.
- Tarif pajak, akun default, dan penomoran disimpan di database, tidak di-hardcode.
- `declare(strict_types=1);`, enum PHP untuk status/tipe, PSR-12.
- Semua teks UI berbahasa Indonesia lewat `lang/id`.
- Database **PostgreSQL**: tulis migration yang kompatibel PostgreSQL (tanpa fitur khusus MySQL seperti `unsigned`, `->after()`, `ENUM` MySQL, `FIELD()`, `GROUP_CONCAT`). Pencarian teks tanpa membedakan huruf besar/kecil memakai `ILIKE`. Test juga dijalankan di PostgreSQL (database `lumbungos_test`), bukan SQLite.

## Stack
Laravel 12, PHP 8.3+, PostgreSQL 16+ (driver `pgsql`), Filament (versi stabil terbaru) dengan multi-tenancy, Livewire 4, spatie/laravel-permission, spatie/laravel-activitylog, maatwebsite/excel, barryvdh/laravel-dompdf, brick/money, Pest, Pint.

## Perintah
- Jalankan server: `php artisan serve` (atau lewat Laravel Herd)
- Test: `php artisan test`
- Format kode: `./vendor/bin/pint`
- Migrasi ulang + data demo: `php artisan migrate:fresh --seed`

## Jika ragu
Tanyakan dulu. Jangan menebak aturan akuntansi atau pajak. Jika dokumen tidak mengatur, pilih opsi paling aman, lalu catat di `docs/DECISIONS.md`.
