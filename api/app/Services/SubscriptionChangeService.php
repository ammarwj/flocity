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
     *
     * GERBANG 1 (lubang uang, docs/phase2-progress.md Tahap 6 KEPUTUSAN
     * MENGIKAT): target yang NOMINALNYA lebih mahal dari paket aktif
     * saat ini ditolak 422. Tanpa ini, "downgrade" ke paket lebih mahal
     * menulis `scheduled_plan_id` tanpa invoice/pembayaran apa pun, dan
     * `ExpireSubscriptions` yang menerapkannya nanti berarti upgrade
     * gratis lewat jalur downgrade (audit keamanan Tahap 5, temuan #2).
     * Perbandingan pakai `Plan::priceFor($subscription->billing_period)`
     * — nominal, BUKAN `sort_order` maupun nama paket.
     *
     * Target SAMA dengan paket aktif: diterima sebagai NO-OP (200, HTTP
     * level — lihat controller), TANPA menulis apa pun di sini sama
     * sekali (tidak ada `scheduled_plan_id` yang disentuh, tidak ada
     * baris `subscription_history` baru) kalau jadwal yang diminta
     * SUDAH sama dengan jadwal yang tersimpan (dedup) — lihat pengecekan
     * di bawah. Dipilih NO-OP, bukan 422: "downgrade" ke paket sendiri
     * tidak merusak apa pun (akibatnya nol, dikonfirmasi audit Tahap
     * 5), dan 422 untuk aksi yang tidak berbahaya memaksa frontend
     * menangani error padahal tidak ada yang salah. Konsisten dengan
     * dedup di bawah: dua `POST` berturut ke target yang SAMA (termasuk
     * ke paket aktif) tidak melipatgandakan `subscription_history`.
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

            $currentPlan = $subscription->plan;
            $targetPrice = $plan->priceFor($subscription->billing_period);
            $currentPrice = $currentPlan->priceFor($subscription->billing_period);

            if ($targetPrice > $currentPrice) {
                throw ValidationException::withMessages([
                    'plan' => ['Paket tujuan lebih mahal dari paket Anda saat ini. Gunakan upgrade untuk naik paket.'],
                ]);
            }

            // Dedup: jadwal yang diminta SAMA dengan yang sudah
            // tersimpan (termasuk kasus "downgrade" ke paket aktif
            // sendiri, yang berarti `scheduled_plan_id` seharusnya NULL)
            // — tidak menulis apa pun, baris `subscription_history`
            // append-only tidak boleh menumpuk baris yang tidak
            // mengubah apa pun (docs/phase2-progress.md Tahap 6).
            $noopTarget = $plan->id === $subscription->plan_id
                ? $subscription->scheduled_plan_id === null
                : $subscription->scheduled_plan_id === $plan->id;

            if ($noopTarget) {
                return $subscription;
            }

            $fromPlanId = $subscription->plan_id;

            // Target SAMA dengan paket aktif saat ini (user "menurunkan"
            // ke paket yang sedang ia pakai) — jadwal yang benar adalah
            // TIDAK ADA jadwal, bukan jadwal ke dirinya sendiri.
            $scheduledPlanId = $plan->id === $subscription->plan_id ? null : $plan->id;

            $subscription->forceFill(['scheduled_plan_id' => $scheduledPlanId])->save();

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
                    'scheduled_plan_id' => $scheduledPlanId,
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
