<?php

namespace App\Services;

use App\Models\EntityForm;
use App\Notifications\FormSubmissionReceivedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Mengabari pemilik entitas bahwa ada kiriman formulir baru.
 *
 * Formulirnya publik dan tanpa akun, jadi satu email per kiriman berarti
 * siapa pun bisa membanjiri kotak surat pemilik. Dalam satu jendela
 * (`forms.notify_window_minutes`) paling banyak dua email per formulir:
 * kiriman pertama langsung, sisanya digabung jadi satu di akhir jendela.
 */
class FormSubmissionNotifier
{
    /** Tidak pernah melempar: kiriman warga sudah tersimpan. */
    public function received(EntityForm $form): void
    {
        try {
            $this->notify($form);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notify(EntityForm $form): void
    {
        $owner = $form->entity->ownerUser();

        if (! $owner) {
            return;
        }

        $notification = new FormSubmissionReceivedNotification($form->entity, $form);
        $end = now()->addMinutes(max(1, (int) config('forms.notify_window_minutes')));
        $key = "form-notify:{$form->id}";

        if (Cache::add($key, $end->getTimestamp(), $end)) {
            $owner->notify($notification);

            return;
        }

        $end = Carbon::createFromTimestamp((int) Cache::get($key, now()->getTimestamp()));

        // Hanya kiriman kedua yang menjadwalkan; sesudahnya sudah tercakup.
        if (Cache::add("{$key}:{$end->getTimestamp()}", true, $end->copy()->addMinute())) {
            $owner->notify($notification->delay($end));
        }
    }
}
