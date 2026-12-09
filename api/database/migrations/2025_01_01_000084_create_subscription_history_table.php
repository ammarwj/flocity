<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ERD §5 `subscription_history`. Append-only (PRD §2.2 aturan 11) —
     * tidak pernah di-`UPDATE` maupun di-`DELETE` oleh kode mana pun.
     * `from_plan_id` nullable untuk baris pertama (entitas yang baru
     * pertama kali berlangganan, dari paket default yang tidak punya
     * baris `plans` yang relevan untuk dicatat sebagai "dari").
     */
    public function up(): void
    {
        Schema::create('subscription_history', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('from_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->constrained('plans');
            $table->string('reason');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['entity_id', 'created_at']);
        });

        DB::statement(
            'ALTER TABLE subscription_history ADD CONSTRAINT subscription_history_reason_check '.
            "CHECK (reason IN ('upgrade','downgrade','renewal','expiration','admin'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_history');
    }
};
