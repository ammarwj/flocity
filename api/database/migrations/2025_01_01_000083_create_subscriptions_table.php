<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `subscriptions`. Satu baris per entitas (`UNIQUE
     * (entity_id)`) — CLAUDE.md invarian "langganan milik entitas,
     * bukan akun". Entitas TANPA baris di sini = paket default
     * (`plans.is_default`), lihat `FeatureResolver`.
     *
     * `scheduled_plan_id` ditambahkan SEJAK migration ini, bukan di
     * Tahap 5 (keputusan user 2026-12-09 poin 1 — downgrade berlaku
     * akhir periode). Kolom ini TIDAK dibaca `FeatureResolver` sampai
     * Tahap 5/6 menuliskannya — kolom kosong di tabel baru gratis,
     * `ALTER TABLE` di tabel produksi yang sudah terisi tidak
     * (docs/phase2-progress.md §0, Tahap 2).
     *
     * `status` tetap diisi untuk pelaporan & pemicu notifikasi, TAPI
     * `FeatureResolver` tidak boleh mempercayainya sendirian — akses
     * diturunkan dari `ends_at` + `config('subscription.grace_days')`
     * (docs/phase2-progress.md §0.2). Index `(status, ends_at)` untuk
     * scheduler kedaluwarsa (Tahap 6) menyapu kolom ini tiap hari.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans');
            $table->foreignId('scheduled_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->string('status')->default('active');
            $table->string('billing_period');
            $table->timestampTz('started_at');
            $table->timestampTz('ends_at');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'ends_at']);
        });

        DB::statement(
            'ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check '.
            "CHECK (status IN ('active','grace','expired','cancelled'))"
        );

        DB::statement(
            'ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_billing_period_check '.
            "CHECK (billing_period IN ('monthly','yearly'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
