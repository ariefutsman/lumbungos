# Panduan Desain & UI — LumbungOS

> **Untuk AI Agent:** Dokumen ini melengkapi `docs/PRD-Aplikasi-Akuntansi-SaaS.md`. PRD mengatur **apa** yang dibangun, dokumen ini mengatur **tampilannya**. Terapkan dokumen ini mulai **Fase 0** (tema, logo, font) dan saat membangun halaman masuk (Fase 1) serta dasbor (Fase 11). Jika ada konflik, fungsi mengikuti PRD dan tampilan mengikuti dokumen ini.

---

## 1. Identitas Merek

| Item | Nilai |
|---|---|
| Nama produk | **LumbungOS** (huruf "OS" kapital, tanpa spasi) |
| Tagline | *Satu sistem untuk keuangan, stok, dan cabang usaha Anda.* |
| Konsep logo | **Lumbung Data**: atap lumbung Nusantara di atas susunan 6 blok data. Bulatan emas di atap adalah butir padi sekaligus huruf "O". Satu blok emas di kanan atas melambangkan pertumbuhan. |
| Bahasa UI | Bahasa Indonesia, sapaan "Anda" |

Aturan penulisan nama di teks:
- Wordmark: `Lumbung` berwarna utama + `OS` berwarna emas.
- Di teks biasa: tulis "LumbungOS" tanpa pewarnaan.
- Jangan disingkat menjadi "LOS" atau "Lumbung".

---

## 2. Token Desain

### 2.1 Warna

| Token | Hex | Pemakaian |
|---|---|---|
| `primary` / Hijau Lumbung | `#0F3D3E` | Sidebar, tombol utama, teks judul, logo |
| `primary-hover` | `#0A2A2B` | Hover tombol & tautan |
| `accent` / Emas Padi | `#E0A526` | Aksen logo, batang grafik bulan berjalan, avatar, fokus input |
| `accent-text` / Emas Tua | `#A8690F` | "OS" pada wordmark di latar terang (kontras teks lolos) |
| `bg` / Putih Beras | `#F5F7F6` | Latar halaman |
| `surface` | `#FFFFFF` | Kartu, panel, input |
| `border` | `#DDE3E1` | Garis kartu |
| `border-input` | `#C9D2CF` | Garis input & tombol sekunder |
| `divider` | `#EEF2F0` | Pemisah baris di daftar/tabel |
| `text` | `#0F3D3E` | Teks utama |
| `text-muted` | `#5B6664` | Label, keterangan |
| `text-body` | `#3F4A48` | Isi tabel/sekunder |
| `on-primary-muted` | `#D6E2DF` | Teks di atas hijau (menu tidak aktif, paragraf) |
| `on-primary-subtle` | `#A9BDB8` | Keterangan kecil di atas hijau |
| `success` | `#1F7A4D` | Tren naik, status lunas |
| `danger` | `#A33A12` | Jatuh tempo, stok kurang, error |
| `badge-warning-bg` / `-text` | `#FBF1DC` / `#7A4C08` | Badge peringatan |

Aturan kontras: teks minimal 4.5:1 terhadap latar. **Jangan** memakai `#E0A526` untuk teks kecil di latar putih. Pakai `#A8690F` atau `#7A4C08`.

### 2.2 Tipografi

| Peran | Font | Bobot | Ukuran |
|---|---|---|---|
| Wordmark & judul halaman | Space Grotesk | 700 | 30–48 px, `letter-spacing: -0.02em` |
| Judul kartu/seksi | Inter | 600 | 18 px |
| Angka ringkasan (stat) | Space Grotesk | 700 | 24 px |
| Teks isi | Inter | 400–500 | 15–16 px |
| Label kecil | Inter | 500–600 | 13–14 px |

Muat lewat Google Fonts atau self-host (disarankan di produksi):
`https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap`

### 2.3 Bentuk & Jarak

| Token | Nilai |
|---|---|
| Radius kartu | 16 px (kartu besar logo/brand: 20 px) |
| Radius tombol & input | 10 px |
| Radius badge / avatar | 999 px |
| Tinggi tombol & input | 44–50 px (minimal 44 px, ramah sentuh untuk kasir di tablet) |
| Jarak antar kartu | 16 px |
| Padding kartu | 18–24 px |
| Padding konten halaman | 24–32 px |
| Bayangan | Tidak ada. Pakai border 1 px `#DDE3E1` |

Larangan gaya: tanpa gradien, tanpa emoji di UI, tanpa kartu dengan border aksen di sisi kiri.

---

## 3. File Logo (SVG)

Simpan di `public/images/brand/`. Semua memakai `viewBox="0 0 120 120"`.

### 3.1 `logo-mark.svg` (latar terang)
```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" role="img" aria-label="LumbungOS">
  <path d="M16 62 C24 34 42 14 60 9 C78 14 96 34 104 62 Z" fill="#0F3D3E"/>
  <circle cx="60" cy="42" r="7" fill="#E0A526"/>
  <rect x="30" y="70" width="16" height="16" rx="3" fill="#0F3D3E"/>
  <rect x="52" y="70" width="16" height="16" rx="3" fill="#0F3D3E"/>
  <rect x="74" y="70" width="16" height="16" rx="3" fill="#E0A526"/>
  <rect x="30" y="92" width="16" height="16" rx="3" fill="#0F3D3E"/>
  <rect x="52" y="92" width="16" height="16" rx="3" fill="#0F3D3E"/>
  <rect x="74" y="92" width="16" height="16" rx="3" fill="#0F3D3E"/>
</svg>
```

### 3.2 `logo-mark-light.svg` (latar gelap/hijau)
Sama dengan 3.1, tetapi semua `#0F3D3E` diganti `#F5F7F6`. Elemen emas tetap `#E0A526`.

### 3.3 `logo-mark-mono.svg` (satu warna, untuk cetak faktur, struk & stempel)
```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" role="img" aria-label="LumbungOS">
  <path d="M16 62 C24 34 42 14 60 9 C78 14 96 34 104 62 Z" fill="#141414"/>
  <circle cx="60" cy="42" r="7" fill="#FFFFFF"/>
  <rect x="30" y="70" width="16" height="16" rx="3" fill="#141414"/>
  <rect x="52" y="70" width="16" height="16" rx="3" fill="#141414"/>
  <rect x="75.5" y="71.5" width="13" height="13" rx="2" fill="#FFFFFF" stroke="#141414" stroke-width="3"/>
  <rect x="30" y="92" width="16" height="16" rx="3" fill="#141414"/>
  <rect x="52" y="92" width="16" height="16" rx="3" fill="#141414"/>
  <rect x="74" y="92" width="16" height="16" rx="3" fill="#141414"/>
</svg>
```

### 3.4 `app-icon.svg` (ikon aplikasi / PWA, sumber favicon)
```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">
  <rect width="120" height="120" rx="28" fill="#0F3D3E"/>
  <g transform="translate(18 16) scale(0.7)">
    <path d="M16 62 C24 34 42 14 60 9 C78 14 96 34 104 62 Z" fill="#F5F7F6"/>
    <circle cx="60" cy="42" r="7" fill="#E0A526"/>
    <rect x="30" y="70" width="16" height="16" rx="3" fill="#F5F7F6"/>
    <rect x="52" y="70" width="16" height="16" rx="3" fill="#F5F7F6"/>
    <rect x="74" y="70" width="16" height="16" rx="3" fill="#E0A526"/>
    <rect x="30" y="92" width="16" height="16" rx="3" fill="#F5F7F6"/>
    <rect x="52" y="92" width="16" height="16" rx="3" fill="#F5F7F6"/>
    <rect x="74" y="92" width="16" height="16" rx="3" fill="#F5F7F6"/>
  </g>
</svg>
```

### 3.5 `favicon.svg` (versi sederhana untuk ukuran 16–32 px)
Enam blok digabung menjadi satu badan agar tetap terbaca di ukuran kecil:
```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">
  <rect width="120" height="120" rx="28" fill="#0F3D3E"/>
  <g transform="translate(18 16) scale(0.7)">
    <path d="M16 62 C24 34 42 14 60 9 C78 14 96 34 104 62 Z" fill="#F5F7F6"/>
    <rect x="30" y="70" width="60" height="38" rx="5" fill="#F5F7F6"/>
    <rect x="74" y="70" width="16" height="16" rx="3" fill="#E0A526"/>
  </g>
</svg>
```
Buat juga `favicon.ico` (16/32/48) dan `apple-touch-icon.png` (180×180) dari `app-icon.svg`.

### 3.6 Lockup (logo + wordmark)
Buat sebagai Blade component `resources/views/components/brand-logo.blade.php` (bukan gambar), dengan prop `variant` = `dark-text` | `light-text` | `mono` dan `size` = `sm` | `md` | `lg`:
- Mark di kiri, jarak 10–14 px, lalu teks `Lumbung` + `<span>OS</span>`.
- Font Space Grotesk 700, `letter-spacing: -0.02em`.
- `dark-text` (latar terang): Lumbung `#0F3D3E`, OS `#A8690F`.
- `light-text` (latar hijau): Lumbung `#F5F7F6`, OS `#E0A526`.
- `mono`: semua `#141414`.
- Ukuran tinggi mark: sm 34 px (teks 22 px), md 48 px (teks 30 px), lg 96 px (teks 64 px).

Pemakaian per media:
| Media | Versi |
|---|---|
| Sidebar aplikasi | `light-text`, sm |
| Halaman masuk (panel kiri) | `light-text`, md |
| PDF faktur, laporan, struk | `mono` (atau `dark-text` jika cetak berwarna) |
| Email notifikasi | `dark-text`, md (PNG hasil render) |

Ruang kosong minimum di sekitar logo: setinggi bulatan emas × 2. Ukuran minimum mark: 24 px (di bawah itu pakai `favicon.svg`).

---

## 4. Penerapan di Filament

### 4.1 Panel Provider (`app/Providers/Filament/AppPanelProvider.php`)
```php
->brandName('LumbungOS')
->brandLogo(fn () => view('components.brand-logo', ['variant' => 'light-text', 'size' => 'sm']))
->brandLogoHeight('2.25rem')
->favicon(asset('images/brand/favicon.svg'))
->font('Inter')
->colors([
    'primary' => Color::hex('#0F3D3E'),
    'warning' => Color::hex('#E0A526'),
    'success' => Color::hex('#1F7A4D'),
    'danger'  => Color::hex('#A33A12'),
    'gray'    => Color::Slate,
])
->viteTheme('resources/css/filament/app/theme.css')
->login(\App\Filament\Pages\Auth\Login::class)
->sidebarCollapsibleOnDesktop()
```
Sesuaikan nama method/namespace dengan versi Filament yang terpasang (cek dokumentasi resmi versi tersebut).

### 4.2 Tema kustom (`php artisan make:filament-theme app`)
Tujuan: sidebar hijau, latar halaman Putih Beras, kartu ber-border tanpa bayangan, judul memakai Space Grotesk.

Contoh arah CSS (agent wajib memeriksa nama kelas `fi-*` pada versi Filament yang terpasang):
```css
@import url('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&display=swap');

.fi-body { background-color: #F5F7F6; }

/* Sidebar hijau */
.fi-sidebar, .fi-sidebar-header { background-color: #0F3D3E; }
.fi-sidebar-item-button { color: #D6E2DF; border-radius: 10px; min-height: 44px; }
.fi-sidebar-item-button:hover { background-color: rgba(245, 247, 246, 0.08); }
.fi-sidebar-item-active .fi-sidebar-item-button { background-color: #F5F7F6; color: #0F3D3E; font-weight: 600; }
.fi-sidebar-group-label { color: #A9BDB8; }

/* Kartu & widget */
.fi-section, .fi-wi-stats-overview-stat, .fi-ta-ctn {
  box-shadow: none; border: 1px solid #DDE3E1; border-radius: 16px;
}

/* Judul */
.fi-header-heading, .fi-wi-stats-overview-stat-value {
  font-family: 'Space Grotesk', system-ui, sans-serif; letter-spacing: -0.02em;
}

/* Tombol & input */
.fi-btn, .fi-input-wrp { border-radius: 10px; }
.fi-input-wrp:focus-within { --tw-ring-color: #E0A526; }
```

### 4.3 Menu Navigasi (urutan & ikon Heroicons)
| Urutan | Menu | Ikon | Isi (lihat PRD) |
|---|---|---|---|
| 1 | Dasbor | `heroicon-o-squares-2x2` | Bagian 6 dokumen ini |
| 2 | Penjualan | `heroicon-o-arrow-trending-up` | Faktur, retur, penerimaan |
| 3 | Pembelian | `heroicon-o-shopping-cart` | Faktur pembelian, retur, pembayaran |
| 4 | Kas & Bank | `heroicon-o-building-library` | Kas masuk/keluar, transfer, mutasi bank, rekonsiliasi |
| 5 | Persediaan | `heroicon-o-cube` | Produk, stok, penyesuaian, transfer, opname |
| 6 | Jurnal & Buku Besar | `heroicon-o-book-open` | Jurnal umum, COA, buku besar |
| 7 | Laporan | `heroicon-o-document-text` | Laporan keuangan & operasional |
| 8 | Pajak | `heroicon-o-receipt-percent` | Tarif, rekap PPN/PPh |
| 9 | Pengaturan | `heroicon-o-cog-6-tooth` | Perusahaan, cabang, gudang, user, periode |

Menu disembunyikan otomatis sesuai hak akses (PRD Bagian 5). Pakai `navigationGroup` jika sub-menu lebih dari 4.

---

## 5. Halaman Masuk (Login)

Kelas: `App\Filament\Pages\Auth\Login` (extends halaman login bawaan Filament), view Blade kustom.

### 5.1 Tata letak
- Root: `min-height: 100vh`, `display: flex; flex-wrap: wrap`.
- **Panel kiri** (`flex: 1 1 480px`), latar `#0F3D3E`, padding 56/64 px, kolom dengan `justify-content: space-between`:
  1. Lockup `light-text` ukuran md.
  2. Headline (Space Grotesk 44 px, 700, `line-height 1.1`, maks. lebar 520 px): **"Satu sistem untuk keuangan, stok, dan cabang usaha Anda."**
  3. Tiga poin keunggulan. Penanda berupa kotak 10 px emas radius 3 px, teks 17 px `#D6E2DF`:
     - Jurnal, buku besar, dan laporan keuangan tersusun otomatis dari setiap transaksi.
     - Stok tercatat per gudang, piutang dan utang terpantau per pelanggan dan supplier.
     - PPN dan PPh dihitung otomatis, tutup buku bulanan tinggal klik.
  4. Footer 14 px `#A9BDB8`: "© {tahun} LumbungOS".
- **Panel kanan** (`flex: 1 1 420px`), latar `#F5F7F6`, form berada di tengah dengan lebar maks. 400 px:
  1. Judul H1 32 px Space Grotesk: **"Masuk ke akun Anda"**
  2. Subjudul 16 px muted: "Selamat datang kembali. Silakan masuk untuk melanjutkan."
  3. Field **Email** (placeholder `nama@usaha.com`)
  4. Field **Kata sandi** (placeholder "Minimal 8 karakter"), tautan **"Lupa kata sandi?"** sejajar label di kanan
  5. Checkbox **"Ingat saya di perangkat ini"**
  6. Tombol utama penuh lebar, tinggi 50 px: **"Masuk"**
  7. Teks tengah: "Belum punya akun? **Daftarkan usaha Anda**" → halaman registrasi perusahaan (PRD 4)
- Layar sempit (< ~900 px): kedua panel tersusun vertikal. Panel kiri boleh dipendekkan (cukup logo + headline, poin keunggulan disembunyikan di bawah 640 px).

### 5.2 Perilaku
- Validasi: email wajib & format benar, kata sandi wajib. Pesan error dalam Bahasa Indonesia, warna `#A33A12`.
- Rate limit 5 percobaan/menit (PRD 16).
- Setelah masuk:
  - User dengan **1 perusahaan** → langsung ke dasbor perusahaan tersebut.
  - User dengan **banyak perusahaan** → halaman pilih perusahaan (kartu per perusahaan berisi nama, peran, dan logo jika ada).
- Jika langganan habis: tetap bisa masuk, tampilkan banner mode baca-saja (PRD 4.1).
- 2FA (jika aktif): langkah kedua memakai kode 6 digit dengan gaya halaman yang sama.

---

## 6. Dasbor

Halaman: `App\Filament\Pages\Dashboard`. Konten untuk peran **Owner/Akuntan/Admin**. Peran **Kasir** mendapat dasbor sendiri (6.6).

### 6.1 Header halaman
Kiri:
- Judul **"Dasbor"** (Space Grotesk 30 px)
- Baris kedua 15 px muted: `{Nama Perusahaan} · {Bulan Tahun periode}`

Kanan (wrap di layar sempit), semua tinggi 44 px:
1. Dropdown **cabang**: "Semua cabang" + daftar cabang yang boleh diakses user
2. Dropdown **periode**: bulan-tahun, default bulan berjalan
3. Tombol utama **"+ Transaksi baru"** → menu: Faktur Penjualan, Faktur Pembelian, Kas Masuk, Kas Keluar, Transfer Kas/Bank, Jurnal Umum (hanya yang diizinkan perannya)
4. Avatar inisial user (lingkaran emas, teks hijau) → menu profil, ganti perusahaan, keluar

Filter cabang & periode disimpan di session dan berlaku ke semua widget.

### 6.2 Baris 1: Kartu ringkasan (`StatsOverviewWidget`, 5 kartu)
Grid `repeat(auto-fit, minmax(190px, 1fr))`, gap 16 px. Setiap kartu berisi label 14 px muted, nilai Space Grotesk 24 px, dan catatan 13 px berwarna sesuai status.

| Kartu | Nilai | Catatan | Warna catatan |
|---|---|---|---|
| Kas & Bank | Total saldo akun `is_cash_bank` per tanggal akhir periode | "{n} rekening, {m} cabang" | muted |
| Penjualan bulan ini | Total DPP faktur penjualan posted − retur, periode terpilih | "+/−x% dari {bulan lalu}" | success jika naik, danger jika turun |
| Laba bulan ini | Pendapatan − HPP − beban (periode) | "Margin x%" | success jika ≥ 0, danger jika rugi |
| Piutang jatuh tempo | Sisa piutang faktur dengan `due_date < hari ini` | "{n} faktur lewat tempo" | danger jika > 0 |
| Utang jatuh tempo | Sisa utang dengan `due_date ≤ hari ini + 7` | "{n} tagihan minggu ini" | danger jika > 0 |

Format nilai ringkas: `Rp 248,7 jt`, `Rp 1,2 M`, `Rp 850 rb`. Nilai penuh muncul di tooltip. Setiap kartu bisa diklik ke laporan terkait.

### 6.3 Baris 2 (dua kolom, `minmax(420px, 1fr)`)

**Kiri — "Penjualan 12 bulan terakhir"** (`ChartWidget`, tipe bar):
- 12 batang bulanan (Jan–Des, label 3 huruf bahasa Indonesia: Jan, Feb, Mar, Apr, Mei, Jun, Jul, Agu, Sep, Okt, Nov, Des)
- Batang bulan berjalan berwarna `#E0A526`, bulan lain `#0F3D3E`, radius atas 6 px
- Nilai dalam juta Rupiah di atas batang. Keterangan kanan atas: "dalam juta Rupiah"
- Tinggi area grafik ±200 px, tanpa garis grid berlebihan

**Kanan — "Faktur jatuh tempo 7 hari"** (`TableWidget` ringkas, maks. 5 baris):
- Kolom (layout daftar): nama pelanggan (tebal), di bawahnya `{nomor faktur} · jatuh tempo {tgl bln}`, dan sisa tagihan di kanan
- Urut jatuh tempo terdekat. Tautan kanan atas: "Lihat semua" → laporan umur piutang
- Kosong: "Tidak ada faktur yang jatuh tempo dalam 7 hari."

### 6.4 Baris 3 — "Stok di bawah minimum" (`TableWidget`, lebar penuh)
- Kolom: Produk, Gudang (format `{gudang} · {cabang}`), Sisa (tebal, `#A33A12`, rata kanan), Minimum (rata kanan)
- Data: `stock_balances.qty < products.min_stock`, sesuai filter cabang, maks. 5 baris, urut persentase kekurangan terbesar
- Tautan kanan atas: "Buat pesanan pembelian" → form pembelian dengan produk terisi
- Tabel bisa digulir horizontal di layar sempit (`min-width: 560px`)
- Kosong: "Semua stok aman."

### 6.5 Performa
- Setiap widget dimuat lazy (`protected static bool $isLazy = true`), cache 5 menit per kombinasi company + cabang + periode, dibersihkan saat ada posting jurnal.
- Query memakai `period_balances` dan index sesuai PRD 12.4.

### 6.6 Dasbor Kasir
Hanya untuk cabang miliknya, hari ini:
- Kartu: Penjualan hari ini, Jumlah transaksi, Kas di laci (saldo akun kas cabang)
- Tombol besar: "+ Penjualan tunai"
- Daftar 10 transaksi terakhir buatannya

---

## 7. Pola Komponen Umum (untuk halaman lain)

| Komponen | Aturan |
|---|---|
| Tombol utama | Latar `#0F3D3E`, teks putih 600, radius 10, tinggi 44+. Satu tombol utama per layar. |
| Tombol sekunder | Latar putih, border `#C9D2CF`, teks `#0F3D3E` |
| Tombol bahaya (void) | Teks/border `#A33A12`, wajib konfirmasi modal + alasan |
| Input | Tinggi 44–48, border `#C9D2CF`, fokus outline emas 2 px |
| Angka uang | Rata kanan, `font-variant-numeric: tabular-nums`, format `Rp 1.234.567` (desimal hanya bila ≠ 0) |
| Status dokumen | Badge: Draft (abu), Posted (hijau `#1F7A4D`), Void (merah `#A33A12`), Lunas/Sebagian/Belum bayar/Lewat tempo |
| Tanggal | `d/m/Y` di tabel, `8 Des 2026` di teks |
| Status kosong | Satu kalimat jelas + satu tombol aksi, tanpa ilustrasi besar |
| Konfirmasi | Modal Filament, judul berupa pertanyaan, tombol aksi berlabel kata kerja ("Posting", "Void faktur") |

---

## 8. Dokumen Cetak (PDF faktur, laporan, struk)
- Header: lockup `mono` (atau `dark-text` bila berwarna) di kiri, data perusahaan (nama, alamat, NPWP, telepon) di kanan.
- Font PDF: Inter (embed). Ukuran teks isi ≥ 10 pt, judul 16–18 pt.
- Warna aksen di PDF hanya `#0F3D3E` untuk garis header tabel.
- Struk thermal 58/80 mm: logo `mono` lebar 32 mm, teks monospace.

---

## 9. Checklist Penerimaan Desain (Acceptance Criteria)
- [ ] Semua file di Bagian 3 ada di `public/images/brand/`, dan favicon tampil di tab browser.
- [ ] Komponen `<x-brand-logo>` tersedia dengan 3 varian dan 3 ukuran.
- [ ] Sidebar berwarna hijau, menu aktif berlatar Putih Beras, urutan menu sesuai 4.3.
- [ ] Halaman masuk sesuai Bagian 5, rapi di lebar 1440 px dan 390 px.
- [ ] Dasbor menampilkan 5 kartu, grafik 12 bulan, faktur jatuh tempo, dan stok minimum, serta berubah saat filter cabang/periode diganti.
- [ ] Dasbor kasir berbeda dan hanya menampilkan cabangnya.
- [ ] Tidak ada teks dengan kontras di bawah 4.5:1 (cek dengan Lighthouse/axe).
- [ ] Semua teks UI berbahasa Indonesia (`lang/id`).

## 10. Referensi Visual
Mockup resmi (logo, penerapan, halaman masuk, dasbor): https://claude.ai/artifact/LU1Pfd4KrFmVqsoe4aF49R
Angka dan nama di mockup dasbor adalah **data contoh**, jangan disalin ke seeder produksi.
