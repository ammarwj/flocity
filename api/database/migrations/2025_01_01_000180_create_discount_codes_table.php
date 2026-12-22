<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kode diskon checkout paket (keputusan user 2026-12-23).
 *
 * - Potongan persentase ATAU nominal, dihitung dari HARGA NORMAL paket,
 *   lalu kredit upgrade prorata dipotong sesudahnya.
 * - Kuota total (NULL = tanpa batas) + sekali per entitas.
 * - Berlaku untuk semua paket berbayar; bisa dibatasi ke paket tertentu
 *   (`discount_code_plan`, kosong = semua) dan/atau satu periode.
 * - Tagihan yang jadi Rp0 karena diskon langsung mengaktifkan paket tanpa
 *   Midtrans (`ZeroAmountSettlementService`).
 *
 * `invoices` menyimpan SNAPSHOT kode dan nominal potongannya, sama dengan
 * harga dan kredit: mengubah atau mematikan kode sesudahnya tidak mengubah
 * tagihan yang sudah terbit. `discount_code_id` RESTRICT: kode yang sudah
 * dipakai tidak bisa dihapus, hanya dimatikan.
 *
 * Tabel baru + tiga kolom nullable/default di `invoices`: tanpa penulisan
 * ulang tabel, kunci singkat. Mundur: `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Selalu huruf besar (`DiscountCode::normalize()`, ditegakkan
            // CHECK di bawah), jadi UNIQUE biasa sudah membuat "hemat10"
            // dan "HEMAT10" tidak bisa jadi dua kode berbeda.
            $table->string('code', 32)->unique();
            $table->text('description')->nullable();
            $table->string('type', 16);
            $table->integer('value');
            $table->string('billing_period', 16)->nullable();
            $table->integer('max_redemptions')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'ends_at']);
        });

        DB::statement("ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_type_check CHECK (type IN ('percent','amount'))");
        DB::statement("ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_value_check CHECK (value > 0 AND (type <> 'percent' OR value <= 100))");
        DB::statement("ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_period_check CHECK (billing_period IS NULL OR billing_period IN ('monthly','yearly'))");
        DB::statement('ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_max_check CHECK (max_redemptions IS NULL OR max_redemptions > 0)');
        DB::statement('ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_window_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
        DB::statement("ALTER TABLE discount_codes ADD CONSTRAINT discount_codes_code_check CHECK (code ~ '^[A-Z0-9-]{3,32}$')");

        Schema::create('discount_code_plan', function (Blueprint $table) {
            $table->foreignId('discount_code_id')->constrained('discount_codes')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['discount_code_id', 'plan_id']);
            $table->index('plan_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('discount_code_id')->nullable()->after('credit_description_snapshot')
                ->constrained('discount_codes')->restrictOnDelete();
            $table->string('discount_code_snapshot', 32)->nullable()->after('discount_code_id');
            $table->integer('discount_amount')->default(0)->after('discount_code_snapshot');

            // Kuota & "sekali per entitas" dihitung dari sini.
            $table->index(['discount_code_id', 'status']);
        });

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_discount_amount_check CHECK (discount_amount >= 0)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_discount_pair_check CHECK ((discount_code_id IS NULL) = (discount_amount = 0))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_discount_pair_check');
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_discount_amount_check');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['discount_code_id', 'status']);
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['discount_code_snapshot', 'discount_amount']);
        });

        Schema::dropIfExists('discount_code_plan');
        Schema::dropIfExists('discount_codes');
    }
};
