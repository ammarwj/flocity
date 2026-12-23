<?php

namespace App\Notifications;

use App\Models\Entity;
use App\Support\FlocityMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Anda diundang mengelola {entitas}" — dikirim `EntityInvitationService`
 * setiap kali owner mengundang (atau mengundang ulang) seseorang.
 *
 * Tautannya `{FRONTEND_URL}/undangan/{token}`. Akun baru diarahkan ke
 * "buat kata sandi"; akun lama diminta masuk dulu. Kata sandi awal TIDAK
 * ditulis di email: tautan sudah cukup untuk masuk, dan kata sandi bersama
 * di kotak surat adalah salinan rahasia yang tidak perlu ada.
 *
 * Hanya kanal `mail`: token di kanal `database` akan tersimpan mentah di
 * tabel notifikasi, padahal `entity_members` sengaja hanya menyimpan
 * hash-nya.
 */
class EntityInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Entity $entity,
        public readonly string $inviterName,
        public readonly string $token,
        public readonly bool $needsPassword,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.frontend_url'), '/')."/undangan/{$this->token}";
        $days = max(1, (int) config('invitations.ttl_days'));

        return FlocityMail::message([
            'subject' => "{$this->inviterName} mengundang Anda mengelola {$this->entity->name} di Flocity",
            'preheader' => "Tautan berlaku {$days} hari.",
            'heading' => "Anda diundang mengelola {$this->entity->name}",
            'paragraphs' => [
                FlocityMail::greeting($notifiable),
                "{$this->inviterName} mengundang Anda menjadi operator {$this->entity->name} di Flocity. Operator bisa memperbarui profil, foto, dan isi entitas sesuai izin yang diberikan pemiliknya.",
                $this->needsPassword
                    ? 'Akun Flocity untuk email ini sudah kami siapkan. Tekan tombol di bawah, buat kata sandi Anda, lalu Anda langsung dibawa ke entitas ini.'
                    : 'Tekan tombol di bawah, masuk dengan akun Flocity Anda, lalu undangan langsung diterima.',
            ],
            'action' => [
                'label' => $this->needsPassword ? 'Buat kata sandi dan mulai' : 'Terima undangan',
                'url' => $url,
            ],
            'note' => "Tautan ini berlaku {$days} hari dan hanya bisa dipakai sekali. Tidak mengenal {$this->inviterName} atau {$this->entity->name}? Abaikan email ini.",
            'reason' => 'Anda menerima email ini karena seseorang mengundang alamat email Anda menjadi pengelola entitas di Flocity.',
        ]);
    }
}
