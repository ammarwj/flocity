<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateEntityStatusRequest;
use App\Http\Resources\Admin\AdminEntityResource;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Support\QueryParam;
use Illuminate\Http\Request;

/**
 * Dashboard admin platform — kelola entitas. FQN beda dari
 * `App\Http\Controllers\Api\EntityController` (dashboard entitas
 * publik/pemilik) — namespace `Api\Admin` memisahkan keduanya secara
 * eksplisit, bukan cuma nama file.
 *
 * INVARIAN: `updateStatus` TIDAK PERNAH menyentuh `entity_verifications`.
 * Mengubah status entitas (termasuk suspend) adalah moderasi platform;
 * status verifikasi murni keputusan verification officer (PRD §8.4) dan
 * hanya ditulis lewat `EntityVerificationController`.
 */
class EntityController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAnyAsAdmin', Entity::class);

        $query = Entity::query()->with(['primaryCategory', 'entityVerification']);

        if ($status = QueryParam::string($request, 'status')) {
            $query->where('status', $status);
        }

        return AdminEntityResource::collection($query->paginate(20));
    }

    public function updateStatus(UpdateEntityStatusRequest $request, Entity $entity)
    {
        $this->authorize('manageStatus', $entity);

        $actor = $request->user();
        $oldStatus = $entity->status;
        $newStatus = $request->string('status')->toString();

        $entity->update([
            'status' => $newStatus,
            'published_at' => $newStatus === 'published' ? ($entity->published_at ?? now()) : $entity->published_at,
        ]);

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity.status.changed',
            subjectType: 'entity',
            subjectId: $entity->id,
            changes: ['from' => $oldStatus, 'to' => $newStatus],
            ipHash: $this->ipHash($request),
        );

        return new AdminEntityResource($entity->fresh(['primaryCategory', 'entityVerification']));
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
