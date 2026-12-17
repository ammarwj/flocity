<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\StoreProfileEventRequest;
use App\Models\Entity;
use App\Services\ProfileEventService;
use Illuminate\Http\Response;

/**
 * POST /api/entities/{slug}/events — PUBLIK, tanpa token, di-throttle
 * (`analytics-ingest`). Dipanggil Route Handler Next.js yang meneruskan
 * IP pengunjung lewat `X-Forwarded-For` dan user agent pengunjung lewat
 * `X-Client-User-Agent` (fetch server-ke-server membawa UA Next sendiri,
 * yang akan menyamakan semua pengunjung satu IP — temuan Phase 3 no. 9).
 *
 * Entitas ditemukan dari slug terbit SAJA: draft/ditangguhkan/slug
 * arsip = 404 dan nol baris. Tidak ada endpoint pembaca untuk
 * `profile_events` di mana pun.
 */
class ProfileEventController extends Controller
{
    public function store(StoreProfileEventRequest $request, string $slug, ProfileEventService $events): Response
    {
        $entity = Entity::published()->where('slug', $slug)->first();

        if (! $entity) {
            abort(404, 'Profil tidak ditemukan atau belum dipublikasikan.');
        }

        $userAgent = $request->header('X-Client-User-Agent') ?: $request->userAgent();

        $events->recordVisit(
            $entity,
            $request->validated('type'),
            $request->validated('referrer'),
            $request->ip(),
            is_string($userAgent) ? $userAgent : null,
        );

        return response()->noContent();
    }
}
