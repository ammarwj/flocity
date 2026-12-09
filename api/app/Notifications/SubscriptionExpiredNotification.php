<?php

namespace App\Notifications;

use App\Models\Entity;
use App\Models\Plan;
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

        return (new MailMessage)
            ->subject("Masa aktif paket {$this->plan->name} untuk {$this->entity->name} sudah berakhir")
            ->greeting('Halo,')
            ->line("Masa aktif paket **{$this->plan->name}** untuk entitas **{$this->entity->name}** sudah berakhir.")
            ->line("Fitur paket Anda masih berfungsi penuh selama {$this->graceDays} hari ke depan. Sesudah itu, paket akan diturunkan kalau belum diperpanjang.")
            ->action('Perpanjang Sekarang', $url)
            ->line('Kalau Anda sudah memperpanjang, abaikan surat ini.');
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
