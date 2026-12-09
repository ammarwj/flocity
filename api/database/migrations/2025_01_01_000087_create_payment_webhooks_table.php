<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `payment_webhooks`. Jejak mentah setiap notifikasi gateway,
     * disimpan SEBELUM diproses — termasuk yang tanda tangannya tidak
     * valid. Itu bukan kelalaian: saat pembayaran dipersoalkan, yang
     * dibutuhkan adalah apa yang benar-benar tiba, bukan apa yang lolos
     * gerbang.
     *
     * `UNIQUE (gateway, order_id, transaction_status)` adalah MEKANISME
     * IDEMPOTENSI-nya, bukan sekadar index. Midtrans mengirim notifikasi
     * berulang sebagai perilaku normal, dan dua request yang tiba
     * bersamaan akan sama-sama lolos pemeriksaan `if ($sudahDiproses)`
     * di level aplikasi — keduanya membaca sebelum salah satu menulis.
     * Unique constraint tidak bisa dilewati balapan: notifikasi kembar
     * gagal di `INSERT`, dan kegagalan itu ditangkap sebagai "sudah
     * diproses" lalu dibalas `200`, bukan dilempar sebagai `500`
     * (Midtrans yang menerima 500 akan mengirim lagi, selamanya).
     *
     * TANPA `updated_at`: baris ini append-only. Satu-satunya kolom yang
     * pernah diperbarui adalah `processed_at`, dan itu ditulis
     * `PaymentNotificationService` sesudah pemrosesan berhasil — baris
     * ber-`processed_at` NULL yang bertahan adalah alarm, bukan keadaan
     * normal.
     */
    public function up(): void
    {
        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->text('gateway')->default('midtrans');
            $table->text('order_id');
            $table->text('transaction_status');
            // Disimpan apa adanya untuk audit — BUKAN untuk dibandingkan
            // ulang nanti. Verifikasinya terjadi sekali, di
            // `MidtransSignatureVerifier`, sebelum baris ini dipakai.
            $table->text('signature_key')->nullable();
            $table->jsonb('payload');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['gateway', 'order_id', 'transaction_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhooks');
    }
};
