<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Notifications\SubscriptionExpiredNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Scheduler kedaluwarsa langganan (docs/phase2-progress.md Tahap 6).
 * Menyapu `(status, ends_at)` — index yang ERD §5 sediakan justru untuk
 * ini — dan melakukan TIGA transisi, bukan satu:
 *
 *   1. `active` → `grace`     : fitur TETAP jalan, kirim notifikasi.
 *   2. `grace` → `expired`    : `scheduled_plan_id` NULL, paket → default.
 *   3. `grace` → paket baru   : `scheduled_plan_id` terisi, TUKAR paket.
 *
 * Transisi 3 TIDAK mengubah `status` secara terlihat (keduanya berarti
 * "berlangganan") — yang berubah adalah `plan_id`. Test yang hanya
 * memeriksa `status` tidak melihat bug di cabang ini (docs Tahap 6).
 *
 * MENCATAT (status, history, notifikasi, audit log), TIDAK
 * MENENTUKAN akses — itu pekerjaan `FeatureResolver`, yang membaca
 * tanggal secara independen (§0.2). Command ini mati semalam TIDAK
 * BOLEH berarti langganan gratis semalam, dan sebaliknya: command ini
 * TIDAK PERNAH menyentuh `entity_verifications` (Premium ≠ Verified).
 *
 * IDEMPOTENT: jalan dua kali di hari yang sama tidak menulis dua baris
 * `subscription_history` dan tidak mengirim dua notifikasi. Idempotensi
 * dicapai karena setiap query SELALU memeriksa `status` SAAT INI sebagai
 * bagian filter transisi — baris yang sudah `grace` tidak lagi
 * memenuhi kondisi transisi 1, baris yang sudah `expired` atau sudah
 * ditukar (plan_id = scheduled_plan_id, status masih `active`) tidak
 * lagi memenuhi kondisi transisi 2/3.
 */
class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Terapkan transisi kedaluwarsa langganan (active->grace->expired/downgrade terjadwal)';

    public function handle(): int
    {
        $graceDays = (int) config('subscription.grace_days', 3);

        $this->transitionActiveToGrace();
        $this->transitionGraceToExpiredOrScheduled($graceDays);

        return self::SUCCESS;
    }

    /**
     * Transisi 1: `active` → `grace`. Fitur tetap jalan
     * (`FeatureResolver` tidak membaca `status`) — ini SEMATA pencatatan
     * + pemicu notifikasi "masa aktif berakhir".
     */
    private function transitionActiveToGrace(): void
    {
        Subscription::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', now())
            ->with('plan', 'entity')
            ->each(function (Subscription $subscription): void {
                DB::transaction(function () use ($subscription): void {
                    // Dikunci + dibaca ulang status di dalam lock —
                    // pola yang sama dengan `PaymentNotificationService`
                    // (invarian "status pembayaran diputuskan di atas
                    // baris yang di-lock", diusulkan audit Tahap 4).
                    // Mencegah command yang di-overlap (dua proses
                    // `schedule:work` atau retry manual bersamaan)
                    // menulis transisi yang sama dua kali.
                    $subscriptionLocked = Subscription::whereKey($subscription->id)
                        ->lockForUpdate()
                        ->first();

                    if ($subscriptionLocked === null || $subscriptionLocked->status !== 'active') {
                        return; // sudah ditransisikan proses lain.
                    }

                    $subscriptionLocked->forceFill(['status' => 'grace'])->save();

                    AuditLog::record(
                        actorId: null,
                        actorType: 'system',
                        action: 'subscription.entered_grace',
                        subjectType: 'entity',
                        subjectId: $subscription->entity_id,
                        changes: [
                            'plan_id' => $subscription->plan_id,
                            'ends_at' => $subscription->ends_at->toIso8601String(),
                            'grace_days' => (int) config('subscription.grace_days', 3),
                        ],
                    );

                    $owner = $subscription->entity->ownerUser();

                    if ($owner !== null) {
                        Notification::send($owner, new SubscriptionExpiredNotification(
                            $subscription->entity,
                            $subscription->plan,
                            (int) config('subscription.grace_days', 3),
                        ));
                    }
                });
            });
    }

    /**
     * Transisi 2 dan 3: grace sudah habis (`ends_at` + `grace_days`
     * terlewat). Cabangnya ditentukan `scheduled_plan_id`.
     */
    private function transitionGraceToExpiredOrScheduled(int $graceDays): void
    {
        Subscription::query()
            ->where('status', 'grace')
            ->where('ends_at', '<=', now()->subDays($graceDays))
            ->each(function (Subscription $subscription): void {
                DB::transaction(function () use ($subscription): void {
                    $locked = Subscription::whereKey($subscription->id)
                        ->lockForUpdate()
                        ->first();

                    if ($locked === null || $locked->status !== 'grace') {
                        return;
                    }

                    if ($locked->scheduled_plan_id !== null) {
                        $this->applyScheduledDowngrade($locked);
                    } else {
                        $this->expireToDefault($locked);
                    }
                });
            });
    }

    /**
     * Transisi 3: tukar `plan_id` ke `scheduled_plan_id`.
     *
     * GERBANG 2 (lubang uang, docs/phase2-progress.md Tahap 6 KEPUTUSAN
     * MENGIKAT, pertahanan KEDUA sesudah `SubscriptionChangeService`):
     * `scheduled_plan_id` TIDAK PERNAH diterapkan kalau nominalnya lebih
     * mahal dari plan yang SEDANG BERJALAN — apa pun isi kolomnya. Ini
     * menutup jalur di mana kolom itu diisi LANGSUNG ke DB melewati
     * endpoint (data korup/manipulasi), yang gerbang 1 tidak bisa
     * mencegah karena gerbang 1 hanya berlaku di endpoint. Kasus itu
     * diperlakukan SAMA dengan `scheduled_plan_id` NULL (turun ke
     * default) DAN dicatat sebagai anomali di `AuditLog`.
     */
    private function applyScheduledDowngrade(Subscription $subscription): void
    {
        $currentPlan = $subscription->plan;
        $scheduledPlan = Plan::find($subscription->scheduled_plan_id);

        if ($scheduledPlan === null) {
            // `scheduled_plan_id` menunjuk paket yang sudah tidak ada
            // (seharusnya tidak mungkin — FK `nullOnDelete` — tapi kalau
            // baris ini tercapai, jatuh ke default, bukan 500 saat
            // scheduler berjalan tanpa pengawasan.
            $this->expireToDefault($subscription);

            return;
        }

        $scheduledPrice = $scheduledPlan->priceFor($subscription->billing_period);
        $currentPrice = $currentPlan->priceFor($subscription->billing_period);

        if ($scheduledPrice > $currentPrice) {
            AuditLog::record(
                actorId: null,
                actorType: 'system',
                action: 'subscription.downgrade_rejected_anomaly',
                subjectType: 'entity',
                subjectId: $subscription->entity_id,
                changes: [
                    'requested_scheduled_plan_id' => $scheduledPlan->id,
                    'requested_scheduled_plan_price' => $scheduledPrice,
                    'current_plan_id' => $currentPlan->id,
                    'current_plan_price' => $currentPrice,
                    'reason' => 'scheduled_plan_id lebih mahal dari plan berjalan — diperlakukan sebagai NULL, bukan diterapkan.',
                ],
            );

            $this->expireToDefault($subscription);

            return;
        }

        $fromPlanId = $subscription->plan_id;
        $billingPeriod = $subscription->billing_period;
        $startedAt = now();
        $endsAt = $billingPeriod === 'yearly'
            ? $startedAt->copy()->addYear()
            : $startedAt->copy()->addMonth();

        $subscription->forceFill([
            'plan_id' => $scheduledPlan->id,
            'scheduled_plan_id' => null,
            // Periode ini tidak dibayar invoice mana pun. Membiarkan
            // invoice lama tercatat membuat upgrade berikutnya diberi
            // kredit dari nominal paket mahal yang periodenya sudah habis
            // (`CheckoutQuoteService`). NULL = kredit 0.
            'source_invoice_id' => null,
            'status' => 'active',
            'started_at' => $startedAt,
            'ends_at' => $endsAt,
        ])->save();

        DB::table('subscription_history')->insert([
            'ulid' => (string) Str::ulid(),
            'entity_id' => $subscription->entity_id,
            'from_plan_id' => $fromPlanId,
            'to_plan_id' => $scheduledPlan->id,
            'reason' => 'downgrade',
            'changed_by' => null,
            'created_at' => now(),
        ]);

        AuditLog::record(
            actorId: null,
            actorType: 'system',
            action: 'subscription.scheduled_downgrade_applied',
            subjectType: 'entity',
            subjectId: $subscription->entity_id,
            changes: [
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $scheduledPlan->id,
                'ends_at' => $endsAt->toIso8601String(),
            ],
        );
    }

    /**
     * Transisi 2: tidak ada jadwal — turun ke paket default
     * (`plans.is_default`, §0.3). Dipakai juga sebagai FALLBACK gerbang
     * 2 di atas (anomali nominal, atau `scheduled_plan_id` yatim).
     */
    private function expireToDefault(Subscription $subscription): void
    {
        $default = Plan::default()->first();

        if ($default === null) {
            // Lingkungan belum di-seed (tidak ada baris is_default) —
            // tidak ada paket default untuk dipindahkan, biarkan baris
            // ini `grace` lewat batas waktunya sampai seeder jalan,
            // daripada menulis `plan_id = null` yang melanggar FK
            // NOT NULL `subscriptions.plan_id`.
            return;
        }

        $fromPlanId = $subscription->plan_id;

        $subscription->forceFill([
            'plan_id' => $default->id,
            'scheduled_plan_id' => null,
            'status' => 'expired',
        ])->save();

        DB::table('subscription_history')->insert([
            'ulid' => (string) Str::ulid(),
            'entity_id' => $subscription->entity_id,
            'from_plan_id' => $fromPlanId,
            'to_plan_id' => $default->id,
            'reason' => 'expiration',
            'changed_by' => null,
            'created_at' => now(),
        ]);

        AuditLog::record(
            actorId: null,
            actorType: 'system',
            action: 'subscription.expired',
            subjectType: 'entity',
            subjectId: $subscription->entity_id,
            changes: [
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $default->id,
            ],
        );
    }
}
