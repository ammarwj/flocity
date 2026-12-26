<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * PENULIS TUNGGAL `advertisements.status` (`ads.publish`).
 * `AdvertisementSingleWriterTest` memindai `api/app/` untuk memastikan
 * tidak ada penulis lain.
 *
 * Status yang ditulis hanya `draft`, `active`, `paused`, `rejected`. "Sedang
 * berjalan"/"selesai" diturunkan dari tanggal (`Advertisement::scopeLive`).
 */
class AdvertisementPublishingService
{
    public function publish(Advertisement $ad, User $actor): void
    {
        $errors = [];

        if ($ad->media_file_id === null) {
            $errors['media'] = ['Banner iklan belum diunggah, belum bisa ditayangkan.'];
        }

        if ($ad->target_url === null && $ad->target_entity_id === null) {
            $errors['target_url'] = ['Tujuan iklan belum diisi, belum bisa ditayangkan.'];
        }

        if ($ad->ends_at->lte(now())) {
            $errors['ends_at'] = ['Jadwal iklan sudah lewat. Perbarui tanggal selesai sebelum menayangkan.'];
        }

        if ($ad->status === 'active') {
            $errors['status'] = ['Iklan ini sudah berstatus tayang.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->transition($ad, 'active', $actor, 'advertisement.published');
    }

    public function pause(Advertisement $ad, User $actor): void
    {
        if ($ad->status !== 'active') {
            throw ValidationException::withMessages([
                'status' => ['Hanya iklan yang berstatus tayang yang bisa dijeda.'],
            ]);
        }

        $this->transition($ad, 'paused', $actor, 'advertisement.paused');
    }

    /**
     * Admin menolak banner buatan pemilik entitas. Alasannya ditampilkan ke
     * pemilik dan hilang begitu ia mengirim ulang atau bannernya disetujui.
     */
    public function reject(Advertisement $ad, User $actor, string $note): void
    {
        if ($ad->owner_entity_id === null || $ad->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Hanya banner dari pemilik entitas yang menunggu persetujuan yang bisa ditolak.'],
            ]);
        }

        $this->transition($ad, 'rejected', $actor, 'advertisement.rejected', ['reason' => $note], $note);
    }

    /**
     * Dipanggil saat pengelola (`ads.manage`) mengubah KONTEN iklan yang
     * sedang `active` (judul, tujuan, penempatan, banner). Tanpa ini
     * `ads.manage` bisa mengganti tujuan iklan yang sudah disetujui
     * penerbit menjadi apa pun, dan pemisahan `manage`/`publish` jadi
     * hiasan. Iklan kembali ke `draft` dan harus diterbitkan ulang.
     */
    public function returnToDraft(Advertisement $ad, User $actor, string $reason): void
    {
        if ($ad->status === 'draft') {
            return;
        }

        $this->transition($ad, 'draft', $actor, 'advertisement.returned_to_draft', ['reason' => $reason]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transition(Advertisement $ad, string $to, User $actor, string $action, array $extra = [], ?string $note = null): void
    {
        $from = $ad->status;

        // `forceFill()` — `status` sengaja di luar `$fillable`.
        $ad->forceFill(['status' => $to, 'review_note' => $note])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: $action,
            subjectType: 'advertisement',
            subjectId: $ad->id,
            changes: ['from' => $from, 'to' => $to] + $extra,
        );
    }
}
