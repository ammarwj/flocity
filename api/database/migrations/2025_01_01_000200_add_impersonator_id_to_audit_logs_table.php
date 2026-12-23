<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fitur "masuk sebagai" (keputusan user 2026-12-23). Selama super admin
     * masuk sebagai pengguna lain, `actor_id` tetap pengguna itu (aksinya
     * memang berjalan atas nama akun tersebut), dan kolom ini mencatat
     * SIAPA yang sebenarnya menekan tombolnya. Tanpa kolom ini, log saat
     * insiden menunjuk pemilik akun untuk perbuatan super admin.
     *
     * Diisi otomatis `AuditLog::booted()`, bukan oleh tiap pemanggil
     * `AuditLog::record()`: penulis audit ada di puluhan tempat, dan
     * pemanggil ke-41 yang lupa akan mendarat hijau.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('impersonator_id')->nullable()->after('actor_type')
                ->constrained('users')->nullOnDelete();
            $table->index('impersonator_id');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('impersonator_id');
        });
    }
};
