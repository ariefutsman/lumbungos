#!/usr/bin/env bash
# Entrypoint container demo: cache konfigurasi, migrasi, lalu jalankan queue worker + scheduler di latar belakang
# dan Apache di depan. Semua perintah artisan berjalan sebagai www-data agar file di storage/ bisa ditulis Apache.
set -euo pipefail

cd /var/www/html

artisan() {
    runuser -u www-data -- php artisan "$@"
}

artisan storage:link --force || true
artisan optimize
artisan filament:optimize || true
artisan migrate --force

# Queue worker: impor Excel, hitung ulang biaya rata-rata, ekspor laporan. Dihidupkan ulang bila berhenti.
(
    while true; do
        artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=192 || true
        sleep 2
    done
) &

# Scheduler (pengganti cron).
(
    while true; do
        artisan schedule:run --no-interaction || true
        sleep 60
    done
) &

exec apache2-foreground
