<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SATU-SATUNYA penulis perubahan paket DI LUAR aktivasi pembayaran
 * (docs/phase2-progress.md Tahap 5). Beda dari `SubscriptionActivationService`
 * (yang menulis `plan_id` sesudah pembayaran) dan `ExpireSubscriptions`
 * (Tahap 6, yang menerapkan `scheduled_plan_id` saat grace habis) — class
 * ini HANYA menjadwalkan/membatalkan, tidak pernah menyentuh `plan_id`.
 *
 * TIDAK ADA invoice, TIDAK ADA Snap, TIDAK ADA baris `payments` di sini —
 * downgrade bukan pembayaran (keputusan user 2026-12-09 poin 1).
 *
 * TIDAK ADA JALUR APA PUN KE `entity_verifications`/`EntityVerification`
 * di file ini — dipindai statis oleh
 * `VerifiedNotPurchasableProbeTest::test_subscription_change_service_is_actually_scanned_and_clean()`,
 * pola yang sama dengan `SubscriptionActivationService`. Premium ≠
 * Verified (PRD §8.4).
 */
class SubscriptionChangeService
{
    /**
     * Jadwalkan penurunan paket entitas — berlaku **akhir periode**
     * (keputusan user 2026-12-09 poin 1). Menulis `scheduled_plan_id`
     * SAJA; `plan_id` tidak disentuh. Paket lama tetap jalan sampai
     * `ends_at` (+ grace) — `ExpireSubscriptions` (Tahap 6) yang nanti
     * menerapkannya.
     *
     * Entitas tanpa baris `subscriptions` (paket default/Free) tidak
     * punya apa pun untuk diturunkan — dilempar sebagai
     * `ValidationException` (422, pesan nonteknis), bukan exception
     * generik, supaya controller bisa langsung meneruskannya ke klien.
     */
    public function scheduleDowngrade(Entity $entity, Plan $plan, ?User $actor = null): Subscription
    {
        return DB::transaction(function () use ($entity, $plan, $actor): Subscription {
            $subscription = Subscription::where('entity_id', $entity->id)->first();

            if ($subscription === null) {
                throw ValidationException::withMessages([
                    'plan' => ['Entitas ini belum berlangganan paket apa pun, tidak ada yang bisa diturunkan.'],
                ]);
            }

            $fromPlanId = $subscription->plan_id;

            $subscription->forceFill(['scheduled_plan_id' => $plan->id])->save();

            DB::table('subscription_history')->insert([
                'ulid' => (string) Str::ulid(),
                'entity_id' => $entity->id,
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $plan->id,
                'reason' => 'downgrade',
                'changed_by' => $actor?->id,
                'created_at' => now(),
            ]);

            AuditLog::record(
                actorId: $actor?->id,
                actorType: $actor !== null ? 'user' : 'system',
                action: 'subscription.downgrade_scheduled',
                subjectType: 'entity',
                subjectId: $entity->id,
                changes: [
                    'from_plan_id' => $fromPlanId,
                    'scheduled_plan_id' => $plan->id,
                ],
            );

            return $subscription->refresh();
        });
    }

    /**
     * Batalkan penurunan terjadwal — `scheduled_plan_id = NULL`.
     *
     * Idempotent dipilih sebagai NO-OP: memanggil ini pada entitas yang
     * tidak punya downgrade terjadwal (atau tidak punya `subscriptions`
     * sama sekali) tidak melempar apa pun, cukup tidak melakukan apa-apa.
     * Alasannya: `DELETE .../downgrade` adalah aksi "pastikan tidak ada
     * downgrade terjadwal" dari sudut klien — klien yang memanggilnya dua
     * kali (misal retry jaringan) tidak boleh melihat error pada
     * percobaan kedua, karena keadaan yang ia minta (tidak ada downgrade)
     * sudah tercapai.
     */
    public function cancelScheduledDowngrade(Entity $entity, ?User $actor = null): ?Subscription
    {
        return DB::transaction(function () use ($entity, $actor): ?Subscription {
            $subscription = Subscription::where('entity_id', $entity->id)->first();

            if ($subscription === null || $subscription->scheduled_plan_id === null) {
                return $subscription;
            }

            $cancelledPlanId = $subscription->scheduled_plan_id;

            $subscription->forceFill(['scheduled_plan_id' => null])->save();

            AuditLog::record(
                actorId: $actor?->id,
                actorType: $actor !== null ? 'user' : 'system',
                action: 'subscription.downgrade_cancelled',
                subjectType: 'entity',
                subjectId: $entity->id,
                changes: [
                    'cancelled_scheduled_plan_id' => $cancelledPlanId,
                ],
            );

            return $subscription->refresh();
        });
    }
}
