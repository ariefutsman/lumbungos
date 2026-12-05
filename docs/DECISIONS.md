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
