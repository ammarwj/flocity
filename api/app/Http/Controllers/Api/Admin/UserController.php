<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClearUserPermissionRequest;
use App\Http\Requests\Admin\SetUserPermissionRequest;
use App\Http\Requests\Admin\UpdateUserPlatformRoleRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\AuditLog;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\PermissionOverrideService;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use InvalidArgumentException;

/**
 * Dashboard admin platform — kelola pengguna. Gate lewat `UserPolicy`,
 * tidak ada perbandingan role sebagai string di sini kecuali untuk
 * `managePlatformRole` yang keputusan user eksplisit meminta
 * `hasPlatformRole('super_admin')` DI DALAM Policy itu sendiri (bukan di
 * controller) — lihat docblock `UserPolicy::managePlatformRole()`.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->with('platformRole');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('platform_role')) {
            $query->whereHas('platformRole', fn ($q) => $q->where('slug', $request->string('platform_role')));
        }

        return AdminUserResource::collection($query->paginate(20));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user)
    {
        $this->authorize('manage', $user);

        $actor = $request->user();
        $newStatus = $request->string('status')->toString();

        /*
         * Bijak, bukan wajib ditegakkan server di tugas ini (dicatat di
         * laporan): mencegah aktor mengunci dirinya sendiri secara tidak
         * sengaja lewat endpoint yang seharusnya untuk MENGELOLA ORANG
         * LAIN.
         */
        if ($actor->id === $user->id && in_array($newStatus, ['suspended', 'banned'], true)) {
            abort(422, 'Tidak dapat mengubah status akun sendiri menjadi nonaktif.');
        }

        $oldStatus = $user->status;
        // `User::$fillable` sengaja sempit (lihat #[Fillable] di model —
        // bukan lingkup tugas ini untuk diubah); `forceFill` dipakai di
        // sini karena kolom ini ditulis lewat gate admin yang sudah
        // diperiksa di atas, bukan dari input mass-assignment biasa.
        $user->forceFill(['status' => $newStatus])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'user.status.changed',
            subjectType: 'user',
            subjectId: $user->id,
            changes: ['from' => $oldStatus, 'to' => $newStatus],
            ipHash: $this->ipHash($request),
        );

        return new AdminUserResource($user->fresh('platformRole'));
    }

    public function updatePlatformRole(UpdateUserPlatformRoleRequest $request, User $user)
    {
        $this->authorize('managePlatformRole', $user);

        $actor = $request->user();
        $oldRoleSlug = $user->platformRole?->slug;
        $newRoleSlug = $request->input('platform_role');

        $newRoleId = null;
        if ($newRoleSlug !== null) {
            $newRole = PlatformRole::where('slug', $newRoleSlug)->first();

            if (! $newRole) {
                abort(422, 'Role platform tidak dikenal.');
            }

            $newRoleId = $newRole->id;
        }

        // Lihat catatan `forceFill` di updateStatus() — alasan sama.
        $user->forceFill(['platform_role_id' => $newRoleId])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'user.platform_role.changed',
            subjectType: 'user',
            subjectId: $user->id,
            changes: ['from' => $oldRoleSlug, 'to' => $newRoleSlug],
            ipHash: $this->ipHash($request),
        );

        return new AdminUserResource($user->fresh('platformRole'));
    }

    /**
     * Controller TIDAK menulis logika guard sendiri — PermissionOverrideService
     * melempar exception, di sini hanya ditangkap dan diubah jadi response
     * (lihat instruksi tugas #4).
     */
    public function setPermission(SetUserPermissionRequest $request, User $user, PermissionOverrideService $service)
    {
        $actor = $request->user();

        try {
            $row = $service->setPlatformPermission(
                $actor,
                $user,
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
            action: $row->effect === 'grant' ? 'permission.platform.grant' : 'permission.platform.deny',
            subjectType: 'user',
            subjectId: $user->id,
            changes: ['permission' => $request->string('permission')->toString(), 'effect' => $row->effect],
            ipHash: $this->ipHash($request),
        );

        return response()->json(['data' => [
            'permission' => $request->string('permission')->toString(),
            'effect' => $row->effect,
        ]]);
    }

    public function clearPermission(ClearUserPermissionRequest $request, User $user, PermissionOverrideService $service)
    {
        $actor = $request->user();
        $permissionSlug = $request->string('permission')->toString();

        try {
            $service->clearPlatformPermission($actor, $user, $permissionSlug);
        } catch (UnauthorizedException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'permission.platform.clear',
            subjectType: 'user',
            subjectId: $user->id,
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
