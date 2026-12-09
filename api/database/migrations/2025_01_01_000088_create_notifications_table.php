<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §10 `notifications` — "mengikuti bentuk notifikasi Laravel
     * bawaan". Bentuk persis stub resmi (`php artisan make:notifications-table`,
     * `vendor/laravel/framework/.../Notifications/Console/stubs/notifications.stub`),
     * TIDAK disesuaikan: `notifiable_id` di sini tetap BIGINT auto-increment
     * (lewat `morphs()`, bukan `uuidMorphs()`) karena `notifiable`
     * SATU-SATUNYA (`App\Models\User`, lihat `Notifiable` trait di
     * `app/Models/User.php`) memakai PK `id` BIGINT sebagai kunci
     * Eloquent-nya sendiri — `ulid` di `users` adalah identifier
     * PUBLIK terpisah, bukan primary key, jadi `uuidMorphs()` tidak
     * berlaku di sini (docs/phase2-progress.md Tahap 6).
     *
     * `data` JSON (bukan `jsonb`) — ini SATU-SATUNYA pengecualian yang
     * disengaja terhadap "PostgreSQL, bukan MySQL: jsonb" (CLAUDE.md
     * "Data & migration"): `Illuminate\Notifications\DatabaseNotification`
     * meng-cast kolom `data` sebagai `array` lewat tipe kolom bawaan
     * framework, dan isinya (notifikasi langganan) tidak pernah
     * di-query lewat operator JSON PostgreSQL — ia hanya dibaca utuh per
     * baris. Mengubahnya ke `jsonb` menyimpang dari stub resmi tanpa
     * manfaat nyata.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
