<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SATU-SATUNYA penulis `subscriptions` + `subscription_history` dalam
 * konteks pembayaran (docs/phase2-progress.md Tahap 4). Dipanggil HANYA
 * oleh `PaymentNotificationService`, dan hanya sesudah status pembayaran
 * dipetakan ke `paid`.
 *
 * SELURUH data aktivasi diambil dari INVOICE MILIK SISTEM — `plan_id`,
 * `billing_period_snapshot`, `period_end`. Tidak ada satu parameter pun
 * yang berasal dari payload gateway, dan signature method ini yang
 * menegakkannya: ia hanya menerima `Invoice`, jadi tidak ada cara
 * memanggilnya dengan angka dari internet.
 *
 * TIDAK ADA JALUR APA PUN KE `entity_verifications` DI FILE INI.
 * Premium ≠ Verified (PRD §8.4): status Verified hanya dari keputusan
 * verification officer atas dokumen pendukung, tidak pernah sebagai efek
 * samping pembayaran. Ini file yang paling punya MOTIF menulisnya
 * (ia satu-satunya kode yang tahu "entitas ini baru saja membayar"),
 * jadi ia ikut dipindai test statis
 * `VerifiedNotPurchasableProbeTest::test_only_one_writer_of_verification_status_exists`.
 */
class SubscriptionActivationService
{
    /**
     * Aktifkan/perpanjang langganan entitas sesuai invoice yang baru
     * dibayar.
     *
     * Satu baris `subscriptions` per entitas (`UNIQUE (entity_id)`) —
     * riwayatnya hidup di `subscription_history`, bukan di baris
     * tambahan di sini.
     */
    public function activate(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $existing = Subscription::where('entity_id', $invoice->entity_id)->first();
            $fromPlanId = $existing?->plan_id;

            $billingPeriod = $invoice->billing_period_snapshot;

            // Periode baru dihitung dari TANGGAL BAYAR, bukan dari
            // `ends_at` lama (keputusan user 2026-12-09 poin 3, dikukuhkan
            // 2026-12-23). Sisa periode lama tidak dibawa ke sini: untuk
            // upgrade ia sudah jadi potongan harga di invoice
            // (`CheckoutQuoteService`), jadi membawanya lagi berarti
            // menghitungnya dua kali.
            $startedAt = now();
            $endsAt = $billingPeriod === 'yearly'
                ? $startedAt->copy()->addYear()
                : $startedAt->copy()->addMonth();

            Subscription::updateOrCreate(
                ['entity_id' => $invoice->entity_id],
                [
                    'plan_id' => $invoice->plan_id,
                    'status' => 'active',
                    'billing_period' => $billingPeriod,
                    'started_at' => $startedAt,
                    'ends_at' => $endsAt,
                    'cancelled_at' => null,
                    // Dasar kredit upgrade berikutnya: nominal invoice INI.
                    'source_invoice_id' => $invoice->id,
                    /*
                     * Downgrade terjadwal DIBERSIHKAN saat pembayaran
                     * baru masuk. Tanpa ini, pelanggan yang menjadwalkan
                     * turun paket lalu berubah pikiran dan membayar
                     * paket lebih tinggi akan tetap diturunkan saat
                     * periode berakhir — ia membayar, lalu kehilangan.
                     * Jalur yang tidak akan ditemukan siapa pun secara
                     * manual (docs/phase2-progress.md Tahap 5).
                     */
                    'scheduled_plan_id' => null,
                ]
            );

            /*
             * `reason`: `renewal` kalau paketnya SAMA dengan yang
             * sebelumnya, `upgrade` kalau berbeda atau belum ada
             * langganan sama sekali.
             *
             * Keterbatasan yang diakui: pembayaran ke paket yang LEBIH
             * MURAH juga tercatat `upgrade`, karena konteks
             * pembayaran tidak bisa membedakan "naik" dari "turun"
             * tanpa membandingkan harga — dan harga paket berubah
             * sewaktu-waktu di tangan admin, jadi perbandingan itu
             * tidak stabil. `downgrade` di CHECK constraint dicadangkan
             * untuk jalur `POST .../downgrade` Tahap 5, yang memang
             * tahu maksud user karena user yang memintanya. Mencatat
             * arah yang salah lebih buruk daripada mencatat satu
             * kategori yang jujur: "paket berubah lewat pembayaran".
             */
            $reason = ($fromPlanId !== null && $fromPlanId === $invoice->plan_id)
                ? 'renewal'
                : 'upgrade';

            DB::table('subscription_history')->insert([
                'ulid' => (string) Str::ulid(),
                'entity_id' => $invoice->entity_id,
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $invoice->plan_id,
                'reason' => $reason,
                // Aktivasi dipicu webhook, bukan orang — `changed_by`
                // NULL dan aktornya tercatat di audit log sebagai
                // 'system' (ERD §10).
                'changed_by' => null,
                'created_at' => now(),
            ]);

            AuditLog::record(
                actorId: null,
                actorType: 'system',
                action: 'subscription.activated',
                subjectType: 'entity',
                subjectId: $invoice->entity_id,
                changes: [
                    'invoice_number' => $invoice->number,
                    'from_plan_id' => $fromPlanId,
                    'to_plan_id' => $invoice->plan_id,
                    'reason' => $reason,
                    'billing_period' => $billingPeriod,
                    'ends_at' => $endsAt->toIso8601String(),
                ],
            );
        });
    }
}
