# Deploy Demo Gratis (Render + Neon)

Server **demo/staging** untuk menunjukkan LumbungOS ke klien, tanpa biaya. Untuk produksi tetap ikuti `docs/DEPLOY.md` (VPS).

| Bagian | Layanan | Paket |
|---|---|---|
| Aplikasi (Apache + PHP 8.4, queue worker, scheduler dalam satu container) | Render, Web Service Docker | Free |
| Database PostgreSQL | Neon | Free (0,5 GB) |

## Batasan paket gratis (sampaikan ke klien)

- **Tidur setelah 15 menit tanpa pengunjung.** Akses pertama sesudahnya butuh ±1 menit untuk bangun. Buka URL beberapa menit sebelum presentasi.
- **File tidak permanen.** File ekspor, file error impor, dan unggahan di `storage/` hilang setiap kali container dimulai ulang atau di-deploy ulang. Data di database tetap aman.
- CPU kecil (0,1 vCPU, RAM 512 MB): laporan besar dan impor terasa lebih lambat daripada di VPS.
- Backup harian tidak aktif (tidak ada `pg_dump` dan container tidur di malam hari). Gunakan backup bawaan Neon bila perlu.
- Akun demo memakai kata sandi `password`. Jangan masukkan data asli klien ke server demo.

## 1. Database di Neon

1. Daftar di https://neon.tech (gratis, tanpa kartu kredit), lalu buat proyek dengan region **AWS Asia Pacific (Singapore)** dan PostgreSQL 16 atau 17.
2. Di **Connection details**, matikan *Connection pooling*, lalu salin connection string **langsung** (host tanpa `-pooler`), contohnya:
   ```
   postgresql://neondb_owner:xxxx@ep-xxxx.ap-southeast-1.aws.neon.tech/neondb?sslmode=require
   ```

## 2. Isi data demo dari laptop (sekali saja)

Seeder demo (6 bulan transaksi) terlalu berat untuk dijalankan di instance gratis, jadi jalankan dari laptop langsung ke Neon:

```bash
export PATH=/opt/homebrew/opt/php@8.4/bin:$PATH
export DB_URL='postgresql://...neon.tech/neondb?sslmode=require'   # dari langkah 1
export QUEUE_CONNECTION=sync

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force                              # data referensi
php artisan db:seed --class=DemoSeeder --force           # data demo Toko Maju Jaya
```

`DB_URL` mengalahkan `DB_HOST`/`DB_DATABASE` di `.env`, jadi perintah di atas menulis ke Neon, bukan ke database lokal. **Tutup terminal itu setelah selesai** supaya perintah berikutnya tidak ikut mengenai Neon.

Jika seeding terputus di tengah jalan, ulangi dari awal: `php artisan migrate:fresh --force`, lalu jalankan kedua perintah `db:seed` lagi.

## 3. Aplikasi di Render

1. Pastikan commit yang berisi `Dockerfile`, `docker/`, dan `render.yaml` sudah di-push ke GitHub.
2. Daftar di https://render.com dengan akun GitHub, lalu pilih **New → Blueprint** dan hubungkan repositori `lumbungos`. Render membaca `render.yaml`.
3. Isi variabel yang diminta:
   - `APP_KEY`: hasil `php artisan key:generate --show` di laptop (contoh `base64:...`).
   - `DB_URL`: connection string Neon dari langkah 1.
   - `APP_URL`: `https://lumbungos-demo.onrender.com` (sesuaikan bila Render memberi nama lain; bisa diubah sesudah deploy pertama).
4. Klik **Apply**. Build pertama ±10 menit. Container menjalankan `migrate --force` setiap kali dimulai (aman, tidak menghapus data).
5. Buka URL-nya. Akun demo:

| Email | Peran |
|---|---|
| `admin@lumbungos.test` | Owner di 2 perusahaan |
| `akuntan@lumbungos.test` | Akuntan, Toko Maju Jaya |
| `kasir@lumbungos.test` | Kasir, cabang Bandung |
| `superadmin@lumbungos.test` | Panel platform (`/platform`) |

Semua kata sandi: `password`.

## Memperbarui demo

`autoDeploy` dimatikan agar demo tidak berubah saat presentasi. Setelah push perubahan, buka layanan di Render lalu klik **Manual Deploy → Deploy latest commit**.

## Masalah umum

| Gejala | Penyebab / solusi |
|---|---|
| Halaman 500 setelah deploy | Lihat tab **Logs** di Render. Biasanya `APP_KEY` kosong/salah atau `DB_URL` tanpa `sslmode=require`. |
| Aset/CSS tidak muncul atau "mixed content" | `APP_URL` harus `https://...` dan sama persis dengan URL Render. |
| Impor Excel "menunggu" terus | Queue worker berjalan di container yang sama; tunggu atau lihat log. Jika container baru bangun, job diproses setelah ±1 menit. |
| Data demo kosong | Langkah 2 belum dijalankan atau `DB_URL` di Render berbeda dengan yang dipakai saat seeding. |
