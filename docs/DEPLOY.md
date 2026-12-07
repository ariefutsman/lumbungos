# Deploy LumbungOS ke VPS

Panduan memasang LumbungOS di satu VPS: Ubuntu 24.04 LTS, Nginx, PHP 8.4-FPM, PostgreSQL 16+, Supervisor untuk antrean, cron untuk jadwal, dan SSL Let's Encrypt.

Contoh di bawah memakai domain `app.contoh.id`, user sistem `lumbung`, dan folder `/var/www/lumbungos`. Ganti sesuai server Anda.

## 1. Kebutuhan server

| Komponen | Minimal | Catatan |
|---|---|---|
| CPU / RAM | 2 vCPU / 4 GB | Ekspor laporan besar dan impor Excel memakai memori; beri `memory_limit` 512M untuk CLI |
| Disk | 40 GB SSD | Database, file unggahan, dan backup lokal 30 hari |
| OS | Ubuntu 24.04 LTS | |
| PHP | 8.4 (minimal 8.3) | Ekstensi: `pgsql`, `pdo_pgsql`, `mbstring`, `xml`, `dom`, `curl`, `zip`, `gd`, `intl`, `bcmath`, `fileinfo` |
| PostgreSQL | 16 atau lebih baru | `pg_dump` dengan versi yang sama untuk backup |
| Node.js | 20 LTS atau lebih baru | Hanya untuk build aset (`npm run build`) |
| Composer | 2.x | |

## 2. Paket sistem

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl unzip git nginx supervisor certbot python3-certbot-nginx

# PHP 8.4
sudo add-apt-repository -y ppa:ondrej/php
sudo apt install -y php8.4-fpm php8.4-cli php8.4-pgsql php8.4-mbstring php8.4-xml php8.4-curl \
    php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath

# PostgreSQL (repositori resmi agar dapat versi 16+)
sudo apt install -y postgresql-common
sudo /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y
sudo apt install -y postgresql-16

# Composer & Node.js
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
```

Buat user aplikasi (PHP-FPM, antrean, dan cron berjalan sebagai user ini):

```bash
sudo adduser --disabled-password --gecos "" lumbung
sudo usermod -aG lumbung www-data
```

## 3. Database

```bash
sudo -u postgres psql <<'SQL'
CREATE USER lumbungos WITH PASSWORD 'ganti-dengan-sandi-kuat';
CREATE DATABASE lumbungos OWNER lumbungos ENCODING 'UTF8' TEMPLATE template0;
SQL
```

Biarkan PostgreSQL hanya mendengar di `localhost` (bawaan). Pengaturan yang disarankan di `/etc/postgresql/16/main/postgresql.conf` untuk RAM 4 GB:

```
shared_buffers = 1GB
effective_cache_size = 3GB
work_mem = 16MB
maintenance_work_mem = 256MB
max_locks_per_transaction = 256
```

Lalu `sudo systemctl restart postgresql`.

## 4. Kode aplikasi

```bash
sudo mkdir -p /var/www/lumbungos && sudo chown lumbung:lumbung /var/www/lumbungos
sudo -u lumbung git clone <url-repositori> /var/www/lumbungos
cd /var/www/lumbungos

sudo -u lumbung composer install --no-dev --optimize-autoloader
sudo -u lumbung npm ci && sudo -u lumbung npm run build
sudo -u lumbung cp .env.example .env
sudo -u lumbung php artisan key:generate
```

### `.env` produksi

Yang wajib diubah dari `.env.example`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.contoh.id
LOG_LEVEL=warning

DB_DATABASE=lumbungos
DB_USERNAME=lumbungos
DB_PASSWORD=ganti-dengan-sandi-kuat
DB_DUMP_BINARY_PATH=/usr/lib/postgresql/16/bin

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_HOST=smtp.penyedia-email.id
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="noreply@contoh.id"

BACKUP_DISKS=local
BACKUP_MAIL_TO=admin@contoh.id
```

Catatan:
- `APP_DEBUG=false` wajib: mode debug menampilkan detail error dan variabel lingkungan.
- Di produksi semua tautan dibuat dengan HTTPS, dan lazy loading tidak diblokir (D-109).
- `QUEUE_CONNECTION=database` dan `CACHE_STORE=database` cukup untuk satu server. Redis bisa dipakai nanti tanpa ubah kode.
- Simpan salinan `.env` di tempat aman di luar server. Tanpa `APP_KEY` yang sama, data terenkripsi (sesi, rahasia 2FA) tidak bisa dibaca.

### Migrasi & data awal

```bash
sudo -u lumbung php artisan migrate --force
sudo -u lumbung php artisan db:seed --force          # hanya data referensi (peran, permission, paket); data demo dilewati di produksi
sudo -u lumbung php artisan lumbungos:make-super-admin admin@contoh.id --name="Pengelola LumbungOS"
sudo -u lumbung php artisan optimize
sudo -u lumbung php artisan filament:optimize
```

### Hak akses folder

```bash
sudo chown -R lumbung:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

## 5. PHP-FPM

Buat pool khusus `/etc/php/8.4/fpm/pool.d/lumbungos.conf`:

```ini
[lumbungos]
user = lumbung
group = lumbung
listen = /run/php/lumbungos.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 6
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 25M
php_admin_value[max_execution_time] = 120
```

Lalu aktifkan OPcache di `/etc/php/8.4/fpm/conf.d/10-opcache.ini` (`opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.validate_timestamps=0`) dan `sudo systemctl restart php8.4-fpm`.

Karena `validate_timestamps=0`, PHP-FPM wajib di-reload setiap rilis (lihat bagian 10).

## 6. Nginx

`/etc/nginx/sites-available/lumbungos`:

```nginx
server {
    listen 80;
    server_name app.contoh.id;
    root /var/www/lumbungos/public;
    index index.php;

    client_max_body_size 25M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/lumbungos.sock;
        fastcgi_read_timeout 120;
    }

    location ~* \.(css|js|woff2?|svg|png|jpg|ico)$ {
        expires 30d;
        access_log off;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/lumbungos /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

## 7. SSL (Let's Encrypt)

```bash
sudo certbot --nginx -d app.contoh.id --redirect -m admin@contoh.id --agree-tos
```

Certbot menambah blok HTTPS dan pengalihan dari HTTP, dan memperpanjang sertifikat otomatis (`systemctl list-timers | grep certbot`). Setelah HTTPS berjalan, tambahkan HSTS di blok `server` HTTPS:

```nginx
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
```

## 8. Antrean (Supervisor)

Antrean dipakai untuk hitung ulang biaya rata-rata, impor besar, ekspor laporan besar, dan notifikasi.

`/etc/supervisor/conf.d/lumbungos-worker.conf`:

```ini
[program:lumbungos-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/lumbungos/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --memory=512
directory=/var/www/lumbungos
user=lumbung
numprocs=2
autostart=true
autorestart=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/lumbungos/storage/logs/worker.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

## 9. Jadwal (cron)

Semua tugas terjadwal ada di `routes/console.php` (zona waktu Asia/Jakarta):

| Waktu | Tugas |
|---|---|
| 01.00 | `backup:clean`: hapus backup lebih dari 30 hari |
| 01.30 | `backup:run`: dump PostgreSQL + file unggahan (`storage/app`) |
| 02.30 | `lumbungos:prune-exports`: hapus file ekspor laporan lebih dari 7 hari |
| 03.00 | `queue:prune-failed` (lebih dari 30 hari), `queue:prune-batches` |
| 07.00 | `backup:monitor`: kirim email bila backup terakhir lebih tua dari 1 hari |

Cukup satu baris cron untuk user `lumbung` (`sudo crontab -u lumbung -e`):

```cron
* * * * * cd /var/www/lumbungos && php artisan schedule:run >> /dev/null 2>&1
```

Periksa dengan `sudo -u lumbung php artisan schedule:list`.

## 10. Backup & pemulihan

Backup harian tersimpan di `storage/app/private/LumbungOS/*.zip` (disk `local`). **Salin juga ke luar server.** Backup di disk yang sama ikut hilang bila server rusak. Pilihannya:
- Tambah disk S3/kompatibel S3 di `config/filesystems.php`, lalu `BACKUP_DISKS=local,s3`, atau
- Sinkronkan folder backup ke penyimpanan lain dengan `rclone`/`rsync` setelah pukul 02.00.

Uji backup secara manual setelah pemasangan:

```bash
sudo -u lumbung php artisan backup:run
sudo -u lumbung php artisan backup:list
```

**Pemulihan** (uji minimal sekali sebulan di server lain):

```bash
unzip 2026-12-08-01-30-00.zip -d /tmp/restore
sudo -u postgres createdb -O lumbungos lumbungos_restore
sudo -u postgres psql -d lumbungos_restore -f /tmp/restore/db-dumps/postgresql-lumbungos.sql
# file unggahan: salin /tmp/restore/storage/app ke /var/www/lumbungos/storage/app
```

Setelah dicek, arahkan `DB_DATABASE` ke database hasil pemulihan atau ganti nama database.

## 11. Rilis versi baru

```bash
cd /var/www/lumbungos
sudo -u lumbung php artisan down --retry=60
sudo -u lumbung git pull
sudo -u lumbung composer install --no-dev --optimize-autoloader
sudo -u lumbung npm ci && sudo -u lumbung npm run build
sudo -u lumbung php artisan migrate --force
sudo -u lumbung php artisan lumbungos:sync-company-defaults   # bila catatan rilis memintanya
sudo -u lumbung php artisan optimize && sudo -u lumbung php artisan filament:optimize
sudo systemctl reload php8.4-fpm
sudo -u lumbung php artisan queue:restart
sudo -u lumbung php artisan up
```

Sebelum `migrate`, jalankan `php artisan backup:run --only-db` agar ada titik kembali.

## 12. Checklist keamanan

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` terisi dan disimpan aman.
- [ ] HTTPS aktif dengan pengalihan dari HTTP; HSTS dipasang.
- [ ] Firewall hanya membuka port 22, 80, 443 (`sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable`).
- [ ] Login SSH dengan kunci, login root & kata sandi SSH dimatikan.
- [ ] PostgreSQL hanya mendengar di localhost; sandi user database kuat.
- [ ] `.env` tidak bisa dibaca dari web (root Nginx ke `public/`) dan berizin `640`.
- [ ] Owner & Akuntan dianjurkan mengaktifkan 2FA (menu profil → Autentikasi dua faktor).
- [ ] Batas laju aktif: masuk 5×/menit, daftar 3 perusahaan/jam/IP, ekspor 10×/menit, cetak/unduh 30×/menit, impor 10×/menit (`config/throttle.php`).
- [ ] Backup harian berjalan dan tersalin ke luar server; pemulihan sudah pernah diuji.
- [ ] Log dipantau: `storage/logs/laravel.log` dan `worker.log` (pasang `logrotate` atau `LOG_STACK=daily`).
- [ ] Pembaruan keamanan OS otomatis: `sudo apt install unattended-upgrades`.

## 13. Pemeriksaan setelah deploy

1. Buka `https://app.contoh.id/up` → status 200 (health check Laravel).
2. Masuk sebagai Super Admin di `/platform`, buat paket langganan.
3. Daftarkan perusahaan uji lewat `/app/register`, buat faktur, posting, lalu cek Neraca seimbang.
4. Ekspor laporan PDF/Excel; coba ekspor besar dan pastikan notifikasi unduhan masuk (antrean berjalan).
5. `php artisan backup:run`, lalu pastikan zip muncul di `backup:list`.
