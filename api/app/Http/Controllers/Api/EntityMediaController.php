<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Media\ReorderEntityMediaRequest;
use App\Http\Requests\Media\StoreEntityMediaRequest;
use App\Http\Requests\Media\UpdateEntityMediaRequest;
use App\Http\Resources\MediaResource;
use App\Models\Entity;
use App\Models\EntityMedia;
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
 * Galeri/logo/cover entitas (ERD §3 `entity_media`). Gate wewenang
 * SATU-SATUNYA: `EntityMediaPolicy` (`entity.gallery.manage`), dipanggil
 * lewat `$this->authorize()` — tidak ada `if` role di sini
 * (CLAUDE.md "Authorization lewat Policy").
 *
 * Urutan otorisasi per permintaan tugas: (1) keanggotaan entitas —
 * dijawab `EntityMediaPolicy::viewAny()`/implisit lewat route binding
 * ulid (akun yang BUKAN anggota tidak pernah lolos ke titik ini kalau
 * `{ulid}` bukan entitas yang dia punya akses — lihat catatan di
 * `resolveEntity()`), (2) izin `entity.gallery.manage` — dijawab
 * `EntityMediaPolicy::create()`/`delete()`. Gagal di salah satu = 403,
 * bukan 404, karena ini konteks dashboard (api-contract.md §403 vs
 * 404).
 */
class EntityMediaController extends Controller
{
    public function __construct(
        private readonly ImageConversionService $imageConversion,
    ) {}

    /**
     * Resolve entitas dari `{ulid}` TANPA menyaring keanggotaan di
     * level query (beda dari `Entity::accessibleBy()`) — isolasi
     * antarentitas di sini ditegakkan oleh Policy
     * (`EntityMediaPolicy::create`/`delete`, yang memanggil
     * `hasEntityPermission()` dan mengembalikan false kalau pemanggil
     * bukan anggota sama sekali), bukan oleh scope query. Ini sengaja
     * memakai jalur yang sama dengan `EntityController` yang sudah ada
     * (route model binding by `slug`/`ulid`) supaya 403-nya konsisten
     * dengan `EntityIsolationTest`.
     */
    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    public function store(StoreEntityMediaRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('create', [EntityMedia::class, $entity]);

        $collection = $request->validated('collection', 'gallery');

        // Gate PAKET — SEBELUM konversi gambar (urutan penting: jangan
        // konversi 9MB lalu menolaknya). Hanya `collection = gallery`
        // yang dibatasi `gallery_max_photos`; logo/cover bukan bagian
        // galeri (docs/phase2-progress.md §0.1, Tahap 2). Ini 403 +
        // `feature` + `limit` (§0.4) — BEDA bentuk dari 403 izin polos
        // di atas, yang tidak pernah menyebut `feature`.
        if ($collection === 'gallery') {
            $limit = FeatureResolver::limit($entity, 'gallery_max_photos');
            $used = $entity->entityMedia()->where('collection', 'gallery')->count();

            if ($used >= $limit) {
                throw new FeatureLimitException(
                    "Paket Anda mencakup {$limit} foto. Hapus satu foto atau tingkatkan paket untuk menambah.",
                    'gallery_max_photos',
                    $limit,
                );
            }
        }

        /*
         * Gate PAKET `custom_cover` (Phase 4 Tahap 4,
         * docs/phase4-progress.md "Tahap 4 — Galeri lanjutan"). Boolean
         * TUNGGAL, bukan limit — sama bentuk 403 dengan gate `catalog`
         * di `EntityCatalogController::store()`: SEBELUM konversi
         * gambar, BUKAN nama paket (`FeatureResolver::enabled()`).
         * `gallery_max_photos` TIDAK ikut membatasi cover — cover bukan
         * bagian hitungan galeri.
         */
        if ($collection === 'cover' && ! FeatureResolver::enabled($entity, 'custom_cover')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup cover profil khusus. Tingkatkan paket untuk mengaktifkannya.',
                'custom_cover',
                0,
            );
        }

        $file = $request->file('file');

        try {
            $converted = $this->imageConversion->convertForSlot($file, $collection);
        } catch (ImageConversionException $e) {
            // Byte lolos validasi `mimes:` (ekstensi terdeteksi benar)
            // tapi ternyata tidak bisa didekode sebagai gambar raster
            // yang didukung driver GD — tetap kesalahan INPUT, 422.
            throw ValidationException::withMessages([
                'file' => [$e->getMessage()],
            ]);
        }

        $checksum = hash('sha256', $converted['bytes']);
        $path = 'entities/'.$entity->ulid.'/gallery/'.(string) Str::ulid().'.webp';

        // Hanya hasil KONVERSI yang disimpan — berkas asli dari klien
        // tidak pernah ditulis ke disk mana pun, di sini maupun
        // sebelumnya (seluruh pemrosesan di atas murni in-memory).
        Storage::disk('r2')->put($path, $converted['bytes'], [
            'ContentType' => 'image/webp',
        ]);

        // Klien yang mengaku sudah upload bisa berbohong — verifikasi
        // objeknya benar-benar ada di R2 sebelum mencatat barisnya
        // (CLAUDE.md "Upload & storage").
        if (! Storage::disk('r2')->exists($path)) {
            Storage::disk('r2')->delete($path);

            return response()->json([
                'message' => 'Gagal menyimpan berkas ke penyimpanan. Coba lagi.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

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

        $entityMedia = EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => $mediaFile->id,
            'collection' => $request->validated('collection', 'gallery'),
            'caption' => $request->validated('caption'),
            'sort_order' => (int) $entity->entityMedia()->max('sort_order') + 1,
        ]);

        $entityMedia->setRelation('mediaFile', $mediaFile);

        // Logo & cover itu SATU per entitas: unggahan baru adalah
        // penggantian yang diminta pemiliknya, jadi yang lama dibuang —
        // baris, berkas, dan objek R2-nya. Ini BUKAN jalur downgrade
        // (downgrade tidak pernah menghapus, `PlanVisibleSlice`); galeri
        // tidak pernah melewati blok ini.
        if (in_array($entityMedia->collection, ['logo', 'cover'], true)) {
            $this->removeOlder($entity, $entityMedia);
        }

        return (new MediaResource($entityMedia))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    private function removeOlder(Entity $entity, EntityMedia $keep): void
    {
        $older = EntityMedia::with('mediaFile')
            ->where('entity_id', $entity->id)
            ->where('collection', $keep->collection)
            ->whereKeyNot($keep->getKey())
            ->get();

        foreach ($older as $media) {
            $file = $media->mediaFile;
            $media->delete();

            if ($file !== null) {
                $file->delete();
                Storage::disk($file->disk)->delete($file->path);
            }
        }
    }

    public function destroy(string $ulid, string $mediaUlid): Response
    {
        $entity = $this->resolveEntity($ulid);

        $mediaFile = MediaFile::where('ulid', $mediaUlid)->firstOrFail();

        $entityMedia = EntityMedia::where('entity_id', $entity->id)
            ->where('media_file_id', $mediaFile->id)
            ->firstOrFail();

        $this->authorize('delete', $entityMedia);

        $path = $mediaFile->path;
        $disk = $mediaFile->disk;

        $entityMedia->delete();
        $mediaFile->delete();

        Storage::disk($disk)->delete($path);

        return response()->noContent();
    }

    /**
     * `PUT /api/entities/{ulid}/media/{mediaUlid}`. Hanya mengubah
     * `caption` — ganti berkas lewat upload baru, ganti urutan lewat
     * `reorder()`. Gate wewenang sama dengan `destroy()`:
     * `EntityMediaPolicy::update()` (`entity.gallery.manage`).
     */
    public function update(UpdateEntityMediaRequest $request, string $ulid, string $mediaUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $mediaFile = MediaFile::where('ulid', $mediaUlid)->firstOrFail();

        $entityMedia = EntityMedia::where('entity_id', $entity->id)
            ->where('media_file_id', $mediaFile->id)
            ->firstOrFail();

        $this->authorize('update', $entityMedia);

        $entityMedia->update($request->validated());

        $entityMedia->setRelation('mediaFile', $mediaFile);

        return (new MediaResource($entityMedia))->response();
    }

    /**
     * `PUT /api/entities/{ulid}/media/reorder`. Payload: `{items:
     * [{media_ulid, sort_order}, ...]}`. `media_ulid` adalah
     * `media_files.ulid` (sama identifier dengan `destroy()`), BUKAN
     * `entity_media.id` numerik.
     *
     * Titik IDOR paling mudah lolos di endpoint berbasis payload id
     * (persis `EntityCatalogController::reorder()`,
     * docs/phase4-progress.md Tahap 4): tiap `media_ulid` WAJIB
     * melekat ke baris `entity_media` milik entitas yang sama dengan
     * `{ulid}` di route. Validasi kepemilikan dulu, SEMUA baris —
     * kalau satu saja gagal, NOL baris diubah (semua-atau-tidak-ada
     * dalam satu transaction).
     *
     * Urutan yang disimpan di sini adalah urutan yang `PlanVisibleSlice`
     * pakai untuk memotong galeri publik (docs/phase4-progress.md §0.2,
     * "Tahap 4") — mengubah urutan TIDAK PERNAH menghapus baris apa
     * pun, nol `DELETE` di jalur ini.
     */
    public function reorder(ReorderEntityMediaRequest $request, string $ulid): Response
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('reorder', [EntityMedia::class, $entity]);

        $rows = $request->validated('items');
        $mediaUlids = array_column($rows, 'media_ulid');

        $owned = EntityMedia::query()
            ->join('media_files', 'media_files.id', '=', 'entity_media.media_file_id')
            ->where('entity_media.entity_id', $entity->id)
            ->whereIn('media_files.ulid', $mediaUlids)
            ->pluck('entity_media.id', 'media_files.ulid');

        $foreign = array_diff($mediaUlids, $owned->keys()->all());

        if ($foreign !== []) {
            throw ValidationException::withMessages([
                'items' => ['Satu atau lebih foto bukan milik entitas ini.'],
            ]);
        }

        DB::transaction(function () use ($rows, $owned): void {
            foreach ($rows as $row) {
                EntityMedia::whereKey($owned[$row['media_ulid']])
                    ->update(['sort_order' => $row['sort_order']]);
            }
        });

        return response()->noContent();
    }
}
