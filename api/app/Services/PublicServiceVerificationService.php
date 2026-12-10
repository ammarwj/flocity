<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PublicService;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * PENJAWAB TUNGGAL untuk `last_verified_at` + `verified_by`
 * (docs/phase3-progress.md §0.1). Keduanya TIDAK ADA di
 * `PublicService::$fillable` — ini satu-satunya jalur yang menulisnya.
 *
 * `verified_by` SELALU `auth()->id()` DIPANGGIL DI DALAM service ini —
 * method `verify()` SENGAJA tidak menerima parameter `verified_by`
 * atau `actor` sama sekali, supaya tidak ada cara bagi pemanggil
 * (controller, test, job) untuk menitipkan aktor lain lewat payload.
 * Ini dibuktikan lewat SIGNATURE method, bukan hanya nilai akhirnya —
 * lihat `PublicServiceVerificationServiceTest`.
 */
class PublicServiceVerificationService
{
    public function verify(PublicService $service): void
    {
        $actorId = Auth::id();

        if ($actorId === null) {
            throw new RuntimeException('Verifikasi layanan publik butuh aktor yang terautentikasi.');
        }

        /*
         * `forceFill()`, bukan `update()` — `last_verified_at` dan
         * `verified_by` SENGAJA dikeluarkan dari `$fillable`
         * (docs/phase3-progress.md §0.1), jadi `update()` akan diam-diam
         * TIDAK menulis keduanya. `forceFill()` melewati guard
         * mass-assignment itu, dan ini satu-satunya tempat yang boleh
         * melakukannya untuk kedua kolom ini.
         */
        $service->forceFill([
            'last_verified_at' => now(),
            'verified_by' => $actorId,
        ])->save();

        AuditLog::record(
            actorId: $actorId,
            actorType: 'user',
            action: 'public_service.verified',
            subjectType: 'public_service',
            subjectId: $service->id,
            changes: ['last_verified_at' => $service->last_verified_at->toIso8601String()],
        );
    }
}
