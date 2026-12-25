<?php

namespace App\Notifications;

use App\Models\Entity;
use App\Models\Plan;
use App\Support\DisplayTime;
use App\Support\FlocityMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * "Paket Anda akan berakhir" — dikirim `NotifyExpiringSubscriptions`
 * pada H-N sebelum `ends_at` (`config('subscription.notify_days_before')`,
 * docs/phase2-progress.md Tahap 6). Sistem notifikasi Laravel BAWAAN
 * (`Notification::send()`/`$user->notify()`), bukan tabel + pengirim
 * sendiri (CLAUDE.md "Jangan bangun dari nol").
 *
 * Dikirim ke OWNER entitas (`Entity::ownerUser()`), bukan ke setiap
 * anggota — owner yang bertanggung jawab atas pembayaran paket.
 */
class SubscriptionExpiringNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Entity $entity,
        public readonly Plan $plan,
        public readonly Carbon $endsAt,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $daysLeft = max(0, (int) DisplayTime::today()->diffInDays(DisplayTime::local($this->endsAt)->startOfDay()));
        $url = rtrim(config('app.frontend_url'), '/')."/dashboard/entitas/{$this->entity->ulid}/langganan";

        return FlocityMail::message([
            'subject' => "Paket {$this->plan->name} untuk {$this->entity->name} berakhir {$daysLeft} hari lagi",
            'preheader' => 'Berakhir '.FlocityMail::date($this->endsAt).'. Perpanjang supaya fitur paket tidak terhenti.',
            'heading' => "Paket Anda berakhir {$daysLeft} hari lagi",
            'paragraphs' => [
                FlocityMail::greeting($notifiable),
                "Paket {$this->plan->name} untuk {$this->entity->name} akan berakhir. Perpanjang sebelum tanggal itu supaya fitur paket tetap berjalan tanpa jeda.",
            ],
            'facts' => [
                'Entitas' => $this->entity->name,
                'Paket' => $this->plan->name,
                'Berakhir pada' => FlocityMail::date($this->endsAt),
            ],
            'action' => ['label' => 'Kelola langganan', 'url' => $url],
            'note' => 'Sudah memperpanjang? Abaikan email ini. Profil dasar entitas Anda tetap tampil apa pun paketnya.',
            'reason' => 'Anda menerima email ini karena tercatat sebagai pemilik entitas di Flocity.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription.expiring',
            'entity_id' => $this->entity->id,
            'entity_ulid' => $this->entity->ulid,
            'entity_name' => $this->entity->name,
            'plan_name' => $this->plan->name,
            'ends_at' => $this->endsAt->toIso8601String(),
        ];
    }
}
