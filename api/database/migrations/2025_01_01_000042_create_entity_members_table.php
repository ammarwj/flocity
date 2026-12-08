<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §2 `entity_members` — tabel ini menjawab "One Account – Multiple
     * Entities" (PRD §3.3) sekaligus kebalikannya. Setiap query data
     * entitas melewati tabel ini lewat scope/policy, bukan `where`
     * manual (CLAUDE.md invarian isolasi antarentitas / IDOR).
     */
    public function up(): void
    {
        Schema::create('entity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('entity_role_id')->constrained('entity_roles')->restrictOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['entity_id', 'user_id']);
            $table->index('user_id');
            $table->index('entity_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_members');
    }
};
