<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §3 `entity_categories` — pivot entity_id x category_id,
     * kategori tambahan di luar `primary_category_id`.
     */
    public function up(): void
    {
        Schema::create('entity_categories', function (Blueprint $table) {
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['entity_id', 'category_id']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_categories');
    }
};
