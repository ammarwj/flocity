<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * docs/phase3-progress.md Tahap 6 — "Laporan warga nomor ini salah".
     * Tabel ini TIDAK PERNAH ditulis bersamaan dengan `public_services`
     * dalam satu transaksi logis yang sama (lihat
     * `PublicServiceReportService` dan `PublicServiceReportIsNotAWriterTest`)
     * — laporan adalah MASUKAN, bukan koreksi (§ "Aturan yang menentukan
     * bentuknya" di progress doc).
     *
     * `ip_hash`, bukan IP mentah — pola yang sama dengan
     * `EntityVerificationController::ipHash()` dkk (`hash('sha256', $ip)`).
     * Tidak ada kolom berkas/upload — formulir ini SENGAJA tidak
     * menerima berkas (progress doc §Tahap 6: "nol permukaan upload
     * anonim di Phase 3").
     */
    public function up(): void
    {
        Schema::create('public_service_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
            $table->string('issue_type');
            $table->text('message');
            $table->string('reporter_name')->nullable();
            $table->string('reporter_contact')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handled_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->string('ip_hash')->nullable();
            $table->timestampsTz();
        });

        DB::statement('CREATE INDEX public_service_reports_service_status_index ON public_service_reports (public_service_id, status)');
        DB::statement('CREATE INDEX public_service_reports_status_created_index ON public_service_reports (status, created_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('public_service_reports');
    }
};
