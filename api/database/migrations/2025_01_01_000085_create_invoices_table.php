<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `invoices`. Tagihan satu kali untuk satu periode langganan.
     *
     * EMPAT kolom `_snapshot`/nominal adalah inti PRD §2.2 aturan 10:
     * `plan_name_snapshot`, `billing_period_snapshot`, `amount`,
     * `period_start`/`period_end`. Invoice dirender dari kolomnya
     * sendiri, TIDAK PERNAH dari join ke `plans` — admin yang menaikkan
     * harga paket tidak boleh diam-diam mengubah seluruh riwayat tagihan
     * yang sudah dibayar.
     *
     * `plan_id` ada HANYA sebagai jejak (`ON DELETE SET NULL`), dan
     * `InvoiceResource` tidak pernah merendernya. Paket yang dihapus
     * admin menghilangkan jejaknya, bukan merusak invoice-nya — itu
     * alasan nullable, bukan cascade.
     *
     * `period_start`/`period_end` ditambahkan di atas ERD §5
     * (docs/phase2-progress.md "Perubahan ERD yang diperlukan"): prosa
     * ERD sudah mewajibkan "periode pada saat transaksi" sebagai
     * snapshot, tapi kolomnya belum ada. Tanpanya periode invoice lama
     * hanya bisa dihitung ulang dari `plans` — persis join yang invarian
     * snapshot melarang.
     *
     * `status` satu arah: `pending` → `paid`/`failed`/`expired`/
     * `refunded` (CLAUDE.md "Pembayaran"). SATU-SATUNYA penulis kolom
     * ini adalah `PaymentNotificationService` (§0.5), ditegakkan test
     * statis `PaymentStatusSingleWriterTest`.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Nomor yang user lihat DAN `order_id` yang dikirim ke
            // Midtrans — satu nilai, bukan dua. UNIQUE di sini adalah
            // jaring pengaman terakhir `InvoiceService::issue()`: dua
            // checkout bersamaan yang merakit nomor yang sama gagal di
            // database, bukan menghasilkan dua invoice ber-`order_id`
            // identik yang webhook-nya tidak bisa dibedakan.
            $table->text('number')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->text('plan_name_snapshot');
            $table->text('billing_period_snapshot');
            // Rupiah penuh BIGINT, bukan sen, bukan DECIMAL (konvensi ERD).
            $table->bigInteger('amount');
            $table->string('status')->default('pending');
            $table->timestampTz('period_start');
            $table->timestampTz('period_end');
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            // ERD §11 — riwayat tagihan satu entitas, terbaru di atas.
            $table->index(['entity_id', 'issued_at']);
            $table->index(['status']);
        });

        DB::statement(
            'ALTER TABLE invoices ADD CONSTRAINT invoices_status_check '.
            "CHECK (status IN ('pending','paid','failed','expired','refunded'))"
        );

        DB::statement(
            'ALTER TABLE invoices ADD CONSTRAINT invoices_billing_period_snapshot_check '.
            "CHECK (billing_period_snapshot IN ('monthly','yearly'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
