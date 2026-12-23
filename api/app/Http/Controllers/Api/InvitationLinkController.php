<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SetInitialPasswordRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\EntityInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Tautan undangan dari email (`/undangan/{token}` di web).
 *
 *   GET  /api/invitation-links/{token}           publik: undangan ini masih berlaku?
 *   POST /api/invitation-links/{token}/complete  publik: akun baru buat kata sandi,
 *                                                undangan diterima, langsung masuk
 *   POST /api/invitation-links/{token}/accept    ber-token: akun lama menerima
 *
 * Token salah, kedaluwarsa, sudah dipakai, atau entitasnya terhapus: semua
 * 404 dengan pesan yang sama. Pemegang tautan tidak diberi tahu mana yang
 * terjadi, dan tidak bisa memakai jawaban itu untuk menebak.
 *
 * GET menampilkan email penerima karena pemegang tautan adalah pemilik
 * kotak surat itu; ia tidak menampilkan apa pun tentang isi entitas
 * selain nama dan kategorinya (undangan bukan keanggotaan).
 */
class InvitationLinkController extends Controller
{
    public function __construct(private readonly EntityInvitationService $invitations) {}

    public function show(string $token): JsonResponse
    {
        $member = $this->invitations->findByToken($token) ?? abort(404, 'Tautan undangan tidak berlaku.');
        $member->load(['entity.primaryCategory', 'inviter', 'user']);

        return response()->json(['data' => [
            'entity' => [
                'id' => $member->entity->ulid,
                'name' => $member->entity->name,
                'category' => $member->entity->primaryCategory?->name,
            ],
            'invited_by' => $member->inviter?->name,
            'email' => $member->user->email,
            'needs_password' => (bool) $member->user->must_change_password,
            'expires_at' => $member->invitation_expires_at,
        ]]);
    }

    public function complete(SetInitialPasswordRequest $request, string $token): JsonResponse
    {
        $member = $this->invitations->completeNewAccount(
            $token,
            $request->string('password')->toString(),
            $this->ipHash($request),
        );

        $user = $member->user->refresh();
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'user' => new AuthUserResource($user),
            'access_token' => JWTAuth::fromUser($user),
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'entity_id' => $member->entity->ulid,
        ]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $member = $this->invitations->acceptByToken($token, $request->user(), $this->ipHash($request));

        return response()->json(['data' => ['entity_id' => $member->entity->ulid]]);
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
