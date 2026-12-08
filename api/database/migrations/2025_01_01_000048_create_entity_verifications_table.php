<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_verifications`. SENGAJA tidak punya kolom atau FK
     * apa pun ke `subscriptions`/`plans` (yang memang belum ada di
     * Phase 1 ini) — ketiadaan relasi itu yang menegakkan "Verified
     * tidak bisa dibeli" (PRD §8.4, CLAUDE.md). Jangan tambahkan kolom
     * paket ke tabel ini di migration mana pun di masa depan.
     */
    public function up(): void
    {
        Schema::create('entity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->string('status')->default('unverified');
            $table->jsonb('documents')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE entity_verifications ADD CONSTRAINT entity_verifications_status_check '.
            "CHECK (status IN ('unverified','pending','verified','rejected','suspended'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_verifications');
    }
};
