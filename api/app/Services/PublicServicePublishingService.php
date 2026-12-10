<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PublicService;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * PENJAWAB TUNGGAL untuk "apakah layanan ini boleh tampil ke publik?"
 * (docs/phase3-progress.md §0.1). `is_published` TIDAK ADA di
 * `PublicService::$fillable` — ini satu-satunya jalur yang
 * menulisnya. `PublicServiceSinglePublisherTest` memindai `api/app/`
 * untuk memastikan tidak ada penulis lain.
 *
 * Kelayakan dijawab `PublicService::isEligibleForPublishing()` yang
 * SUDAH ADA di model — service ini memanggilnya, tidak menulis ulang
 * aturannya (satu penjawab, bukan dua).
 */
class PublicServicePublishingService
{
    /**
     * Menolak dengan `ValidationException` ber-field (`source` dan/atau
     * `last_verified_at`) kalau layanan belum layak terbit (PRD §5.6 —
     * layanan darurat wajib terverifikasi SEBELUM dipublikasikan;
     * docs/phase3-progress.md §0.9 — aturan ini berlaku untuk SEMUA
     * layanan, bukan hanya darurat).
     */
    public function publish(PublicService $service, User $actor): void
    {
        if (! $service->isEligibleForPublishing()) {
            $errors = [];

            if (blank($service->source)) {
                $errors['source'] = ['Sumber data wajib diisi sebelum layanan ini bisa diterbitkan.'];
            }

            if ($service->last_verified_at === null) {
                $errors['last_verified_at'] = ['Layanan ini belum diverifikasi, belum bisa diterbitkan.'];
            }

            throw ValidationException::withMessages($errors);
        }

        /*
         * `forceFill()`, bukan `update()` — `is_published` SENGAJA
         * dikeluarkan dari `$fillable` (docs/phase3-progress.md §0.1),
         * jadi `update()` akan diam-diam TIDAK menulis apa pun.
         * `forceFill()` melewati guard mass-assignment itu, dan ini
         * satu-satunya tempat yang boleh melakukannya untuk
         * `is_published`.
         */
        $service->forceFill(['is_published' => true])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'public_service.published',
            subjectType: 'public_service',
            subjectId: $service->id,
            changes: ['from' => false, 'to' => true],
        );
    }

    /**
     * Menyembunyikan layanan dari publik. Tidak ada jalur OTOMATIS
     * yang memanggil ini (docs/phase3-progress.md §0.10) — hanya admin
     * sadar lewat endpoint `unpublish`.
     */
    public function unpublish(PublicService $service, User $actor): void
    {
        $service->forceFill(['is_published' => false])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'public_service.unpublished',
            subjectType: 'public_service',
            subjectId: $service->id,
            changes: ['from' => true, 'to' => false],
        );
    }
}
