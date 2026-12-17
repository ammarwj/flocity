<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\EntityMedia;
use App\Services\EntityQrCodeService;
use App\Services\ProfileEventService;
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
        private readonly ProfileEventService $events,
    ) {}

    public function show(Request $request, string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('viewAny', [EntityMedia::class, $entity]);

        $format = $request->query('format', 'svg');

        $result = $this->qrCode->generate($entity, is_string($format) ? $format : 'svg');

        // "QR diunduh" (bukan "dipindai") — dicatat DI SERVER, hanya kalau
        // klien menandai unduhan (`?download=1`). Pratinjau <img> di
        // dashboard memanggil endpoint yang sama dan bukan unduhan.
        // Sesudah authorize() + generate() sukses; visitor_hash NULL.
        if ($request->boolean('download')) {
            $this->events->recordQrDownload($entity);
        }

        return response($result['bytes'], Response::HTTP_OK, [
            'Content-Type' => $result['content_type'],
        ]);
    }
}
