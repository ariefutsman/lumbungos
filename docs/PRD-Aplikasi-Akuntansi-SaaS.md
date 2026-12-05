# PRD & Spesifikasi Teknis — LumbungOS (Aplikasi Akuntansi SaaS)

> **Untuk AI Agent:** Baca juga `docs/DESIGN-LumbungOS.md` untuk tampilan. Dokumen ini adalah sumber kebenaran (source of truth) untuk seluruh pembangunan aplikasi. Kerjakan **per fase sesuai urutan di Bagian 14**, jangan lompat fase. Setiap fase selesai jika seluruh *Acceptance Criteria* terpenuhi dan test lulus. Jika ada hal yang ambigu, ikuti **Aturan Umum (Bagian 2)**, lalu catat asumsi di `docs/DECISIONS.md`.

---

## 1. Ringkasan Produk

| Item | Keterangan |
|---|---|
| Nama produk | **LumbungOS** (simpan di `config/app.php`); identitas visual & UI: lihat `docs/DESIGN-LumbungOS.md` |
| Jenis | Aplikasi web SaaS akuntansi untuk usaha umum (dagang, jasa, manufaktur ringan) |
| Model bisnis | Dijual ke banyak usaha (multi-tenant), langganan per paket |
| Pengguna | Pemilik usaha, akuntan, kasir, admin |
| Bahasa UI | Bahasa Indonesia |
| Mata uang | IDR (Rupiah), format `Rp 1.234.567,00` |
| Zona waktu default | Asia/Jakarta (bisa diubah per perusahaan) |

### 1.1 Cakupan Fitur Utama
1. Multi-tenant (banyak perusahaan dalam satu aplikasi, data terisolasi)
2. Multi-cabang dan multi-gudang
3. Chart of Accounts (COA) fleksibel + template default
4. Jurnal umum (double-entry) sebagai sumber data tunggal
5. Penjualan, pembelian, kas & bank
6. Persediaan/stok per gudang (perpetual, metode rata-rata tertimbang)
7. Piutang (AR) per pelanggan & utang (AP) per supplier
8. Pajak otomatis: PPN (Masukan/Keluaran) dan PPh (21, 23, 4 ayat 2, Final UMKM)
9. Impor data dari Excel & impor mutasi bank + rekonsiliasi bank
10. Tutup buku bulanan & tahunan
11. Laporan keuangan & operasional
12. Hak akses berbasis peran: Admin, Kasir, Akuntan, Owner
13. Audit log

### 1.2 Di Luar Cakupan (versi 1)
- Penggajian lengkap (payroll) — PPh 21 hanya dicatat sebagai potongan manual/terhitung sederhana
- Multi mata uang
- Integrasi langsung API bank (hanya impor file mutasi)
- Integrasi e-Faktur / Coretax otomatis (hanya ekspor data pendukung)
- Aplikasi mobile native
- Manufaktur (BOM / work order)

---

## 2. Aturan Umum untuk AI Agent

1. **Uang tidak boleh pakai float.** Gunakan `DECIMAL(20,2)` di database dan `brick/money` atau string/BCMath di PHP. Kuantitas stok `DECIMAL(20,4)`.
2. **Setiap query data bisnis wajib tersaring `company_id`.** Gunakan Global Scope + trait `BelongsToCompany`. Tidak boleh ada endpoint yang bisa membaca data perusahaan lain.
3. **Jurnal yang sudah `posted` tidak boleh diedit atau dihapus.** Koreksi hanya melalui jurnal pembalik (reversal).
4. **Setiap jurnal wajib seimbang** (total debit = total kredit) — validasi di service layer dan di database (cek sebelum commit).
5. **Semua operasi posting dibungkus `DB::transaction()`** dan memakai `lockForUpdate()` untuk stok dan penomoran dokumen.
6. **Periode yang sudah ditutup terkunci.** Tidak ada transaksi baru/ubah/batal dengan tanggal di periode tertutup.
7. **Logika bisnis ada di Service/Action class**, bukan di Controller atau komponen UI.
8. **Semua tarif pajak, akun default, dan penomoran dapat dikonfigurasi** — tidak boleh di-hardcode di kode.
9. **Soft delete** untuk master data; data transaksi memakai status (`draft`, `posted`, `void`).
10. Tulis test (Pest) untuk setiap service yang menyentuh jurnal, stok, pajak, dan tutup buku.
11. Ikuti PSR-12, gunakan `declare(strict_types=1);`, enum PHP untuk status/tipe.
12. Catat keputusan desain di `docs/DECISIONS.md`, progres di `docs/PROGRESS.md`.

---

## 3. Teknologi

| Lapisan | Pilihan |
|---|---|
| Backend | Laravel 12, PHP 8.3+ |
| Database | PostgreSQL 16+ (driver `pgsql`); test memakai database PostgreSQL terpisah `lumbungos_test` |
| UI / Admin panel | Filament (versi stabil terbaru) dengan fitur **Multi-tenancy** bawaan (tenant = `Company`) |
| Interaktivitas | Livewire 3 + Alpine.js (bawaan Filament) |
| Hak akses | `spatie/laravel-permission` (dengan team = company) atau `bezhansalleh/filament-shield` |
| Impor/Ekspor Excel | `maatwebsite/excel` atau `openspout/openspout` |
| PDF | `barryvdh/laravel-dompdf` |
| Uang | `brick/money` |
| Audit log | `spatie/laravel-activitylog` |
| Queue | Database queue (bisa Redis di produksi) untuk impor besar & laporan berat |
| Testing | Pest |
| Code style | Laravel Pint |

---

## 4. Arsitektur Multi-Tenant

- **Single database, shared schema**, setiap tabel bisnis punya kolom `company_id` (FK, indexed).
- Tenant = `companies`. Satu user bisa menjadi anggota banyak perusahaan dengan peran berbeda (tabel pivot `company_user`).
- URL panel: `/app/{company_slug}/...` (fitur tenancy Filament).
- Super Admin platform (pemilik SaaS) punya panel terpisah: `/platform` untuk kelola perusahaan, paket langganan, dan status aktif.
- Saat perusahaan baru dibuat (onboarding) → otomatis jalankan `CompanySetupService`:
  1. Buat cabang default "Pusat" dan gudang default "Gudang Utama"
  2. Salin template COA default (Bagian 6.2)
  3. Buat pengaturan pajak default (Bagian 9)
  4. Buat mapping akun default (Bagian 6.3)
  5. Buat periode akuntansi tahun berjalan (12 periode bulanan)
  6. Buat format penomoran dokumen default
  7. Jadikan user pembuat sebagai **Owner**

### 4.1 Langganan (sederhana)
- Tabel `plans` (nama, harga, batas cabang, batas gudang, batas user, fitur).
- Tabel `subscriptions` (company_id, plan_id, mulai, berakhir, status).
- Middleware `EnsureSubscriptionActive`: jika kedaluwarsa → mode baca-saja (read only).
- Pembayaran langganan dicatat manual oleh Super Admin (integrasi payment gateway di luar cakupan v1).

---

## 5. Peran & Hak Akses

| Modul / Aksi | Owner | Admin | Akuntan | Kasir |
|---|:-:|:-:|:-:|:-:|
| Pengaturan perusahaan, cabang, gudang | ✅ | ✅ | ❌ | ❌ |
| Kelola user & peran | ✅ | ✅ | ❌ | ❌ |
| Master pelanggan, supplier, produk | ✅ | ✅ | ✅ | 👁️ |
| COA & mapping akun | ✅ | ❌ | ✅ | ❌ |
| Pengaturan pajak | ✅ | ❌ | ✅ | ❌ |
| Penjualan (buat/posting) | ✅ | ✅ | ✅ | ✅ (cabang sendiri) |
| Pembelian (buat/posting) | ✅ | ✅ | ✅ | ❌ |
| Penerimaan / pembayaran kas | ✅ | ✅ | ✅ | ✅ (kas cabang sendiri) |
| Jurnal umum manual | ✅ | ❌ | ✅ | ❌ |
| Void / jurnal pembalik | ✅ | ❌ | ✅ | ❌ |
| Persediaan (penyesuaian, transfer, opname) | ✅ | ✅ | ✅ | ❌ |
| Impor Excel / mutasi bank | ✅ | ✅ | ✅ | ❌ |
| Rekonsiliasi bank | ✅ | ❌ | ✅ | ❌ |
| Tutup buku bulanan | ✅ | ❌ | ✅ | ❌ |
| Tutup buku tahunan / buka kembali periode | ✅ | ❌ | ❌ | ❌ |
| Laporan keuangan | ✅ | 👁️ | ✅ | ❌ |
| Laporan penjualan harian (kasir) | ✅ | ✅ | ✅ | ✅ (milik sendiri) |
| Audit log | ✅ | ✅ | 👁️ | ❌ |

✅ = penuh, 👁️ = lihat saja, ❌ = tidak ada akses.

- Setiap user bisa dibatasi ke **cabang tertentu** (`branch_user`). Kasir wajib terikat ke minimal satu cabang.
- Permission diberi nama format `modul.aksi`, contoh: `sales.create`, `sales.post`, `journal.void`, `period.close_month`.

---

## 6. Inti Akuntansi

### 6.1 Prinsip
- Sistem **double-entry**. Seluruh laporan keuangan dihitung dari `journal_lines` dengan status jurnal `posted`.
- Setiap dokumen sumber (faktur, pembayaran, transfer stok, dll.) menghasilkan **satu jurnal** yang terhubung (`source_type`, `source_id` — polymorphic).
- Setiap baris jurnal menyimpan `branch_id` agar laporan bisa difilter per cabang.

### 6.2 Template COA Default
Struktur bertingkat (header & detail). Hanya akun **detail** yang bisa dipakai di jurnal.

```
1     ASET
1-1   Aset Lancar
1-1100  Kas
1-1101    Kas Besar
1-1102    Kas Kecil
1-1200  Bank
1-1201    Bank (rekening utama)
1-1300  Piutang Usaha
1-1400  Persediaan Barang Dagang
1-1500  PPN Masukan
1-1600  Uang Muka Pembelian
1-1700  Pajak Dibayar di Muka (PPh 23 dipotong pihak lain)
1-1800  Biaya Dibayar di Muka
1-2   Aset Tetap
1-2100  Peralatan
1-2200  Kendaraan
1-2300  Bangunan
1-2900  Akumulasi Penyusutan

2     LIABILITAS
2-1100  Utang Usaha
2-1200  PPN Keluaran
2-1300  Utang PPh 21
2-1400  Utang PPh 23
2-1500  Utang PPh 4 ayat 2
2-1600  Utang PPh Final UMKM
2-1700  Uang Muka Penjualan
2-1800  Utang Lain-lain
2-2100  Utang Bank Jangka Panjang

3     EKUITAS
3-1000  Modal Pemilik
3-2000  Prive
3-3000  Laba Ditahan
3-4000  Laba Tahun Berjalan  (akun sistem, tidak bisa dijurnal manual)
3-9000  Saldo Awal Ekuitas (opening balance equity)

4     PENDAPATAN
4-1000  Penjualan
4-1100  Retur Penjualan
4-1200  Diskon Penjualan
4-2000  Pendapatan Jasa
4-9000  Pendapatan Lain-lain

5     HARGA POKOK PENJUALAN
5-1000  HPP Barang Dagang
5-2000  Selisih Persediaan (penyesuaian/opname)

6     BEBAN OPERASIONAL
6-1000  Beban Gaji
6-2000  Beban Sewa
6-3000  Beban Listrik, Air & Internet
6-4000  Beban Transportasi
6-5000  Beban Penyusutan
6-6000  Beban Administrasi Bank
6-7000  Beban Pajak
6-9000  Beban Lain-lain

7     PENDAPATAN & BEBAN NON-OPERASIONAL
7-1000  Pendapatan Bunga
7-2000  Beban Bunga
```

Atribut akun: `code`, `name`, `type` (enum: asset, liability, equity, revenue, cogs, expense, other_income, other_expense), `normal_balance` (debit/credit), `parent_id`, `is_header`, `is_system`, `is_active`, `is_cash_bank` (untuk laporan arus kas & pilihan kas/bank).

Aturan:
- Akun `is_system = true` tidak boleh dihapus; kodenya boleh diubah.
- Akun yang sudah punya transaksi tidak boleh dihapus, hanya dinonaktifkan.
- Kode akun unik per perusahaan.

### 6.3 Mapping Akun Default (`account_mappings`)
Kunci yang wajib ada per perusahaan (bisa diubah Akuntan/Owner):

| Kunci | Default |
|---|---|
| `sales_revenue` | 4-1000 |
| `sales_return` | 4-1100 |
| `sales_discount` | 4-1200 |
| `accounts_receivable` | 1-1300 |
| `accounts_payable` | 2-1100 |
| `inventory` | 1-1400 |
| `cogs` | 5-1000 |
| `inventory_adjustment` | 5-2000 |
| `vat_in` | 1-1500 |
| `vat_out` | 2-1200 |
| `pph21_payable` | 2-1300 |
| `pph23_payable` | 2-1400 |
| `pph4_2_payable` | 2-1500 |
| `pph_final_umkm_payable` | 2-1600 |
| `prepaid_tax_pph23` | 1-1700 |
| `customer_deposit` | 2-1700 |
| `supplier_deposit` | 1-1600 |
| `retained_earnings` | 3-3000 |
| `current_year_earnings` | 3-4000 |
| `opening_balance_equity` | 3-9000 |
| `bank_charges` | 6-6000 |

Produk dan kategori produk boleh menimpa (override) akun penjualan, HPP, dan persediaan.

### 6.4 Penomoran Dokumen
Format dapat diatur per jenis dokumen & cabang, contoh: `INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}` → `INV/PST/2026/12/00001`.
Tabel `document_sequences` (company_id, branch_id, doc_type, year, month, last_number) — ambil nomor dengan `lockForUpdate()`.

Jenis dokumen: `JV` (jurnal umum), `SO` (pesanan penjualan, opsional), `INV` (faktur penjualan), `SR` (retur penjualan), `RCV` (penerimaan pembayaran), `PO` (pesanan pembelian, opsional), `BILL` (faktur pembelian), `PR` (retur pembelian), `PAY` (pembayaran ke supplier), `CI` (kas masuk), `CO` (kas keluar), `TRF` (transfer kas/bank), `ADJ` (penyesuaian stok), `ST` (transfer stok antar gudang), `OP` (stok opname).

---

## 7. Modul & Alur Transaksi (beserta Jurnal Otomatis)

Notasi: (D) = debit, (K) = kredit.

### 7.1 Master Data
- **Cabang** (`branches`): kode, nama, alamat, telepon, NPWP cabang (opsional), aktif.
- **Gudang** (`warehouses`): kode, nama, cabang, alamat, aktif. Satu cabang bisa punya banyak gudang.
- **Pelanggan** (`customers`): kode, nama, NPWP/NIK, alamat, telepon, email, batas kredit, termin default (hari), status PKP, akun piutang override (opsional).
- **Supplier** (`suppliers`): kode, nama, NPWP, alamat, kontak, termin default, status PKP.
- **Kategori produk** (`product_categories`): nama, akun override.
- **Satuan** (`units`) dan konversi satuan (`product_units`: satuan, rasio ke satuan dasar).
- **Produk** (`products`): SKU, nama, tipe (`stock` / `non_stock` / `service`), kategori, satuan dasar, harga jual, harga beli terakhir, kena PPN (ya/tidak), minimum stok, akun override, aktif.
- **Rekening kas & bank** = akun COA dengan `is_cash_bank = true` + detail di `cash_bank_accounts` (nama bank, no. rekening, cabang).

### 7.2 Penjualan
Alur: (opsional) Pesanan Penjualan → **Faktur Penjualan** → Penerimaan Pembayaran. Retur penjualan terpisah.

Field faktur: nomor, tanggal, cabang, gudang, pelanggan, termin, jatuh tempo, item (produk, qty, satuan, harga, diskon %/nominal per baris), diskon total, pajak (PPN, PPh 23 dipotong pelanggan jika jasa), catatan, status.

**Jurnal saat posting Faktur Penjualan (kredit):**
```
(D) Piutang Usaha                      = total tagihan
(D) Diskon Penjualan                   = diskon (jika dicatat bruto)
    (K) Penjualan / Pendapatan Jasa    = DPP
    (K) PPN Keluaran                   = PPN
(D) HPP                                = qty × biaya rata-rata (barang stok)
    (K) Persediaan                     = sama
```
Faktur tunai (kasir/POS sederhana): Piutang diganti akun Kas/Bank yang dipilih, sekaligus tercatat lunas.

**Penerimaan pembayaran:** bisa melunasi beberapa faktur sekaligus; mendukung pembayaran sebagian dan uang muka.
```
(D) Kas/Bank                           = diterima
(D) Pajak Dibayar di Muka (PPh 23)     = jika pelanggan memotong PPh 23
    (K) Piutang Usaha                  = total dilunasi
```

**Retur penjualan:** kebalikan dari faktur (pendapatan, PPN, piutang/kas) + stok masuk kembali ke gudang dengan biaya rata-rata saat penjualan asal.

Validasi:
- Stok tidak boleh minus (dapat diatur per perusahaan: `allow_negative_stock`, default `false`).
- Peringatan jika melebihi batas kredit pelanggan (bisa diblokir via pengaturan).

### 7.3 Pembelian
Alur: (opsional) Pesanan Pembelian → **Faktur Pembelian** (sekaligus penerimaan barang) → Pembayaran. Retur pembelian terpisah.

**Jurnal Faktur Pembelian:**
```
(D) Persediaan / Beban (non-stok/jasa) = DPP
(D) PPN Masukan                        = PPN
    (K) Utang Usaha                    = total
    (K) Utang PPh 23 / PPh 4(2)        = jika perusahaan memotong PPh atas jasa supplier
```
Biaya tambahan pembelian (ongkir) boleh dibebankan ke nilai persediaan (dialokasikan proporsional nilai baris).

**Pembayaran ke supplier:**
```
(D) Utang Usaha
    (K) Kas/Bank
```

### 7.4 Kas & Bank
- **Kas Masuk** (penerimaan lain-lain): (D) Kas/Bank, (K) akun pendapatan/lainnya (multi-baris).
- **Kas Keluar** (pengeluaran/biaya): (D) akun beban (multi-baris, bisa dengan PPN Masukan & potong PPh), (K) Kas/Bank.
- **Transfer Kas/Bank** (termasuk antar cabang): (D) akun tujuan, (K) akun asal, opsional biaya admin bank.
- Saldo kas/bank tampil real-time per akun & per cabang.

### 7.5 Jurnal Umum Manual
- Untuk penyesuaian, penyusutan, saldo awal, koreksi.
- Minimal 2 baris, wajib seimbang, akun detail saja, tidak boleh memakai akun sistem tertentu (`current_year_earnings`).
- Bisa dibuat sebagai `draft` lalu `posted`.
- **Jurnal berulang** (recurring, opsional v1.1): template + jadwal bulanan.

### 7.6 Persediaan
- Metode: **perpetual, rata-rata tertimbang bergerak (moving average) per produk per gudang**.
- Tabel `stock_movements` (ledger stok): company_id, product_id, warehouse_id, tanggal, tipe, qty_in, qty_out, unit_cost, total_cost, saldo qty, saldo nilai, avg_cost setelah transaksi, source polymorphic.
- Tabel `stock_balances` (cache): product_id, warehouse_id, qty, avg_cost, value — diperbarui dalam transaksi yang sama dengan `lockForUpdate()`.
- Rumus biaya rata-rata saat barang masuk:
  `avg_baru = (nilai_lama + nilai_masuk) / (qty_lama + qty_masuk)`
- Barang keluar memakai `avg_cost` saat itu.

Transaksi stok:
| Transaksi | Efek stok | Jurnal |
|---|---|---|
| Faktur pembelian | Masuk | lihat 7.3 |
| Faktur penjualan | Keluar | HPP / Persediaan |
| Retur penjualan/pembelian | Masuk/Keluar | kebalikan |
| Penyesuaian stok (ADJ) | Masuk/Keluar | (D/K) Persediaan vs Selisih Persediaan |
| Transfer antar gudang (ST) | Keluar gudang A, masuk gudang B di nilai avg gudang A | Tidak ada jurnal jika satu akun persediaan; jika beda cabang, jurnal dengan `branch_id` berbeda (D Persediaan cabang B, K Persediaan cabang A) |
| Stok opname (OP) | Selisih fisik vs sistem | Jurnal selisih persediaan |
| Saldo awal stok | Masuk | (D) Persediaan, (K) Saldo Awal Ekuitas |

Transaksi stok yang **diposting mundur** (backdate) di periode terbuka memicu **perhitungan ulang avg cost** untuk produk-gudang tersebut dari tanggal itu ke depan, termasuk koreksi jurnal HPP (jalankan via job antrean; catat di audit log).

### 7.7 Piutang & Utang
- Setiap faktur menyimpan `amount_due`, `amount_paid`, `status_bayar` (`unpaid`, `partial`, `paid`, `overdue`).
- Alokasi pembayaran di tabel `payment_allocations` (payment_id, invoice_type, invoice_id, amount).
- Uang muka/deposit dapat dialokasikan ke faktur di kemudian hari.
- Kartu piutang per pelanggan & kartu utang per supplier.
- Laporan umur piutang/utang (aging): Belum jatuh tempo, 1–30, 31–60, 61–90, >90 hari.

### 7.8 Saldo Awal (Onboarding)
Wizard saldo awal pada tanggal mulai pemakaian:
1. Saldo akun neraca (kas, bank, aset tetap, utang lain, modal)
2. Piutang awal per faktur pelanggan
3. Utang awal per faktur supplier
4. Stok awal per produk per gudang (qty & harga pokok)
Selisih otomatis dibebankan ke **Saldo Awal Ekuitas**. Bisa diisi manual atau via impor Excel.

---

## 8. Void & Koreksi
- Dokumen `posted` hanya bisa di-**void** (oleh peran berwenang) dengan alasan wajib.
- Void membuat **jurnal pembalik** bertanggal sama dengan dokumen asli (jika periode masih terbuka) atau tanggal hari ini (jika periode asli sudah ditutup — pilih dan catat pada `docs/DECISIONS.md`; default: tolak void jika periode tertutup).
- Void faktur yang sudah ada pembayaran → wajib void pembayaran terlebih dahulu.
- Void dokumen stok membalik `stock_movements` dan memicu perhitungan ulang avg cost.

---

## 9. Pajak

> ⚠️ Tarif dan aturan pajak Indonesia bisa berubah. **Semua tarif disimpan di tabel `tax_rates` dan bisa diubah per perusahaan.** Nilai default di bawah hanya titik awal dan wajib diverifikasi dengan konsultan pajak klien sebelum produksi.

### 9.1 Pengaturan Perusahaan
- Status **PKP** (Pengusaha Kena Pajak): ya/tidak. Jika tidak PKP → PPN tidak dihitung di penjualan, PPN Masukan masuk ke harga pokok/beban.
- Harga termasuk PPN (inclusive) atau belum (exclusive) — default per perusahaan, bisa diubah per dokumen.
- Skema PPh Final UMKM (aktif/tidak).

### 9.2 Master Tarif (`tax_rates`)
Field: kode, nama, jenis (`vat`, `pph21`, `pph23`, `pph4_2`, `pph_final_umkm`), tarif (%), **pengali DPP** (untuk DPP nilai lain, mis. 11/12), akun pajak, berlaku mulai, berlaku sampai, aktif.

Default awal (wajib diverifikasi):
| Kode | Jenis | Tarif | Pengali DPP | Keterangan |
|---|---|---|---|---|
| PPN12 | vat | 12% | 11/12 | PPN umum dengan DPP nilai lain (tarif efektif 11%) |
| PPN12-LUX | vat | 12% | 1 | Barang mewah (DPP penuh) |
| PPN0 | vat | 0% | 1 | Ekspor / dibebaskan |
| PPH23-2 | pph23 | 2% | 1 | Jasa (rekanan ber-NPWP) |
| PPH23-15 | pph23 | 15% | 1 | Dividen, bunga, royalti, hadiah |
| PPH4-2-SEWA | pph4_2 | 10% | 1 | Sewa tanah/bangunan |
| PPH-FINAL-UMKM | pph_final_umkm | 0,5% | 1 | Dari omzet bruto bulanan |

### 9.3 Rumus Perhitungan
- **Harga exclusive:** `DPP = subtotal_setelah_diskon`; `DPP_pajak = DPP × pengali`; `PPN = round(DPP_pajak × tarif)`.
- **Harga inclusive:** `DPP = total / (1 + tarif × pengali)`; `PPN = total − DPP`.
- PPh dihitung dari DPP (bukan dari total termasuk PPN).
- Pembulatan: ke rupiah penuh (0 desimal) untuk nilai pajak, metode `ROUND_HALF_UP`; aturan pembulatan bisa diubah di pengaturan.
- Pajak dihitung **per dokumen** (bukan per baris) untuk menghindari selisih pembulatan; simpan juga rincian per baris untuk laporan.
- **PPh Final UMKM**: dihitung otomatis di akhir bulan dari total penjualan bruto bulan itu → buat jurnal draft (D) Beban Pajak, (K) Utang PPh Final UMKM, untuk dikonfirmasi Akuntan.

### 9.4 Laporan Pajak
- Rekap PPN Keluaran & PPN Masukan per masa (bulan), selisih kurang/lebih bayar.
- Daftar faktur keluaran/masukan (untuk input ke sistem pajak, ekspor Excel).
- Rekap bukti potong PPh 23 / 4(2) (dipotong & dipungut).
- Rekap PPh Final UMKM per bulan.
- Field nomor faktur pajak & tanggal faktur pajak tersedia di faktur penjualan/pembelian (input manual).

---

## 10. Impor Data

### 10.1 Impor Excel (Master & Saldo Awal)
Yang bisa diimpor: COA, pelanggan, supplier, produk, saldo awal akun, saldo awal piutang/utang, saldo awal stok, jurnal umum.

Alur wajib (untuk semua jenis impor):
1. Unduh **template Excel** (disediakan sistem, header + contoh + sheet petunjuk).
2. Unggah file (maks. 10 MB, `.xlsx` / `.csv`).
3. **Pratinjau & validasi** per baris (tampilkan error per baris & kolom).
4. Konfirmasi → proses di **queue job** dalam transaksi; semua atau tidak sama sekali (atomic) untuk jurnal & saldo awal.
5. Simpan riwayat di `import_batches` (jenis, file, jumlah baris, sukses, gagal, user, waktu) + file error yang bisa diunduh.

### 10.2 Impor Mutasi Bank & Rekonsiliasi
1. Pilih akun bank → unggah file mutasi (`.csv` / `.xlsx`).
2. **Mapping kolom** (tanggal, keterangan, debit, kredit, saldo) — simpan sebagai profil per bank (`bank_import_profiles`) agar impor berikutnya otomatis. Sediakan profil bawaan yang bisa disesuaikan untuk format umum (BCA, Mandiri, BRI, BNI) — format disesuaikan dengan contoh file nyata dari klien.
3. Baris mutasi disimpan di `bank_statement_lines` (status: `unmatched`, `matched`, `created`, `ignored`). Deteksi duplikat via hash (tanggal + nominal + keterangan + saldo).
4. **Pencocokan otomatis** dengan transaksi kas/bank yang sudah ada (nominal sama, tanggal ±3 hari).
5. Untuk yang tidak cocok, user bisa: cocokkan manual, **buat transaksi baru** (kas masuk/keluar, penerimaan pelanggan, pembayaran supplier) langsung dari baris mutasi, atau abaikan.
6. **Aturan otomatis** (`bank_rules`): jika keterangan mengandung kata X → sarankan akun Y (mis. "ADM" → Beban Administrasi Bank).
7. Laporan **rekonsiliasi bank**: saldo menurut bank vs saldo menurut buku, daftar item belum cocok.

---

## 11. Periode & Tutup Buku

### 11.1 Periode
- Tabel `fiscal_years` (tahun, tanggal mulai, tanggal selesai, status) dan `periods` (bulanan, status: `open`, `closed`).
- Tahun buku default Januari–Desember, bisa diatur per perusahaan.

### 11.2 Tutup Buku Bulanan
Checklist sebelum tutup (ditampilkan ke user, yang bersifat blokir ditandai 🔒):
- 🔒 Tidak ada dokumen berstatus `draft` di periode tersebut (atau user memilih menghapus/memindahkannya)
- 🔒 Semua jurnal seimbang (cek integritas)
- 🔒 Tidak ada job perhitungan ulang stok yang masih berjalan
- ⚠️ Rekonsiliasi bank belum selesai (peringatan saja)
- ⚠️ Jurnal PPh Final UMKM belum dibuat (jika aktif)

Proses: set periode `closed`, simpan **snapshot saldo** per akun per cabang (`period_balances`) untuk mempercepat laporan, catat siapa & kapan.
Membuka kembali periode: hanya **Owner**, wajib alasan, tercatat di audit log; periode setelahnya yang tertutup harus dibuka juga (berurutan).

### 11.3 Tutup Buku Tahunan
Syarat: 12 periode bulanan sudah ditutup.
Proses:
1. Hitung laba/rugi bersih tahun berjalan.
2. Buat **jurnal penutup** bertanggal hari terakhir tahun buku: tutup semua akun pendapatan & beban (pendapatan, HPP, beban, lain-lain) ke **Laba Ditahan**.
3. Tutup akun Prive ke Modal (opsional, sesuai pengaturan).
4. Kunci tahun buku; buat tahun buku & 12 periode berikutnya jika belum ada.
5. Saldo akun neraca otomatis terbawa (karena laporan dihitung kumulatif).

Catatan: akun **Laba Tahun Berjalan** di neraca dihitung dinamis (pendapatan − beban tahun berjalan), bukan dari jurnal.

---

## 12. Laporan

Semua laporan: filter tanggal/periode, cabang (satu/semua), bisa **dibandingkan** dengan periode lain (opsional v1.1), ekspor **PDF & Excel**, cetak.

### 12.1 Laporan Keuangan
| Laporan | Isi |
|---|---|
| Jurnal Umum | Semua jurnal per tanggal dengan baris debit/kredit |
| Buku Besar | Per akun: saldo awal, mutasi, saldo berjalan, saldo akhir; klik untuk menuju dokumen sumber |
| Neraca Saldo | Saldo debit/kredit semua akun per tanggal; total harus seimbang |
| Laba Rugi | Pendapatan − HPP = Laba Kotor − Beban Operasional ± Lain-lain = Laba Bersih |
| Neraca | Aset = Liabilitas + Ekuitas (termasuk Laba Tahun Berjalan) |
| Arus Kas | Metode langsung, berdasarkan mutasi akun `is_cash_bank` dikelompokkan operasi/investasi/pendanaan (kategori diatur di akun lawan) |
| Perubahan Ekuitas | Modal awal, tambahan, prive, laba, modal akhir |

### 12.2 Laporan Operasional
- Penjualan: per periode, per pelanggan, per produk, per cabang, per kasir
- Pembelian: per periode, per supplier, per produk
- Kartu piutang & umur piutang; kartu utang & umur utang
- Persediaan: saldo stok per gudang, kartu stok per produk, nilai persediaan, stok di bawah minimum, pergerakan stok
- Kas & bank harian
- Laporan pajak (Bagian 9.4)

### 12.3 Dashboard
- Kartu: Kas & Bank total, Piutang jatuh tempo, Utang jatuh tempo, Penjualan bulan ini, Laba bulan ini
- Grafik: penjualan 12 bulan terakhir, pendapatan vs beban
- Daftar: faktur jatuh tempo 7 hari ke depan, stok di bawah minimum
- Dashboard kasir: hanya penjualan & kas hari ini di cabangnya

### 12.4 Performa
- Laporan dihitung dari `journal_lines` dengan index `(company_id, account_id, date)` dan `(company_id, branch_id, date)`.
- Gunakan `period_balances` (snapshot periode tertutup) + mutasi periode terbuka untuk saldo cepat.
- Laporan > 10.000 baris diekspor via queue, link unduh dikirim lewat notifikasi.

---

## 13. Skema Database (Ringkas)

Semua tabel bisnis memiliki: `id`, `company_id`, `created_by`, `updated_by`, `created_at`, `updated_at`, dan `deleted_at` (jika master data).

```
# Platform & tenant
users, companies, company_user (role), branches, branch_user, warehouses,
plans, subscriptions, company_settings (key-value per perusahaan)

# Akuntansi
accounts, account_mappings, fiscal_years, periods, period_balances,
journals (number, date, branch_id, description, source_type, source_id,
          status, posted_at, posted_by, reversed_journal_id, period_id),
journal_lines (journal_id, account_id, branch_id, debit, credit, memo,
               partner_type, partner_id),
document_sequences

# Master operasional
customers, suppliers, product_categories, units, products, product_units,
cash_bank_accounts, tax_rates

# Transaksi
sales_invoices, sales_invoice_lines, sales_returns, sales_return_lines,
purchase_invoices, purchase_invoice_lines, purchase_returns, purchase_return_lines,
payments (type: receive/pay), payment_allocations,
cash_transactions (type: in/out/transfer), cash_transaction_lines,
document_taxes (taxable polymorphic, tax_rate_id, base, amount)

# Persediaan
stock_movements, stock_balances, stock_adjustments, stock_adjustment_lines,
stock_transfers, stock_transfer_lines, stock_opnames, stock_opname_lines

# Impor & bank
import_batches, bank_import_profiles, bank_statements, bank_statement_lines,
bank_rules, bank_reconciliations

# Sistem
activity_log, notifications, jobs, failed_jobs
```

Constraint penting (PostgreSQL):
- Tipe uang `NUMERIC(20,2)`, qty `NUMERIC(20,4)` (di migration Laravel: `decimal(...)`).
- Enum status/tipe disimpan sebagai `string` + CHECK constraint atau enum PHP, bukan tipe ENUM database.
- Gunakan `jsonb` untuk kolom JSON (pengaturan, data audit).
- `journal_lines`: CHECK `(debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0))`.
- Unique: `(company_id, code)` di accounts, customers, suppliers, products, branches, warehouses; `(company_id, number)` di dokumen.
- FK `company_id` di semua tabel dengan index komposit yang diawali `company_id`.

---

## 14. Rencana Fase Pengerjaan (untuk AI Agent)

Setiap fase: buat migration → model → service → UI (Filament resource/page) → policy/permission → test → update `docs/PROGRESS.md`.

### Fase 0 — Fondasi Proyek
- Inisialisasi Laravel 12, Filament, Pest, Pint, paket-paket di Bagian 3.
- Struktur folder: `app/Domain/{Accounting,Sales,Purchasing,Inventory,CashBank,Tax,Import,Period,Reporting}/{Models,Services,Actions,Enums,DTOs}`.
- Helper uang (`Money` value object), format Rupiah, format tanggal Indonesia.
- **AC:** aplikasi jalan, login berfungsi, `php artisan test` hijau, Pint bersih.

### Fase 1 — Multi-Tenant, User & Hak Akses
- Companies, company_user, branches, warehouses, branch_user, tenancy Filament, global scope `company_id`.
- Roles & permissions (Bagian 5), registrasi perusahaan baru + `CompanySetupService`.
- Panel Super Admin `/platform`, paket & langganan sederhana.
- **AC:** test membuktikan user perusahaan A tidak bisa mengakses data perusahaan B (via URL langsung maupun query); kasir hanya melihat cabangnya.

### Fase 2 — Inti Akuntansi
- COA (tree), mapping akun, periode & tahun buku, penomoran dokumen.
- `JournalService::post()`, `JournalService::reverse()`, validasi seimbang & periode terbuka.
- Jurnal umum manual (UI), saldo awal akun.
- Laporan: Jurnal Umum, Buku Besar, Neraca Saldo.
- **AC:** jurnal tidak seimbang ditolak; jurnal di periode tertutup ditolak; jurnal posted tidak bisa diedit; neraca saldo selalu seimbang.

### Fase 3 — Master Data & Pajak
- Pelanggan, supplier, kategori, satuan, produk, rekening kas/bank, tarif pajak, pengaturan PKP.
- `TaxCalculator` (inclusive/exclusive, pengali DPP, PPh, pembulatan).
- **AC:** unit test `TaxCalculator` untuk minimal 10 skenario (inclusive, exclusive, diskon, non-PKP, PPh 23, DPP nilai lain).

### Fase 4 — Persediaan
- `stock_movements`, `stock_balances`, `InventoryService` (in/out/avg cost), penyesuaian, transfer antar gudang, stok opname, saldo awal stok.
- Job perhitungan ulang avg cost untuk transaksi backdate.
- **AC:** test avg cost untuk urutan masuk-keluar-masuk; stok tidak bisa minus; transfer antar gudang menjaga total nilai; uji konkurensi (dua penjualan bersamaan tidak membuat stok minus).

### Fase 5 — Penjualan & Piutang
- Faktur penjualan (kredit & tunai), retur, penerimaan pembayaran, alokasi, uang muka, batas kredit.
- Cetak faktur PDF (logo, data perusahaan, NPWP).
- **AC:** jurnal otomatis sesuai Bagian 7.2; status bayar berubah benar; kartu piutang & aging benar.

### Fase 6 — Pembelian & Utang
- Faktur pembelian, biaya tambahan, retur, pembayaran, alokasi, uang muka, potong PPh.
- **AC:** jurnal otomatis sesuai Bagian 7.3; avg cost ter-update; aging utang benar.

### Fase 7 — Kas & Bank
- Kas masuk, kas keluar (multi-baris, pajak), transfer, saldo real-time per akun & cabang.
- **AC:** semua transaksi menghasilkan jurnal seimbang dengan `branch_id` yang benar.

### Fase 8 — Void & Audit
- Void untuk semua dokumen (Bagian 8), audit log semua perubahan.
- **AC:** void membuat jurnal pembalik & mengembalikan stok; audit log mencatat user, waktu, sebelum/sesudah.

### Fase 9 — Impor Excel & Mutasi Bank
- Template, pratinjau-validasi, queue, riwayat impor (Bagian 10.1).
- Impor mutasi bank, profil mapping, pencocokan otomatis, bank rules, rekonsiliasi (Bagian 10.2).
- **AC:** file dengan baris error tidak mengubah data sama sekali (untuk jurnal/saldo awal); duplikat mutasi terdeteksi; laporan rekonsiliasi seimbang setelah semua dicocokkan.

### Fase 10 — Tutup Buku
- Tutup bulanan dengan checklist, snapshot `period_balances`, buka kembali (Owner).
- Tutup tahunan + jurnal penutup ke Laba Ditahan.
- Jurnal otomatis PPh Final UMKM (draft).
- **AC:** setelah tutup tahun, saldo pendapatan & beban tahun baru = 0, Laba Ditahan bertambah sebesar laba bersih, neraca tetap seimbang.

### Fase 11 — Laporan & Dashboard
- Laba Rugi, Neraca, Arus Kas, Perubahan Ekuitas, laporan operasional, laporan pajak, dashboard (Bagian 12).
- Ekspor PDF & Excel, ekspor besar via queue.
- **AC:** Neraca seimbang (Aset = Liabilitas + Ekuitas) untuk data uji kompleks; total Laba Rugi = Laba Tahun Berjalan di Neraca.

### Fase 12 — Pengerasan & Rilis
- Seeder data demo (1 perusahaan, 2 cabang, 3 gudang, 50 produk, 6 bulan transaksi).
- Optimasi index & N+1 query, rate limiting, backup harian database, halaman bantuan singkat.
- Dokumentasi deploy (`docs/DEPLOY.md`): VPS (Nginx, PHP-FPM, PostgreSQL, Supervisor untuk queue, cron scheduler, SSL).
- **AC:** seluruh test hijau; laporan buku besar 100.000 baris jurnal tampil < 3 detik (dengan paginasi).

---

## 15. Skenario Uji Wajib (End-to-End)

Agent wajib membuat test feature untuk skenario berikut dengan nilai yang diverifikasi:

1. **Siklus dagang dasar:** beli 10 unit @ Rp10.000 (+PPN) → jual 4 unit @ Rp15.000 (+PPN) kredit → terima pembayaran penuh. Verifikasi: stok 6, avg cost Rp10.000, HPP Rp40.000, piutang 0, laba kotor Rp20.000, PPN Keluaran & Masukan benar.
2. **Avg cost:** beli 10 @ 10.000, beli 10 @ 12.000 → avg 11.000; jual 5 → HPP 55.000.
3. **Pembayaran sebagian & aging:** faktur Rp1.000.000 jatuh tempo lewat 45 hari, bayar Rp400.000 → sisa Rp600.000 masuk kolom 31–60.
4. **PPh 23 dipotong pelanggan:** faktur jasa Rp1.000.000, PPh 23 2% → kas diterima Rp980.000 (+PPN sesuai pengaturan), Pajak Dibayar di Muka Rp20.000.
5. **Transfer antar gudang beda cabang:** nilai persediaan total tetap; laporan per cabang berubah.
6. **Void faktur penjualan:** jurnal pembalik dibuat, stok kembali, laporan kembali seperti sebelum faktur.
7. **Tutup bulan:** transaksi baru dengan tanggal di bulan tertutup ditolak.
8. **Tutup tahun:** pendapatan/beban nol di tahun baru, Laba Ditahan = laba bersih.
9. **Isolasi tenant:** user perusahaan A mencoba membuka faktur perusahaan B → 403/404.
10. **Impor mutasi bank:** impor 2 kali file yang sama → baris duplikat tidak bertambah.

---

## 16. Kebutuhan Non-Fungsional

- **Keamanan:** HTTPS, password hash bcrypt/argon, 2FA opsional untuk Owner/Akuntan, CSRF, validasi server-side, otorisasi via Policy di setiap aksi, rate limit login.
- **Audit:** semua create/update/void/post/close/reopen tercatat.
- **Backup:** backup database harian otomatis (`spatie/laravel-backup`), retensi 30 hari.
- **Performa:** halaman daftar dengan paginasi server-side; laporan berat via queue.
- **UX:** responsif (bisa dipakai di tablet untuk kasir), shortcut keyboard di form transaksi, autosave draft, input angka dengan format ribuan otomatis.
- **Lokalisasi:** seluruh teks via file `lang/id`, format tanggal `d/m/Y`, angka `1.234.567,00`.

---

## 17. Pertanyaan Terbuka (konfirmasi ke klien)

Catat jawaban di `docs/DECISIONS.md` sebelum fase terkait dikerjakan:
1. Apakah perlu modul pesanan penjualan/pembelian (SO/PO) di v1, atau langsung faktur? *(Default: langsung faktur, SO/PO di v1.1.)*
2. Apakah kasir butuh layar POS khusus (scan barcode, cetak struk thermal)? *(Default: form faktur tunai sederhana.)*
3. Contoh file mutasi dari bank yang dipakai klien (untuk profil impor).
4. Apakah perlu aset tetap & penyusutan otomatis? *(Default: jurnal manual di v1.)*
5. Apakah biaya rata-rata dihitung per gudang atau per perusahaan? *(Default: per gudang.)*
6. Paket langganan & harga yang akan dijual.
7. Domain produk (nama LumbungOS & logo sudah final, lihat `docs/DESIGN-LumbungOS.md`).
