<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\UpdateDescriptionRequest;
use App\Models\Entity;
use App\Models\EntityDetail;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Deskripsi lengkap di profil publik (fitur paket `full_description`).
 * Satu-satunya penulis `entity_details.description_long`.
 *
 * Paket ditegakkan saat SIMPAN di sini dan saat TAMPIL di
 * `EntityPublicResource`: turun paket menyembunyikan, tidak menghapus.
 * Menghapus boleh di paket apa pun.
 */
class EntityDescriptionController extends Controller
{
    public function update(UpdateDescriptionRequest $request, string $ulid): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        if (! FeatureResolver::enabled($entity, 'full_description')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup deskripsi lengkap. Tingkatkan paket untuk mengaktifkannya.',
                'full_description',
                0,
            );
        }

        $body = $request->validated('body');
        EntityDetail::updateOrCreate(['entity_id' => $entity->id], ['description_long' => $body]);

        return response()->json(['data' => ['body' => $body]]);
    }

    public function destroy(string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        EntityDetail::where('entity_id', $entity->id)->update(['description_long' => null]);

        return response()->noContent();
    }
}
