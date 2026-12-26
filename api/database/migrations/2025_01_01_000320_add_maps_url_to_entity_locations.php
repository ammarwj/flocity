<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tautan Google Maps dari pemilik; kosong = petunjuk arah dicari dari teks alamat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_locations', function (Blueprint $table): void {
            $table->text('maps_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('entity_locations', function (Blueprint $table): void {
            $table->dropColumn('maps_url');
        });
    }
};
