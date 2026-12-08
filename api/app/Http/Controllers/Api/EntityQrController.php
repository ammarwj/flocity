<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\EntityMedia;
use App\Services\EntityQrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * QR Code profil entitas (CLAUDE.md "Slug, QR Code, dan URL publik").
 * Wewenangnya sama dengan melihat galeri dashboard entitas — anggota
 * entitas boleh melihat QR entitasnya; `EntityMediaPolicy::viewAny()`
 * dipakai ulang di sini karena pertanyaannya identik: "apakah
 * pemanggil anggota entitas ini", bukan pertanyaan baru yang butuh
 * Policy baru.
 */
class EntityQrController extends Controller
{
    public function __construct(
        private readonly EntityQrCodeService $qrCode,
    ) {}

    public function show(Request $request, string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('viewAny', [EntityMedia::class, $entity]);

        $format = $request->query('format', 'svg');

        $result = $this->qrCode->generate($entity, is_string($format) ? $format : 'svg');

        return response($result['bytes'], Response::HTTP_OK, [
            'Content-Type' => $result['content_type'],
        ]);
    }
}
