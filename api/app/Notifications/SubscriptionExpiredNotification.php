<?php

namespace App\Notifications;

use App\Models\Entity;
use App\Models\Plan;
use App\Support\FlocityMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Masa aktif paket Anda berakhir" — dikirim `ExpireSubscriptions` tepat
 * saat transisi `active` → `grace` (docs/phase2-progress.md Tahap 6).
 * Fitur paket MASIH JALAN selama `config('subscription.grace_days')`
 * hari sesudah ini (§0.2) — surat ini mengatakan itu, bukan "paket Anda
 * sudah dicabut".
 */
class SubscriptionExpiredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Entity $entity,
        public readonly Plan $plan,
        public readonly int $graceDays,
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
        $url = rtrim(config('app.frontend_url'), '/')."/dashboard/entitas/{$this->entity->ulid}/langganan";

        $graceUntil = now()->addDays($this->graceDays);

        return FlocityMail::message([
            'subject' => "Masa aktif paket {$this->plan->name} untuk {$this->entity->name} sudah berakhir",
            'preheader' => "Fitur paket masih berjalan {$this->graceDays} hari lagi, sampai ".FlocityMail::date($graceUntil).'.',
            'heading' => 'Masa aktif paket Anda sudah berakhir',
            'paragraphs' => [
                FlocityMail::greeting($notifiable),
                "Masa aktif paket {$this->plan->name} untuk {$this->entity->name} sudah berakhir. Fitur paket masih berjalan penuh selama {$this->graceDays} hari ke depan.",
                'Kalau belum diperpanjang sampai tanggal di bawah, paket diturunkan. Data Anda tidak dihapus: foto dan isi yang melebihi batas hanya disembunyikan, dan tampil lagi begitu paket diperpanjang.',
            ],
            'facts' => [
                'Entitas' => $this->entity->name,
                'Paket' => $this->plan->name,
                'Fitur paket berjalan sampai' => FlocityMail::date($graceUntil),
            ],
            'action' => ['label' => 'Perpanjang paket', 'url' => $url],
            'note' => 'Sudah memperpanjang? Abaikan email ini.',
            'reason' => 'Anda menerima email ini karena tercatat sebagai pemilik entitas di Flocity.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription.expired_grace',
            'entity_id' => $this->entity->id,
            'entity_ulid' => $this->entity->ulid,
            'entity_name' => $this->entity->name,
            'plan_name' => $this->plan->name,
            'grace_days' => $this->graceDays,
        ];
    }
}
