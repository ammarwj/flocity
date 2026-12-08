<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateVerificationRequest;
use App\Http\Resources\Admin\AdminVerificationResource;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityVerification;
use Illuminate\Http\Request;

/**
 * Sisi ADMIN dari verifikasi entitas: list + keputusan
 * (approve/reject/suspend/pending). Namespace `Api` (bukan `Api\Admin`)
 * sesuai penugasan tugas ini — dipasang di grup route `/api/admin/...`
 * lewat path, bukan namespace. Method `submit` (pengajuan dokumen oleh
 * pengelola entitas) BUKAN lingkup controller ini; tidak ditulis di sini
 * sama sekali — lihat laporan tugas.
 *
 * INVARIAN KERAS: tidak ada jalur apa pun di sini yang membaca
 * subscription/plan untuk menentukan keputusan verifikasi (PRD §8.4,
 * CLAUDE.md "Verified ≠ Premium"). `EntityVerification` juga sengaja
 * tidak punya relasi ke subscriptions/plans (lihat docblock model).
 */
class EntityVerificationController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()?->hasPlatformPermission('verifications.manage')) {
            abort(403, 'Tidak berhak mengelola verifikasi.');
        }

        $query = EntityVerification::query()->with(['entity', 'reviewer']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return AdminVerificationResource::collection($query->paginate(20));
    }

    /**
     * `entity_verifications` tidak punya `ulid` sendiri (ERD §3) — path
     * param di sini adalah `ulid` ENTITAS-nya, bukan baris verifikasi.
     * Dicatat eksplisit di laporan tugas sebagai gap model.
     */
    public function update(UpdateVerificationRequest $request, Entity $entity)
    {
        if (! $request->user()?->hasPlatformPermission('verifications.manage')) {
            abort(403, 'Tidak berhak mengelola verifikasi.');
        }

        $verification = $entity->entityVerification;

        if (! $verification) {
            abort(404, 'Entitas ini belum memiliki pengajuan verifikasi.');
        }

        $actor = $request->user();
        $oldStatus = $verification->status;
        $newStatus = $request->string('decision')->toString();

        $verification->update([
            'status' => $newStatus,
            'notes' => $request->input('notes', $verification->notes),
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
        ]);

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'verification.decided',
            subjectType: 'entity_verification',
            subjectId: $verification->id,
            changes: ['from' => $oldStatus, 'to' => $newStatus],
            ipHash: $this->ipHash($request),
        );

        return new AdminVerificationResource($verification->fresh(['entity', 'reviewer']));
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
