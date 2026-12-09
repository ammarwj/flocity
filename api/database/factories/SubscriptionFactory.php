<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 *
 * Empat state sesuai empat cabang `FeatureResolver`/§0.2
 * docs/phase2-progress.md — tanpanya setiap test merakit tanggalnya
 * sendiri dan mudah salah off-by-one di batas grace.
 */
class SubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'plan_id' => Plan::factory(),
            'scheduled_plan_id' => null,
            'status' => 'active',
            'billing_period' => 'monthly',
            'started_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
            'cancelled_at' => null,
        ];
    }

    /**
     * Masih di dalam periode berbayar. `status = active`, `ends_at` di masa depan.
     */
    public function active(): static
    {
        return $this->state(fn () => [
            'status' => 'active',
            'started_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
            'cancelled_at' => null,
        ]);
    }

    /**
     * `ends_at` SUDAH lewat tapi masih di dalam jendela
     * `config('subscription.grace_days')` — fitur paket masih jalan
     * (docs/phase2-progress.md §0.2). Default 1 hari lewat `ends_at`;
     * pakai `->endedDaysAgo()` untuk menguji batas jendela secara
     * eksplisit.
     */
    public function grace(int $endedDaysAgo = 1): static
    {
        return $this->state(fn () => [
            'status' => 'grace',
            'started_at' => now()->subDays(30),
            'ends_at' => now()->subDays($endedDaysAgo),
            'cancelled_at' => null,
        ]);
    }

    /**
     * Lewat `ends_at` + `grace_days` — paket efektif sudah turun ke
     * default. Default 10 hari lewat `ends_at` (jauh melewati grace 3
     * hari default); pakai `->endedDaysAgo()` untuk menguji batas
     * jendela secara eksplisit.
     */
    public function expired(int $endedDaysAgo = 10): static
    {
        return $this->state(fn () => [
            'status' => 'expired',
            'started_at' => now()->subDays(40),
            'ends_at' => now()->subDays($endedDaysAgo),
            'cancelled_at' => null,
        ]);
    }

    /**
     * Downgrade terjadwal — `scheduled_plan_id` terisi, TANPA endpoint
     * pemakai di Tahap 2 (kolom ini baru dibaca scheduler di Tahap 6).
     * Dikombinasikan dengan state lain lewat `->state()` tambahan kalau
     * test butuh `ends_at` tertentu.
     */
    public function scheduledDowngrade(?Plan $scheduledPlan = null): static
    {
        return $this->state(fn () => [
            'scheduled_plan_id' => ($scheduledPlan ?? Plan::factory()->create())->id,
        ]);
    }

    /**
     * Dibatalkan (`cancelled_at` terisi) tapi `ends_at` belum lewat —
     * masih dapat paketnya sampai habis masa bayar (docs/phase2-progress.md
     * Tahap 2, pasangan pembanding "status cancelled").
     */
    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'ends_at' => now()->addDays(5),
        ]);
    }
}
