<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

/**
 * SATU-SATUNYA tempat bentuk email Flocity dirakit. Setiap notifikasi
 * (verifikasi email, atur ulang sandi, langganan) memanggil ini, bukan
 * `->line()`/`->action()` bawaan Laravel — template markdown bawaan
 * membawa logo Laravel, bahasa Inggris ("Regards", "If you're having
 * trouble clicking…"), dan tampilan yang sama dengan ribuan aplikasi
 * lain.
 *
 * Isi yang berasal dari pengguna (nama entitas, nama akun) masuk sebagai
 * string biasa dan di-escape Blade `{{ }}` di template — tidak ada
 * markdown, tidak ada `{!! !!}`. Nama entitas diketik pemilik mana pun
 * yang mendaftar sendiri; memperlakukannya sebagai HTML berarti XSS di
 * kotak masuk.
 *
 * Template: `resources/views/emails/message.blade.php` (HTML, tabel +
 * inline style supaya bertahan di Gmail/Outlook) dan
 * `emails/message-text.blade.php` (teks polos, selalu dikirim
 * berdampingan).
 */
final class FlocityMail
{
    /**
     * @param  array{
     *     subject: string,
     *     preheader: string,
     *     heading: string,
     *     paragraphs?: list<string>,
     *     facts?: array<string, string>,
     *     action?: array{label: string, url: string},
     *     note?: string|null,
     *     reason: string,
     * }  $content
     */
    public static function message(array $content): MailMessage
    {
        $data = [
            'preheader' => $content['preheader'],
            'heading' => $content['heading'],
            'paragraphs' => $content['paragraphs'] ?? [],
            'facts' => $content['facts'] ?? [],
            'action' => $content['action'] ?? null,
            'note' => $content['note'] ?? null,
            'reason' => $content['reason'],
            'siteUrl' => rtrim((string) config('app.frontend_url'), '/'),
            'siteHost' => parse_url((string) config('app.frontend_url'), PHP_URL_HOST) ?: 'flocity.id',
        ];

        return (new MailMessage)
            ->subject($content['subject'])
            ->view(['html' => 'emails.message', 'text' => 'emails.message-text'], $data);
    }

    /** Tanggal panjang Indonesia ("20 Desember 2026"), tidak bergantung `APP_LOCALE`. */
    public static function date(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->locale('id')->translatedFormat('j F Y');
    }

    /** Sapaan: nama depan kalau ada, "Halo," kalau tidak. */
    public static function greeting(object $notifiable): string
    {
        $name = trim((string) ($notifiable->name ?? ''));

        return $name === '' ? 'Halo,' : 'Halo '.strtok($name, ' ').',';
    }
}
