<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Subscription;
use App\Notifications\SubscriptionExpiringNotification;
use App\Support\DisplayTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * "Paket Anda akan berakhir" — dikirim H-N sebelum `ends_at`, N diambil
 * dari `config('subscription.notify_days_before')` (default `[7, 1]`,
 * docs/phase2-progress.md Tahap 6). Config, bukan konstanta — admin
 * mengubahnya tanpa deploy.
 *
 * TIDAK mengubah `status`/`plan_id` apa pun — murni pengiriman surat.
 * `ExpireSubscriptions` yang menulis transisi; command ini hanya
 * memberitahu SEBELUM transisi pertama terjadi.
 *
 * IDEMPOTENT per (entitas, hari): dicek lewat rentang satu hari pada `ends_at`
 * TEPAT pada tanggal H-N, bukan rentang `<=` — kalau command jalan dua
 * kali di hari yang sama, keduanya menemukan baris yang sama persis,
 * jadi penjaganya adalah "sudah terkirim HARI INI", dicatat di
 * `audit_logs` (`subscription.expiring_notified`) dan diperiksa sebelum
 * mengirim ulang.
 */
class NotifyExpiringSubscriptions extends Command
{
    protected $signature = 'subscriptions:notify-expiring';

    protected $description = 'Kirim notifikasi "akan berakhir" pada H-N sebelum ends_at (config subscription.notify_days_before)';

    public function handle(): int
    {
        $daysBefore = config('subscription.notify_days_before', [7, 1]);

        foreach ($daysBefore as $days) {
            $this->notifyForWindow((int) $days);
        }

        return self::SUCCESS;
    }

    private function notifyForWindow(int $daysBefore): void
    {
        // Hari menurut zona tampilan, sama dengan "N hari lagi" di emailnya.
        $today = DisplayTime::today();
        $target = $today->addDays($daysBefore);

        Subscription::query()
            ->where('status', 'active')
            ->where('ends_at', '>=', $target->utc())
            ->where('ends_at', '<', $target->addDay()->utc())
            ->with('plan', 'entity')
            ->each(function (Subscription $subscription) use ($daysBefore, $today): void {
                $alreadySent = AuditLog::query()
                    ->where('action', 'subscription.expiring_notified')
                    ->where('subject_type', 'entity')
                    ->where('subject_id', $subscription->entity_id)
                    ->where('created_at', '>=', $today->utc())
                    ->where('changes->days_before', $daysBefore)
                    ->exists();

                if ($alreadySent) {
                    return;
                }

                $owner = $subscription->entity->ownerUser();

                if ($owner !== null) {
                    Notification::send($owner, new SubscriptionExpiringNotification(
                        $subscription->entity,
                        $subscription->plan,
                        $subscription->ends_at,
                    ));
                }

                AuditLog::record(
                    actorId: null,
                    actorType: 'system',
                    action: 'subscription.expiring_notified',
                    subjectType: 'entity',
                    subjectId: $subscription->entity_id,
                    changes: [
                        'plan_id' => $subscription->plan_id,
                        'ends_at' => $subscription->ends_at->toIso8601String(),
                        'days_before' => $daysBefore,
                    ],
                );
            });
    }
}
