<?php

namespace App\Notifications;

use App\Models\Entity;
use App\Models\EntityForm;
use App\Support\FlocityMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Ada pesan baru", dikirim `FormSubmissionNotifier` ke pemilik entitas.
 *
 * Isi kiriman dan data pengirimnya TIDAK ditulis di email: kotak surat akan
 * menjadi salinan data warga di luar gerbang `submissions.view` dan di luar
 * hak hapus pemilik. Emailnya hanya mengarah ke dashboard.
 */
class FormSubmissionReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Entity $entity,
        public readonly EntityForm $form,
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
        $url = rtrim(config('app.frontend_url'), '/')
            ."/dashboard/entitas/{$this->entity->ulid}/formulir/{$this->form->ulid}/kiriman";
        $contact = $this->form->isContact();

        return FlocityMail::message([
            'subject' => ($contact ? 'Pesan baru' : 'Kiriman baru')." untuk {$this->entity->name}",
            'preheader' => 'Buka dashboard untuk membacanya.',
            'heading' => $contact ? 'Ada pesan baru' : 'Ada kiriman baru',
            'paragraphs' => [
                FlocityMail::greeting($notifiable),
                $contact
                    ? "Pengunjung profil {$this->entity->name} mengirim pesan lewat formulir kontak."
                    : "Pengunjung profil {$this->entity->name} mengisi formulir {$this->form->name}.",
            ],
            'action' => ['label' => $contact ? 'Baca pesan' : 'Lihat kiriman', 'url' => $url],
            'note' => 'Demi keamanan data pengirim, isinya hanya bisa dibaca di dashboard.',
            'reason' => 'Anda menerima email ini karena tercatat sebagai pemilik entitas di Flocity.',
        ]);
    }
}
