<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `payments`. Satu baris per order Midtrans
     * (`UNIQUE (gateway_order_id)`), diperbarui oleh notifikasi webhook
     * berikutnya — bukan satu baris per notifikasi. Notifikasi mentahnya
     * hidup di `payment_webhooks`, append-only; tabel ini adalah keadaan
     * TERKINI satu percobaan bayar.
     *
     * `status` memakai PERSIS daftar nilai yang sama dengan
     * `invoices.status` — keputusan sadar (laporan Tahap 4). `challenge`
     * SENGAJA tidak jadi nilai `status`: `capture` + `fraud_status =
     * 'challenge'` ditulis sebagai `status = 'pending'` +
     * `fraud_status = 'challenge'`. Satu fakta, satu kolom. Nilai status
     * yang hanya ada di `payments` dan tidak punya pasangan di
     * `invoices` memaksa setiap pembaca memetakan dua daftar enum, dan
     * pemetaan itu akan beda di pembaca ketiga.
     *
     * `raw_response` JSONB berisi payload gateway mentah — termasuk data
     * VA, nomor telepon, dan identitas pembayar. Kolom ini TIDAK PERNAH
     * ikut ke response API mana pun (docs/api-contract.md §5; Tahap 7
     * menambahkannya ke daftar "yang tidak pernah ada di response").
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->text('gateway')->default('midtrans');
            // = `invoices.number`. UNIQUE: satu order Midtrans satu
            // baris (ERD §11). Webhook mencari barisnya lewat kolom ini,
            // jadi duplikat di sini berarti webhook menulis ke baris yang
            // dipilih sembarang.
            $table->text('gateway_order_id')->unique();
            $table->text('gateway_transaction_id')->nullable();
            $table->text('payment_type')->nullable();
            $table->bigInteger('amount');
            $table->string('status')->default('pending');
            $table->text('fraud_status')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->jsonb('raw_response')->nullable();
            $table->timestampsTz();

            $table->index(['status']);
        });

        DB::statement(
            'ALTER TABLE payments ADD CONSTRAINT payments_status_check '.
            "CHECK (status IN ('pending','paid','failed','expired','refunded'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
