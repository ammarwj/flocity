<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicFormResource;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\EntitySlug;
use App\Services\EntityFormService;
use App\Services\FormSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Formulir — PUBLIK/ANONIM (Phase 4 Tahap 5). Dua endpoint dan hanya
 * dua: `show` (susunan field) dan `store` (kirim). TIDAK ADA endpoint
 * publik yang membaca kiriman, termasuk hitungannya (§0.5 poin 1).
 *
 * Penolakan: formulir tak ada / nonaktif / di luar batas paket →
 * 404 (§0.8) — pengunjung bukan pihak yang perlu tahu alasan
 * bisnisnya. `POST` membalas konfirmasi TANPA `ulid` kiriman: tidak
 * ada pegangan untuk menebak, dan pengirim tidak bisa membaca
 * kembali kirimannya.
 */
class PublicFormController extends Controller
{
    public function __construct(
        private readonly EntityFormService $forms,
        private readonly FormSubmissionService $submissions,
    ) {}

    /**
     * Slug entitas aktif, atau slug LAMA yang diarsipkan (QR/tautan
     * yang sudah beredar tetap hidup, CLAUDE.md "slug lama tetap
     * hidup") — keduanya hanya kalau entitasnya `published`.
     */
    private function resolveEntity(string $slug): Entity
    {
        $entity = Entity::published()->where('slug', $slug)->first();

        if (! $entity) {
            $archived = EntitySlug::where('slug', $slug)->with('entity')->first();

            if ($archived?->entity && $archived->entity->status === 'published') {
                $entity = $archived->entity;
            }
        }

        if (! $entity) {
            abort(404, 'Formulir tidak ditemukan.');
        }

        return $entity;
    }

    private function resolveForm(string $slug, string $formSlug): EntityForm
    {
        $entity = $this->resolveEntity($slug);

        return $this->forms->findPublic($entity, $formSlug)
            ?? abort(404, 'Formulir tidak ditemukan.');
    }

    public function show(string $slug, string $formSlug): JsonResponse
    {
        return (new PublicFormResource($this->resolveForm($slug, $formSlug)))->response();
    }

    public function store(Request $request, string $slug, string $formSlug): JsonResponse
    {
        $form = $this->resolveForm($slug, $formSlug);

        $this->submissions->submit($form, $form->visibleFields, $request->input('data'), $request->ip());

        return response()->json([
            'message' => $form->success_message ?: 'Terima kasih, formulir Anda sudah terkirim.',
        ], 201);
    }
}
