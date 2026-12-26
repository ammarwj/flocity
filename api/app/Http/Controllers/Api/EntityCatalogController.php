<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ReorderRequest;
use App\Http\Requests\Catalog\StoreRequest;
use App\Http\Requests\Catalog\UpdateRequest;
use App\Http\Requests\Entity\UpdateLayoutRequest;
use App\Http\Requests\Media\StoreEntityMediaRequest;
use App\Http\Resources\CatalogItemResource;
use App\Models\Entity;
use App\Models\EntityCatalogItem;
use App\Models\MediaFile;
use App\Services\ImageConversionException;
use App\Services\ImageConversionService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Katalog produk & layanan entitas (Phase 4 Tahap 2,
 * docs/phase4-progress.md). Gate wewenang SATU-SATUNYA:
 * `EntityCatalogItemPolicy` (`entity.catalog.manage`), dipanggil lewat
 * `$this->authorize()` — tidak ada `if` role di sini (CLAUDE.md
 * "Authorization lewat Policy"). Gate PAKET: `catalog` (boolean) +
 * `catalog_max_items` (limit) lewat `FeatureResolver`, TIDAK PERNAH
 * nama paket.
 *
 * NOL TRANSAKSI (PRD §17): tidak ada endpoint beli, tidak ada stok.
 * `price` murni tampilan.
 */
class EntityCatalogController extends Controller
{
    public function __construct(
        private readonly ImageConversionService $imageConversion,
    ) {}

    /**
     * Resolve entitas dari `{ulid}` TANPA menyaring keanggotaan di
     * level query — isolasi antarentitas ditegakkan Policy, bukan
     * scope query. Pola persis `EntityMediaController::resolveEntity()`.
     */
    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    private function resolveItem(Entity $entity, string $itemUlid): EntityCatalogItem
    {
        return EntityCatalogItem::where('entity_id', $entity->id)
            ->where('ulid', $itemUlid)
            ->firstOrFail();
    }

    public function index(string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('viewAny', [EntityCatalogItem::class, $entity]);

        $items = $entity->entityCatalogItems()
            ->with('mediaFile')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return CatalogItemResource::collection($items)->response();
    }

    public function store(StoreRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('create', [EntityCatalogItem::class, $entity]);

        // Gate PAKET — boolean dulu (paket tidak mencakup katalog sama
        // sekali), baru limit. Dua bentuk 403 berbeda tapi SATU-SATUNYA
        // penjawab: `FeatureResolver` (CLAUDE.md "nol nama paket").
        if (! FeatureResolver::enabled($entity, 'catalog')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup katalog produk/layanan. Tingkatkan paket untuk mengaktifkannya.',
                'catalog',
                0,
            );
        }

        $limit = FeatureResolver::limit($entity, 'catalog_max_items');
        $used = $entity->entityCatalogItems()->count();

        if ($used >= $limit) {
            throw new FeatureLimitException(
                "Paket Anda mencakup {$limit} item katalog. Hapus satu item atau tingkatkan paket untuk menambah.",
                'catalog_max_items',
                $limit,
            );
        }

        $item = $entity->entityCatalogItems()->create([
            ...$request->validated(),
            'sort_order' => (int) $entity->entityCatalogItems()->max('sort_order') + 1,
        ]);

        return (new CatalogItemResource($item))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateRequest $request, string $ulid, string $itemUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $item = $this->resolveItem($entity, $itemUlid);

        $this->authorize('update', $item);

        $item->update($request->validated());

        return (new CatalogItemResource($item->fresh('mediaFile')))->response();
    }

    public function destroy(string $ulid, string $itemUlid): Response
    {
        $entity = $this->resolveEntity($ulid);
        $item = $this->resolveItem($entity, $itemUlid);

        $this->authorize('delete', $item);

        /*
         * Gambar item ikut dihapus dari R2 (audit keamanan 2026-12-11).
         * Sebelumnya `destroy()` hanya menghapus BARIS item — bucket R2
         * melayani URL-nya publik, jadi gambar produk yang pemiliknya
         * hapus tetap bisa diunduh siapa pun yang pernah melihat
         * tautannya, selamanya. Pola ini bukan pola baru: `image()` di
         * controller yang sama sudah menghapus objek lama saat gambar
         * diganti, dan `EntityMediaController::destroy()` sudah
         * menghapus objek galeri — `destroy()` di sini yang tertinggal.
         */
        $mediaFile = $item->mediaFile;

        $item->delete();

        if ($mediaFile) {
            Storage::disk($mediaFile->disk)->delete($mediaFile->path);
            $mediaFile->delete();
        }

        return response()->noContent();
    }

    /**
     * `PUT /api/entities/{ulid}/catalog/reorder`. Payload: `{items:
     * [{item_ulid, sort_order}, ...]}`.
     *
     * Titik IDOR paling mudah lolos di endpoint reorder berbasis
     * payload id (docs/phase4-progress.md): tiap `item_ulid` WAJIB
     * milik entitas yang sama dengan `{ulid}` di route. Validasi
     * kepemilikan dulu, SEMUA baris — kalau satu saja gagal, NOL baris
     * diubah (semua-atau-tidak-ada dalam satu transaction), bukan
     * menulis sebagian lalu menolak sisanya.
     */
    public function reorder(ReorderRequest $request, string $ulid): Response
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('reorder', [EntityCatalogItem::class, $entity]);

        $rows = $request->validated('items');
        $ulids = array_column($rows, 'item_ulid');

        $owned = EntityCatalogItem::where('entity_id', $entity->id)
            ->whereIn('ulid', $ulids)
            ->pluck('id', 'ulid');

        $foreign = array_diff($ulids, $owned->keys()->all());

        if ($foreign !== []) {
            throw ValidationException::withMessages([
                'items' => ['Satu atau lebih item bukan milik entitas ini.'],
            ]);
        }

        DB::transaction(function () use ($rows, $owned): void {
            foreach ($rows as $row) {
                EntityCatalogItem::whereKey($owned[$row['item_ulid']])
                    ->update(['sort_order' => $row['sort_order']]);
            }
        });

        return response()->noContent();
    }

    /**
     * `PUT /api/entities/{ulid}/catalog/layout`: bentuk katalog di profil
     * publik. Satu-satunya penulis `entities.catalog_layout`. Tanpa gate
     * paket: ini hanya mengubah cara tampil item yang sudah boleh tampil.
     */
    public function updateLayout(UpdateLayoutRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('updateLayout', [EntityCatalogItem::class, $entity]);

        $entity->catalog_layout = $request->validated('layout');
        $entity->save();

        return response()->json(['data' => ['catalog_layout' => $entity->catalog_layout]]);
    }

    /**
     * `POST /api/entities/{ulid}/catalog/{itemUlid}/image`. Pakai
     * ULANG `ImageConversionService` + pola
     * `EntityMediaController::store()` persis — urutan: authorize →
     * (nol gate paket tambahan di sini; batas jumlah item sudah
     * ditegakkan `store()`) → konversi WebP → checksum → simpan R2 →
     * verifikasi objek ada → catat `MediaFile` → kaitkan ke item.
     */
    public function image(StoreEntityMediaRequest $request, string $ulid, string $itemUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $item = $this->resolveItem($entity, $itemUlid);

        $this->authorize('update', $item);

        $file = $request->file('file');

        try {
            $converted = $this->imageConversion->convertForSlot($file, 'catalog');
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages([
                'file' => [$e->getMessage()],
            ]);
        }

        $checksum = hash('sha256', $converted['bytes']);
        $path = 'entities/'.$entity->ulid.'/catalog/'.(string) Str::ulid().'.webp';

        Storage::disk('r2')->put($path, $converted['bytes'], [
            'ContentType' => 'image/webp',
        ]);

        // Klien yang mengaku sudah upload bisa berbohong — verifikasi
        // objeknya benar-benar ada di R2 sebelum mencatat barisnya.
        if (! Storage::disk('r2')->exists($path)) {
            Storage::disk('r2')->delete($path);

            return response()->json([
                'message' => 'Gagal menyimpan berkas ke penyimpanan. Coba lagi.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $oldMediaFile = $item->mediaFile;

        $mediaFile = MediaFile::create([
            'disk' => 'r2',
            'path' => $path,
            'mime' => 'image/webp',
            'size_bytes' => strlen($converted['bytes']),
            'width' => $converted['width'],
            'height' => $converted['height'],
            'checksum' => $checksum,
            'uploaded_by' => $request->user()->id,
        ]);

        $item->update(['media_file_id' => $mediaFile->id]);

        if ($oldMediaFile) {
            Storage::disk($oldMediaFile->disk)->delete($oldMediaFile->path);
            $oldMediaFile->delete();
        }

        $item->setRelation('mediaFile', $mediaFile);

        return (new CatalogItemResource($item))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
