<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Scheduler kedaluwarsa langganan + notifikasi (docs/phase2-progress.md
 * Tahap 6). Laravel 13 mendaftarkan jadwal DI SINI, bukan di
 * `app/Console/Kernel.php` (file itu tidak ada lagi di skeleton
 * Laravel 13).
 *
 * `withoutOverlapping()`: kalau run sebelumnya belum selesai (DB
 * lambat, banyak baris), run berikutnya TIDAK ikut jalan bersamaan —
 * command sendiri sudah mengunci baris per transaksi
 * (`lockForUpdate()`), tapi mengizinkan dua proses bersaing untuk hal
 * yang sama tetap kerja ganda yang tidak perlu.
 *
 * CLAUDE.md "Deployment": deploy yang menjalankan `migrate` tanpa
 * memastikan scheduler (`CONTAINER_ROLE=scheduler`, `schedule:work`)
 * hidup membuat SELURUH langganan berbayar terlihat abadi — akses
 * tetap benar (`FeatureResolver` baca tanggal, §0.2), tapi `status`,
 * notifikasi, dan penerapan downgrade terjadwal berhenti mengalir.
 */
Schedule::command('subscriptions:expire')
    ->daily()
    ->withoutOverlapping();

Schedule::command('subscriptions:notify-expiring')
    ->daily()
    ->withoutOverlapping();

/*
 * Analitik (docs/phase4-progress.md Tahap 6, §0.6a, §0.0c). TIGA entri
 * harian, URUTANNYA bagian dari kontrak:
 *
 *   00:05 ensure-partitions   partisi ke depan ada DULU,
 *   00:15 aggregate-daily     agregat hari kemarin final,
 *   00:30 drop-old-partitions baru yang tua dibuang.
 *
 * `drop-old-partitions` juga menjalankan ensure + agregasi sendiri
 * sebelum DROP, jadi urutan ini tidak menjadi satu-satunya pengaman.
 * Scheduler yang mati = partisi tidak bertambah dan INSERT pertama
 * bulan baru gagal (setelah jendela dua bulan habis) — pantau.
 */
Schedule::command('analytics:ensure-partitions')
    ->dailyAt('00:05')
    ->withoutOverlapping();

Schedule::command('analytics:aggregate-daily')
    ->dailyAt('00:15')
    ->withoutOverlapping();

Schedule::command('analytics:drop-old-partitions')
    ->dailyAt('00:30')
    ->withoutOverlapping();
