<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formulir kontak sederhana (fitur paket `contact_form`): isiannya tetap,
 * paling banyak satu per entitas, dan tidak dihitung ke jatah `custom_forms`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_forms', function (Blueprint $table): void {
            $table->string('kind')->default('custom');
        });

        DB::statement("ALTER TABLE entity_forms ADD CONSTRAINT entity_forms_kind_check CHECK (kind IN ('custom','contact'))");
        DB::statement("CREATE UNIQUE INDEX entity_forms_one_contact ON entity_forms (entity_id) WHERE kind = 'contact'");
    }

    public function down(): void
    {
        // Formulir dan kirimannya tetap ada; sesudah ini ia formulir biasa.
        Schema::table('entity_forms', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
