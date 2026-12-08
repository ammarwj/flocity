<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_links` — satu tabel untuk kontak dan media sosial,
     * dibedakan `type`. Lihat ERD §3 untuk alasan tidak dipisah jadi
     * entity_contacts + entity_social_links.
     */
    public function up(): void
    {
        Schema::create('entity_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('type');
            $table->string('value');
            $table->string('label')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->index('entity_id');
        });

        DB::statement(
            'ALTER TABLE entity_links ADD CONSTRAINT entity_links_type_check '.
            "CHECK (type IN ('phone','whatsapp','email','website','instagram','facebook','tiktok','youtube','x'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_links');
    }
};
