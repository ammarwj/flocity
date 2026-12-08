<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §10 `audit_logs`. `actor_id` NULL hanya untuk aksi sistem
     * (scheduler, webhook); `actor_type` menjelaskan mana yang mana.
     * Wajib dicatat: verifikasi, perubahan paket, pembayaran, refund,
     * perubahan role, publikasi (PRD §9.2 aturan 7).
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type');
            $table->string('action');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->jsonb('changes')->nullable();
            $table->string('ip_hash')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index('actor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
