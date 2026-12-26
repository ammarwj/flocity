<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\SavePromoRequest;
use App\Http\Resources\EntityPromoResource;
use App\Models\Entity;
use App\Models\EntityPromo;
use App\Models\MediaFile;
use App\Services\ImageConversionException;
use App\Services\ImageConversionService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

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
        private readonly ImageConversionService $imageConversion,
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
        $image = $upload ? $this->storeImage($entity, $upload, $request->user()->id) : null;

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

        $this->discard($replaced);

        return (new EntityPromoResource($promo->load('mediaFile')))->response()->setStatusCode(200);
    }

    public function destroy(string $ulid): Response
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        $promo = EntityPromo::with('mediaFile')->where('entity_id', $entity->id)->first();
        $promo?->delete();
        $this->discard($promo?->mediaFile);

        return response()->noContent();
    }

    private function storeImage(Entity $entity, UploadedFile $file, int $userId): MediaFile
    {
        try {
            $converted = $this->imageConversion->convertForSlot($file, 'promo');
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages(['image' => [$e->getMessage()]]);
        }

        $path = 'entities/'.$entity->ulid.'/promo/'.Str::ulid().'.webp';

        if (! Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp'])) {
            throw new RuntimeException('Gambar promo gagal ditulis ke R2.');
        }

        return MediaFile::create([
            'disk' => 'r2',
            'path' => $path,
            'mime' => 'image/webp',
            'size_bytes' => strlen($converted['bytes']),
            'width' => $converted['width'],
            'height' => $converted['height'],
            'checksum' => hash('sha256', $converted['bytes']),
            'uploaded_by' => $userId,
        ]);
    }

    private function discard(?MediaFile $file): void
    {
        if ($file === null) {
            return;
        }

        $file->delete();
        Storage::disk($file->disk)->delete($file->path);
    }
}
