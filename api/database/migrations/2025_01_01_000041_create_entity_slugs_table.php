<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_slugs` — satu-satunya alasan QR Code yang sudah
     * dicetak tetap berfungsi (PRD §6.9, §14). Setiap slug lama masuk
     * sini saat slug diganti; request ke slug lama dijawab redirect
     * permanen. Barisnya TIDAK PERNAH dihapus.
     */
    public function up(): void
    {
        Schema::create('entity_slugs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->rawColumn('slug', 'CITEXT')->unique();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('entity_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_slugs');
    }
};
