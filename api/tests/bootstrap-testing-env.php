<?php

/**
 * Menutup kebocoran env testing (ditemukan 2026-12-09, Phase 2 Tahap 4
 * QA). `phpunit.xml` mengisi env lewat `<env ... force="true">`, tapi
 * atribut itu hanya mengisi `$_ENV` + `putenv()` — TIDAK menyentuh
 * `$_SERVER`. Laravel `Illuminate\Support\Env`/`env()` helper membaca
 * `$_SERVER` dengan presedensi DI ATAS `$_ENV`, dan container `api`
 * (docker-compose.yml, `env_file: ./api/.env`) sudah mengisi
 * `$_SERVER['DB_DATABASE']='flocity'`, `QUEUE_CONNECTION=database`,
 * `MAIL_MAILER=smtp`, `APP_ENV=local` SEBELUM PHPUnit start.
 *
 * Akibatnya `docker compose exec api php artisan test` / `composer test`
 * diam-diam menjalankan `RefreshDatabase` ke database DEV (`flocity`),
 * bukan `flocity_testing`, dan mengirim email verifikasi via SMTP
 * sungguhan (Mailtrap) bukan driver `array` — test yang menyentuh mail
 * gagal karena rate limit infrastruktur, bukan karena bug kode.
 *
 * Perbaikan: paksa `$_SERVER` ikut nilai yang SAMA dengan `phpunit.xml`
 * SEBELUM `vendor/autoload.php`/bootstrap Laravel jalan. Daftar nilai
 * di sini WAJIB sinkron dengan `<php><env>` di `phpunit.xml` — kalau
 * menambah variabel di sana, tambahkan juga baris yang sama di sini.
 */
$testingEnv = [
    'APP_ENV' => 'testing',
    'APP_LOCALE' => 'id',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'BCRYPT_ROUNDS' => '4',
    'BROADCAST_CONNECTION' => 'null',
    'CACHE_STORE' => 'array',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => 'postgres',
    'DB_PORT' => '5432',
    'DB_DATABASE' => 'flocity_testing',
    'DB_USERNAME' => 'flocity',
    'DB_PASSWORD' => 'secret',
    'DB_URL' => '',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'PULSE_ENABLED' => 'false',
    'TELESCOPE_ENABLED' => 'false',
    'NIGHTWATCH_ENABLED' => 'false',
];

foreach ($testingEnv as $key => $value) {
    $_SERVER[$key] = $value;
    $_ENV[$key] = $value;
    putenv("{$key}={$value}");
}

require __DIR__.'/../vendor/autoload.php';
