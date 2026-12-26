<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Situs resmi layanan publik; kosong = barisnya tidak tampil di halaman publik. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->text('website_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('public_services', function (Blueprint $table): void {
            $table->dropColumn('website_url');
        });
    }
};
