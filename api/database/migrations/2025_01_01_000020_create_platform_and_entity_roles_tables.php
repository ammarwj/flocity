<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §2 — role platform dan role entitas adalah dua tabel terpisah
     * meski bentuknya identik. Satu tabel `roles` bersama berarti satu
     * salah-join membuat admin entitas lolos gate admin platform
     * (CLAUDE.md invarian "role platform dan role entitas adalah dua
     * sumbu terpisah").
     */
    public function up(): void
    {
        Schema::create('platform_roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
        });

        Schema::create('entity_roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_roles');
        Schema::dropIfExists('platform_roles');
    }
};
