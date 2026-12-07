<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
 * Jadwal harian (zona waktu aplikasi, Asia/Jakarta). Server menjalankan `php artisan schedule:run` tiap menit
 * lewat cron (docs/DEPLOY.md).
 */

// PRD 16: backup database & file unggahan harian, retensi 30 hari (config/backup.php).
Schedule::command('backup:clean')->dailyAt('01:00')->withoutOverlapping()->onOneServer();
Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping()->onOneServer();
Schedule::command('backup:monitor')->dailyAt('07:00')->onOneServer();

// File ekspor laporan kedaluwarsa bersama tautan unduhnya (7 hari).
Schedule::command('lumbungos:prune-exports')->dailyAt('02:30')->onOneServer();

// Job antrean gagal yang sudah lebih dari 30 hari, dan batch yang sudah selesai.
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->dailyAt('03:00')->onOneServer();
Schedule::command('queue:prune-batches', ['--hours' => 24 * 7])->dailyAt('03:00')->onOneServer();
