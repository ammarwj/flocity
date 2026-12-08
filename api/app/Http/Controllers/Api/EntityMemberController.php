<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\ClearEntityMemberPermissionRequest;
use App\Http\Requests\Entity\RemoveEntityMemberRequest;
use App\Http\Requests\Entity\SetEntityMemberPermissionRequest;
use App\Http\Requests\Entity\StoreEntityMemberRequest;
use App\Http\Resources\EntityMemberResource;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use InvalidArgumentException;

/**
 * GET/POST/DELETE /api/entities/{ulid}/members (docs/api-contract.md
 * §6, butuh `entity.members.manage`) dan PUT/DELETE
 * .../members/{memberUlid}/permissions (owner saja, PRD §3.4).
 *
 * Dua gerbang wewenang BERBEDA di controller yang sama, dan keduanya
 * TIDAK ditulis di sini:
 *   - index/invite/remove  -> `EntityMemberPolicy` (`entity.members.manage`)
 *   - setPermission/clearPermission -> `PermissionOverrideService`
 *     (owner-DI-ENTITAS-ITU saja — lihat invarian 1 di docblock
 *     service itu)
 * Mencoba memeriksa keduanya dengan Policy yang sama akan mengizinkan
 * operator ber-izin `entity.members.manage` mengatur izin pengelola
 * lain — persis eskalasi yang PRD §3.2 "tiga hal tetap milik Owner"
 * melarang.
 */
class EntityMemberController extends Controller
{
    /**
     * GET /api/entities/{ulid}/members.
     */
    public function index(Entity $entity)
    {
        $this->authorize('viewAny', [EntityMember::class, $entity]);

        $members = $entity->entityMembers()
            ->with(['user', 'entityRole', 'permissionOverrides.permission'])
            ->get();

        return EntityMemberResource::collection($members);
    }

    /**
     * POST /api/entities/{ulid}/members — undang pengelola (role
     * `operator` tetap, lihat docblock `StoreEntityMemberRequest`).
     * `accepted_at` NULL — undangan bukan keanggotaan
     * (`PermissionResolver::entityMember()`: "Keanggotaan yang belum
     * diterima tidak punya wewenang apa pun").
     */
    public function store(StoreEntityMemberRequest $request, Entity $entity)
    {
        $this->authorize('invite', [EntityMember::class, $entity]);

        $target = User::where('email', $request->string('email')->toString())->firstOrFail();

        if ($entity->entityMembers()->where('user_id', $target->id)->exists()) {
            abort(422, 'Pengguna ini sudah menjadi pengelola entitas ini.');
        }

        $operatorRole = EntityRole::where('slug', 'operator')->firstOrFail();

        $member = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $target->id,
            'entity_role_id' => $operatorRole->id,
            'invited_by' => $request->user()->id,
            'accepted_at' => null,
        ]);

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'entity.member.invited',
            subjectType: 'entity_member',
            subjectId: $member->id,
            changes: ['entity_id' => $entity->id, 'user_id' => $target->id],
            ipHash: $this->ipHash($request),
        );

        return (new EntityMemberResource($member->load(['user', 'entityRole'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * DELETE /api/entities/{ulid}/members — keluarkan pengelola.
     * `{memberUlid}` di body, bukan path, supaya tidak menambah
     * segmen route baru di luar yang kontrak §6 sudah tetapkan
     * (`GET/POST/DELETE /api/entities/{ulid}/members` — satu bentuk
     * path untuk ketiga verb).
     */
    public function destroy(RemoveEntityMemberRequest $request, Entity $entity)
    {
        $member = $entity->entityMembers()->where('ulid', $request->string('member')->toString())->firstOrFail();

        $this->authorize('remove', $member);

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'entity.member.removed',
            subjectType: 'entity_member',
            subjectId: $member->id,
            changes: ['entity_id' => $entity->id, 'user_id' => $member->user_id],
            ipHash: $this->ipHash($request),
        );

        $member->delete();

        return response()->noContent();
    }

    /**
     * PUT /api/entities/{ulid}/members/{memberUlid}/permissions — owner
     * SAJA (PRD §3.4). Controller tidak menulis guard-nya sendiri,
     * hanya menangkap exception dari `PermissionOverrideService` (pola
     * identik `Admin\UserController::setPermission()`).
     */
    public function setPermission(
        SetEntityMemberPermissionRequest $request,
        Entity $entity,
        string $memberUlid,
        PermissionOverrideService $service
    ) {
        $member = $entity->entityMembers()->where('ulid', $memberUlid)->firstOrFail();
        $actor = $request->user();

        try {
            $row = $service->setEntityPermission(
                $actor,
                $member,
                $request->string('permission')->toString(),
                $request->string('effect')->toString(),
                $request->input('reason'),
            );
        } catch (UnauthorizedException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: $row->effect === 'grant' ? 'permission.entity.grant' : 'permission.entity.deny',
            subjectType: 'entity_member',
            subjectId: $member->id,
            changes: ['permission' => $request->string('permission')->toString(), 'effect' => $row->effect],
            ipHash: $this->ipHash($request),
        );

        return response()->json(['data' => [
            'permission' => $request->string('permission')->toString(),
            'effect' => $row->effect,
        ]]);
    }

    /**
     * DELETE /api/entities/{ulid}/members/{memberUlid}/permissions —
     * owner saja.
     */
    public function clearPermission(
        ClearEntityMemberPermissionRequest $request,
        Entity $entity,
        string $memberUlid,
        PermissionOverrideService $service
    ) {
        $member = $entity->entityMembers()->where('ulid', $memberUlid)->firstOrFail();
        $actor = $request->user();
        $permissionSlug = $request->string('permission')->toString();

        try {
            $service->clearEntityPermission($actor, $member, $permissionSlug);
        } catch (UnauthorizedException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'permission.entity.clear',
            subjectType: 'entity_member',
            subjectId: $member->id,
            changes: ['permission' => $permissionSlug],
            ipHash: $this->ipHash($request),
        );

        return response()->json(['data' => ['permission' => $permissionSlug, 'cleared' => true]]);
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
