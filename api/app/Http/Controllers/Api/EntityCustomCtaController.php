<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\UpdateCustomCtaRequest;
use App\Models\Entity;
use App\Models\EntityDetail;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Tombol khusus di profil publik (fitur paket `custom_cta`). Satu-satunya
 * penulis `entity_details.custom_cta`.
 *
 * Paket ditegakkan saat SIMPAN di sini dan saat TAMPIL di
 * `EntityPublicResource`: turun paket menyembunyikan tombol, tidak
 * menghapusnya. Menghapus boleh di paket apa pun.
 */
class EntityCustomCtaController extends Controller
{
    public function update(UpdateCustomCtaRequest $request, string $ulid): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        if (! FeatureResolver::enabled($entity, 'custom_cta')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup tombol khusus. Tingkatkan paket untuk mengaktifkannya.',
                'custom_cta',
                0,
            );
        }

        $cta = $request->safe()->only(['label', 'url']);
        EntityDetail::updateOrCreate(['entity_id' => $entity->id], ['custom_cta' => $cta]);

        return response()->json(['data' => $cta]);
    }

    public function destroy(string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        EntityDetail::where('entity_id', $entity->id)->update(['custom_cta' => null]);

        return response()->noContent();
    }
}
