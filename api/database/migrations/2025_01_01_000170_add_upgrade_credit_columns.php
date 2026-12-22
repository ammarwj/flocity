<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade prorata (keputusan user 2026-12-23, mengganti "tanpa proration"
 * 2026-12-09 poin 3).
 *
 * `invoices`: snapshot rincian harga, sejalan dengan invarian "invoice
 * menyimpan snapshot, bukan join ke `plans`". `amount` TETAP nominal yang
 * ditagih dan dibayar (webhook membandingkan `gross_amount` dengannya);
 * dua kolom baru hanya menjelaskan dari mana angka itu datang. Invoice
 * lama: `list_price_snapshot` NULL dan kredit 0, artinya "tanpa rincian".
 *
 * `subscriptions.source_invoice_id`: invoice yang membayar periode
 * berjalan. Kredit dihitung dari nominal invoice INI, jadi ia harus
 * tercatat, bukan ditebak dari invoice lunas terakhir: langganan yang
 * berubah lewat downgrade terjadwal tidak dibayar invoice mana pun, dan
 * menebak akan memberi kredit dari invoice paket lain.
 *
 * Tabel kecil (satu baris langganan per entitas berbayar), tanpa kunci
 * panjang. Mundur: `down()` membuang ketiga kolom; kredit pada invoice
 * yang sudah terbit tetap tercermin di `amount`-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->integer('list_price_snapshot')->nullable()->after('amount');
            $table->integer('credit_amount')->default(0)->after('list_price_snapshot');
            $table->text('credit_description_snapshot')->nullable()->after('credit_amount');
        });

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_credit_amount_check CHECK (credit_amount >= 0)');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('source_invoice_id')->nullable()->after('scheduled_plan_id')
                ->constrained('invoices')->nullOnDelete();
        });

        /*
         * Isi untuk langganan yang sudah ada: aktivasi menulis `started_at`
         * = waktu proses webhook, tepat sesudah `invoices.paid_at`, untuk
         * entitas dan paket yang sama. Jendela satu jam cukup longgar
         * untuk antrean webhook dan tidak cukup lebar untuk mencocokkan
         * pembayaran periode lain. Yang tidak cocok tetap NULL (kredit 0),
         * arah yang aman untuk uang.
         */
        DB::statement(<<<'SQL'
            UPDATE subscriptions s
            SET source_invoice_id = (
                SELECT i.id FROM invoices i
                WHERE i.entity_id = s.entity_id
                  AND i.plan_id = s.plan_id
                  AND i.status = 'paid'
                  AND i.paid_at BETWEEN s.started_at - INTERVAL '1 hour' AND s.started_at + INTERVAL '1 hour'
                ORDER BY i.paid_at DESC
                LIMIT 1
            )
            WHERE s.source_invoice_id IS NULL
        SQL);
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_invoice_id');
        });

        DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_credit_amount_check');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['list_price_snapshot', 'credit_amount', 'credit_description_snapshot']);
        });
    }
};
