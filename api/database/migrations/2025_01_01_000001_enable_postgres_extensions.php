<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * ERD §Konvensi: CITEXT dipakai untuk email dan slug yang case-insensitive.
     * Extension wajib aktif sebelum tabel apa pun memakainya.
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');
    }

    public function down(): void
    {
        // Aman di-drop di sini karena migrate:rollback membalik urutan:
        // seluruh tabel yang memakai kolom citext sudah di-drop lebih dulu
        // (mereka dibuat oleh migration sesudah ini).
        DB::statement('DROP EXTENSION IF EXISTS citext');
    }
};
