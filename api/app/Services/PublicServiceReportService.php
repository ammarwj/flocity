<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PublicServiceReport;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * PENJAWAB TUNGGAL untuk `status`/`handled_by`/`handled_at` di
 * `public_service_reports` (docs/phase3-progress.md Tahap 6, pola sama
 * dengan `PublicServicePublishingService` di §0.1). `PublicServiceReport`
 * TIDAK mencantumkan ketiga kolom ini di `$fillable` — ini satu-satunya
 * jalur yang menulisnya.
 *
 * TIDAK PERNAH menulis ke `PublicService` — ini aturan terpenting di
 * tahap ini (progress doc §Tahap 6). `handle()` hanya menyentuh baris
 * `public_service_reports`.
 *
 * `handled_by` SELALU `auth()->id()` dari parameter `$actor` yang
 * WAJIB berupa `User` sungguhan yang memanggil — method ini TIDAK
 * menerima `handled_by` sebagai id mentah dari payload request, supaya
 * tidak ada cara bagi pemanggil untuk menitipkan aktor lain.
 */
class PublicServiceReportService
{
    private const ALLOWED_STATUSES = ['resolved', 'rejected'];

    public function handle(PublicServiceReport $report, User $actor, string $status, ?string $adminNote = null): void
    {
        if (! in_array($status, self::ALLOWED_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => ['Status penindakan tidak dikenal.'],
            ]);
        }

        /*
         * `forceFill()`, bukan `update()` — `status`/`handled_by`/
         * `handled_at` SENGAJA dikeluarkan dari `$fillable`, jadi
         * `update()` akan diam-diam TIDAK menulis ketiganya. Ini
         * satu-satunya tempat yang boleh melewati guard itu.
         */
        $report->forceFill([
            'status' => $status,
            'handled_by' => $actor->id,
            'handled_at' => now(),
            'admin_note' => $adminNote,
        ])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: $status === 'resolved' ? 'public_service_report.resolved' : 'public_service_report.rejected',
            subjectType: 'public_service_report',
            subjectId: $report->id,
            changes: ['public_service_id' => $report->public_service_id, 'status' => $status],
        );
    }
}
