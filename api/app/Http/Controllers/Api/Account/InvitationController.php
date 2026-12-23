<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvitationResource;
use App\Models\AuditLog;
use App\Models\EntityMember;
use App\Services\EntityInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Undangan pengelola entitas, dilihat dari sisi ORANG YANG DIUNDANG.
 *
 *   GET    /api/invitations                 daftar undangan tertunda saya
 *   POST   /api/invitations/{ulid}/accept   terima: `accepted_at` terisi
 *   DELETE /api/invitations/{ulid}          tolak: baris undangan dihapus
 *
 * Tanpa id entitas di URL dan tanpa Policy: setiap query BERMULA dari
 * `$request->user()->entityMembers()`, jadi undangan milik orang lain
 * tidak pernah ditemukan (404, bukan 403, supaya ulid undangan orang lain
 * tidak bisa dipastikan keberadaannya). Ini satu-satunya jalur yang
 * mengisi `accepted_at` sesudah entitas dibuat; pembuat entitas mendapat
 * `accepted_at` langsung di `EntityController::store()`.
 *
 * Menerima undangan memberi akses ke data entitas, termasuk kiriman
 * formulir warga kalau owner kelak memberi izinnya. Karena itu ia
 * persetujuan pribadi: super admin yang sedang "masuk sebagai" pengguna
 * ditolak (`not.impersonating`), sama seperti ganti kata sandi.
 */
class InvitationController extends Controller
{
    public function index(Request $request)
    {
        $invitations = $this->pendingFor($request)
            ->with(['entity.primaryCategory', 'inviter', 'entityRole'])
            ->latest()
            ->get();

        return InvitationResource::collection($invitations);
    }

    public function accept(Request $request, string $invitation, EntityInvitationService $invitations)
    {
        $member = DB::transaction(function () use ($request, $invitation, $invitations) {
            // Kunci baris: dua klik "Terima" bersamaan tidak menulis dua
            // audit log untuk satu keanggotaan.
            $member = $this->pendingFor($request)
                ->where('ulid', $invitation)
                ->lockForUpdate()
                ->firstOrFail();

            $invitations->accept($member, $request->user(), $this->ipHash($request));

            return $member;
        });

        return response()->json(['data' => [
            'id' => $member->ulid,
            'entity_id' => $member->entity->ulid,
            'accepted_at' => $member->accepted_at,
        ]]);
    }

    public function decline(Request $request, string $invitation)
    {
        DB::transaction(function () use ($request, $invitation) {
            $member = $this->pendingFor($request)
                ->where('ulid', $invitation)
                ->lockForUpdate()
                ->firstOrFail();

            AuditLog::record(
                actorId: $request->user()->id,
                actorType: 'user',
                action: 'entity.member.declined',
                subjectType: 'entity_member',
                subjectId: $member->id,
                changes: ['entity_id' => $member->entity_id, 'user_id' => $member->user_id],
                ipHash: $this->ipHash($request),
            );

            $member->delete();
        });

        return response()->noContent();
    }

    /**
     * Undangan tertunda milik pemanggil, pada entitas yang masih ada
     * (`whereHas` ikut menyaring entitas yang sudah di-soft-delete).
     */
    private function pendingFor(Request $request)
    {
        return EntityMember::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('accepted_at')
            ->whereHas('entity');
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
