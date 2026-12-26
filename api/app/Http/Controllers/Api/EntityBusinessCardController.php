<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\SaveBusinessCardRequest;
use App\Http\Resources\EntityBusinessCardResource;
use App\Models\Entity;
use App\Models\EntityBusinessCard;
use App\Services\EntityImageService;
use App\Support\BusinessCardFields;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kartu nama entitas (fitur paket `business_card`). Paket ditegakkan saat
 * SIMPAN di sini dan saat UNDUH di web lewat `meta.enabled`: turun paket
 * menahan unduhan, tidak menghapus kartunya. Menghapus boleh di paket apa pun.
 */
class EntityBusinessCardController extends Controller
{
    public function __construct(private readonly EntityImageService $images) {}

    /** Kartu tersimpan, atau kartu awal yang terisi dari profil. */
    public function show(string $ulid): JsonResponse
    {
        return $this->respond($this->editable($ulid));
    }

    public function save(SaveBusinessCardRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);

        if (! FeatureResolver::enabled($entity, 'business_card')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup kartu nama. Tingkatkan paket untuk mengaktifkannya.',
                'business_card',
                0,
            );
        }

        // Diperiksa sebelum konversi supaya tidak ada objek yatim di R2.
        $upload = $request->file('image');
        $keepsImage = ! $request->boolean('remove_image')
            && EntityBusinessCard::where('entity_id', $entity->id)->whereNotNull('media_file_id')->exists();
        if ($request->validated('design') === EntityBusinessCard::CUSTOM && ! $upload && ! $keepsImage) {
            throw ValidationException::withMessages(['image' => ['Unggah gambar desain kartu lebih dulu.']]);
        }

        $image = $upload ? $this->images->store($entity, $upload, 'business-card', $request->user()->id) : null;

        $replaced = DB::transaction(function () use ($request, $entity, $image) {
            // Dua penyimpanan bersamaan tidak boleh sama-sama membuat baris.
            Entity::whereKey($entity->id)->lockForUpdate()->first();

            $card = EntityBusinessCard::forEntity($entity);
            $card->fill([
                'design' => $request->validated('design'),
                'text_color' => $request->validated('text_color'),
                'fields' => $request->cardFields(),
            ]);

            $replaced = null;
            if ($image !== null || $request->boolean('remove_image')) {
                $replaced = $card->mediaFile;
                $card->media_file_id = $image?->id;
            }
            $card->save();

            return $replaced;
        });

        $this->images->discard($replaced);

        return $this->respond($entity);
    }

    /** Membalas kartu awal, supaya formulir kembali ke isi profil. */
    public function destroy(string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);

        $card = EntityBusinessCard::with('mediaFile')->where('entity_id', $entity->id)->first();
        $card?->delete();
        $this->images->discard($card?->mediaFile);

        return $this->respond($entity);
    }

    private function editable(string $ulid): Entity
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        return $entity;
    }

    private function respond(Entity $entity): JsonResponse
    {
        return (new EntityBusinessCardResource(EntityBusinessCard::forEntity($entity)))
            ->additional(['meta' => [
                'enabled' => FeatureResolver::enabled($entity, 'business_card'),
                'fields' => BusinessCardFields::limits(),
            ]])
            ->response()
            ->setStatusCode(200);
    }
}
