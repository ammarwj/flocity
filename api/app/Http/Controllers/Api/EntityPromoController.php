<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\SavePromoRequest;
use App\Http\Resources\EntityPromoResource;
use App\Models\Entity;
use App\Models\EntityPromo;
use App\Services\EntityImageService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Banner promo di profil publik (fitur paket `promo_features`).
 *
 * Paket ditegakkan saat SIMPAN di sini dan saat TAMPIL di
 * `EntityPublicResource`: turun paket menyembunyikan, tidak menghapus.
 * Menghapus boleh di paket apa pun.
 */
class EntityPromoController extends Controller
{
    public function __construct(
        private readonly EntityImageService $images,
    ) {}

    /** Satu banner per entitas, jadi membuat dan mengubah adalah jalur yang sama. */
    public function save(SavePromoRequest $request, string $ulid): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        if (! FeatureResolver::enabled($entity, 'promo_features')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup banner promo. Tingkatkan paket untuk mengaktifkannya.',
                'promo_features',
                0,
            );
        }

        $upload = $request->file('image');
        $image = $upload ? $this->images->store($entity, $upload, 'promo', $request->user()->id) : null;

        [$promo, $replaced] = DB::transaction(function () use ($request, $entity, $image): array {
            // Kunci baris entitas: dua penyimpanan bersamaan tidak boleh sama-sama
            // membuat baris, atau kehilangan jejak gambar yang digantikan.
            Entity::whereKey($entity->id)->lockForUpdate()->first();

            $promo = EntityPromo::where('entity_id', $entity->id)->first() ?? new EntityPromo;
            $promo->entity_id = $entity->id;
            $promo->fill($request->safe()->only(['title', 'url', 'starts_on', 'ends_on']));

            $replaced = null;
            if ($image !== null || $request->boolean('remove_image')) {
                $replaced = $promo->mediaFile;
                $promo->media_file_id = $image?->id;
            }
            $promo->save();

            return [$promo, $replaced];
        });

        $this->images->discard($replaced);

        return (new EntityPromoResource($promo->load('mediaFile')))->response()->setStatusCode(200);
    }

    public function destroy(string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        $promo = EntityPromo::with('mediaFile')->where('entity_id', $entity->id)->first();
        $promo?->delete();
        $this->images->discard($promo?->mediaFile);

        return response()->noContent();
    }
}
