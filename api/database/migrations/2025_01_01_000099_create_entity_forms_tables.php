<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 Tahap 5 — form builder & kiriman formulir
     * (docs/phase4-progress.md "Tahap 5", ERD perubahan 3–5).
     *
     * `form_fields.type` TANPA `'file'` — keputusan user 2026-12-10
     * (§0.0a): nol tabel lampiran, nol permukaan unggah anonim.
     *
     * `form_submissions.form_id` sengaja NO ACTION (bukan CASCADE):
     * kalau CASCADE, `DELETE FROM entity_forms` (wewenang
     * `entity.forms.manage`, yang bisa dipegang operator) diam-diam
     * menghapus seluruh kiriman warga — jalur hapus kedua yang
     * MELEWATI gerbang owner-saja (§0.0f). Dengan NO ACTION database
     * sendiri menolak menghapus formulir yang sudah punya kiriman.
     * `entity_id` tetap CASCADE: menghapus ENTITAS adalah aksi
     * kepemilikan (owner saja, EntityPolicy::delete) dan memang
     * membawa seluruh datanya.
     *
     * `form_submissions` tanpa `updated_at`: append-only; satu-satunya
     * operasi selain INSERT adalah DELETE atas permintaan penghapusan.
     * `ip_hash` bukan IP (HMAC bergaram, lihat FormSubmissionService).
     */
    public function up(): void
    {
        Schema::create('entity_forms', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->rawColumn('slug', 'CITEXT');
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('success_message')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['entity_id', 'slug']);
        });

        Schema::create('form_fields', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('form_id')->constrained('entity_forms')->cascadeOnDelete();
            $table->string('type');
            $table->string('label');
            $table->string('help_text')->nullable();
            $table->boolean('is_required')->default(false);
            $table->jsonb('options')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->index(['form_id', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE form_fields ADD CONSTRAINT form_fields_type_check '.
            "CHECK (type IN ('name','email','phone','text','textarea','radio','checkbox','date'))"
        );

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('form_id')->constrained('entity_forms');
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->jsonb('data');
            $table->string('ip_hash')->nullable();
            $table->timestampTz('submitted_at');

            $table->index(['entity_id', 'submitted_at']);
            $table->index(['form_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('form_fields');
        Schema::dropIfExists('entity_forms');
    }
};
