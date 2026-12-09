<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 *
 * Nomor di factory ini SENGAJA tidak memakai format
 * `InvoiceService::nextNumber()`: invoice yang dibuat test langsung
 * (tanpa melewati service) tidak boleh terlihat seperti invoice yang
 * diterbitkan jalur sungguhan, supaya test yang mengira sedang menguji
 * `InvoiceService` tapi sebenarnya hanya memakai factory terlihat dari
 * nomornya.
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'TEST-'.Str::upper(Str::random(12)),
            'entity_id' => Entity::factory(),
            'user_id' => User::factory(),
            'plan_id' => Plan::factory(),
            'plan_name_snapshot' => 'Paket Uji',
            'billing_period_snapshot' => 'monthly',
            'amount' => 20000,
            'status' => 'pending',
            'period_start' => now(),
            'period_end' => now()->addMonth(),
            'issued_at' => now(),
            'due_at' => now()->addDay(),
            'paid_at' => null,
        ];
    }

    public function yearly(): static
    {
        return $this->state(fn () => [
            'billing_period_snapshot' => 'yearly',
            'amount' => 200000,
            'period_end' => now()->addYear(),
        ]);
    }

    /**
     * Invoice yang SUDAH dibayar. Dipakai untuk menguji bahwa jalur
     * berikutnya TIDAK menulis ulang di atasnya — bukan untuk
     * memalsukan aktivasi (aktivasi hanya lewat
     * `PaymentNotificationService`).
     */
    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => 'paid',
            'paid_at' => now(),
        ]);
    }
}
