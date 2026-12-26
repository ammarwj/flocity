<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Article\StoreRequest;
use App\Http\Requests\Article\UpdateRequest;
use App\Http\Requests\Entity\UpdateLayoutRequest;
use App\Http\Requests\Media\StoreEntityMediaRequest;
use App\Http\Resources\EntityArticleResource;
use App\Models\Entity;
use App\Models\EntityArticle;
use App\Models\MediaFile;
use App\Services\EntityArticlePublishingService;
use App\Services\EntityArticleSlugService;
use App\Services\ImageConversionException;
use App\Services\ImageConversionService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stevebauman\Purify\Facades\Purify;

/**
 * Artikel entitas — DASHBOARD pengelola (Phase 4 Tahap 3,
 * docs/phase4-progress.md). Gate wewenang SATU-SATUNYA:
 * `EntityArticlePolicy`, dipanggil lewat `$this->authorize()` — tidak
 * ada `if` role di sini (CLAUDE.md "Authorization lewat Policy").
 * Gate PAKET: `articles` (boolean) + `articles_max` (limit) lewat
 * `FeatureResolver`, TIDAK PERNAH nama paket.
 *
 * `status`/`published_at` TIDAK PERNAH ditulis di sini — satu-satunya
 * penulis `EntityArticlePublishingService` (§0.4). `slug` TIDAK
 * PERNAH ditulis di luar `store()` — dibuat SEKALI, tidak berubah
 * lagi (§0.4).
 *
 * `body` disanitasi `Purify::config('articles')` SEBELUM disimpan —
 * daftar-putih tag, bukan daftar-hitam (CLAUDE.md "Keamanan";
 * config/purify.php). Pemilik entitas mana pun yang mendaftar sendiri
 * menulis `body` ini — anggap itu input XSS terberat, bukan "sudah
 * login jadi aman".
 */
class EntityArticleController extends Controller
{
    public function __construct(
        private readonly ImageConversionService $imageConversion,
        private readonly EntityArticleSlugService $slugService,
        private readonly EntityArticlePublishingService $publishingService,
    ) {}

    /**
     * Pola persis `EntityCatalogController::resolveEntity()` —
     * isolasi antarentitas ditegakkan Policy, bukan scope query di
     * sini.
     */
    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    private function resolveArticle(Entity $entity, string $articleUlid): EntityArticle
    {
        $article = EntityArticle::where('entity_id', $entity->id)
            ->where('ulid', $articleUlid)
            ->firstOrFail();

        // Entitas sudah di memori dan sudah diotorisasi — pasang
        // sebagai relasi supaya Policy/Resource yang membaca
        // `$article->entity` tidak memicu query kedua per artikel.
        $article->setRelation('entity', $entity);

        return $article;
    }

    /**
     * `PUT /api/entities/{ulid}/articles/layout`: bentuk daftar artikel di
     * profil publik. Satu-satunya penulis `entities.article_layout`. Tanpa
     * gate paket: ini hanya mengubah cara tampil artikel yang sudah terbit.
     */
    public function updateLayout(UpdateLayoutRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('updateLayout', [EntityArticle::class, $entity]);

        $entity->article_layout = $request->validated('layout');
        $entity->save();

        return response()->json(['data' => ['article_layout' => $entity->article_layout]]);
    }

    public function index(string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('viewAny', [EntityArticle::class, $entity]);

        $articles = $entity->entityArticles()
            ->with('coverMedia')
            ->orderByDesc('created_at')
            ->get()
            ->each(fn (EntityArticle $article) => $article->setRelation('entity', $entity));

        return EntityArticleResource::collection($articles)->response();
    }

    public function store(StoreRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('create', [EntityArticle::class, $entity]);

        // Gate PAKET — boolean dulu (paket tidak mencakup artikel sama
        // sekali), baru limit. Dua bentuk 403 berbeda, SATU-SATUNYA
        // penjawab: FeatureResolver (CLAUDE.md "nol nama paket"). Limit
        // dihitung dari SELURUH artikel (draft + published) — persis
        // `catalog_max_items`, batas berlaku saat TAMBAH terlepas dari
        // yang mana sudah tampil ke publik.
        if (! FeatureResolver::enabled($entity, 'articles')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup artikel. Tingkatkan paket untuk mengaktifkannya.',
                'articles',
                0,
            );
        }

        $limit = FeatureResolver::limit($entity, 'articles_max');
        $used = $entity->entityArticles()->count();

        if ($used >= $limit) {
            throw new FeatureLimitException(
                "Paket Anda mencakup {$limit} artikel. Hapus satu artikel atau tingkatkan paket untuk menambah.",
                'articles_max',
                $limit,
            );
        }

        $title = $request->validated('title');

        // `slug`/`entity_id`/`created_by` TIDAK fillable (§0.4) — dan
        // `create()` SATU KALI lewat `forceFill()` (bukan create()
        // lalu forceFill() terpisah): `entity_articles.slug` adalah
        // `NOT NULL`, jadi memanggil `create()` TANPA slug dulu gagal
        // di INSERT pertama sebelum forceFill sempat berjalan. Slug
        // dibuat SEKALI, di sini, tidak pernah dari payload klien.
        $article = new EntityArticle;
        $article->forceFill([
            'entity_id' => $entity->id,
            'title' => $title,
            'excerpt' => $request->validated('excerpt'),
            'body' => Purify::config('articles')->clean($request->validated('body')),
            'slug' => $this->slugService->unique($title, $entity->id),
            'created_by' => $request->user()->id,
        ])->save();

        $article->setRelation('entity', $entity);

        return (new EntityArticleResource($article))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateRequest $request, string $ulid, string $articleUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $article = $this->resolveArticle($entity, $articleUlid);

        $this->authorize('update', $article);

        $data = $request->validated();

        if (array_key_exists('body', $data)) {
            $data['body'] = Purify::config('articles')->clean($data['body']);
        }

        // `$fillable` TIDAK menyertakan `slug`/`status`/`published_at`
        // (§0.4) — `update()` di sini TIDAK BISA menulisnya walau
        // klien mengirimnya menumpang di payload yang sama (lolos
        // sudah divalidasi UpdateRequest, yang juga tidak mengenal
        // key-key itu sama sekali).
        $article->update($data);

        return (new EntityArticleResource($article->fresh('coverMedia')->setRelation('entity', $entity)))->response();
    }

    public function destroy(string $ulid, string $articleUlid): Response
    {
        $entity = $this->resolveEntity($ulid);
        $article = $this->resolveArticle($entity, $articleUlid);

        $this->authorize('delete', $article);

        $article->delete();

        return response()->noContent();
    }

    public function publish(string $ulid, string $articleUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $article = $this->resolveArticle($entity, $articleUlid);

        $this->authorize('publish', $article);

        $this->publishingService->publish($article, request()->user());

        return (new EntityArticleResource($article->fresh('coverMedia')->setRelation('entity', $entity)))->response();
    }

    public function unpublish(string $ulid, string $articleUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $article = $this->resolveArticle($entity, $articleUlid);

        $this->authorize('unpublish', $article);

        $this->publishingService->unpublish($article, request()->user());

        return (new EntityArticleResource($article->fresh('coverMedia')->setRelation('entity', $entity)))->response();
    }

    /**
     * `POST /api/entities/{ulid}/articles/{articleUlid}/image` — cover
     * artikel. Pakai ULANG `ImageConversionService` + pola
     * `EntityCatalogController::image()` persis: konversi WebP →
     * checksum → simpan R2 → verifikasi objek ada → catat `MediaFile`
     * → kaitkan ke `cover_media_id`. Gate `update` (manage), BUKAN
     * `publish` — mengganti cover adalah mengubah konten, bukan
     * mengubah status tampil.
     */
    public function image(StoreEntityMediaRequest $request, string $ulid, string $articleUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $article = $this->resolveArticle($entity, $articleUlid);

        $this->authorize('update', $article);

        $file = $request->file('file');

        try {
            $converted = $this->imageConversion->convertForSlot($file, 'article');
        } catch (ImageConversionException $e) {
            throw ValidationException::withMessages([
                'file' => [$e->getMessage()],
            ]);
        }

        $checksum = hash('sha256', $converted['bytes']);
        $path = 'entities/'.$entity->ulid.'/articles/'.(string) Str::ulid().'.webp';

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

        $oldCover = $article->coverMedia;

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

        $article->update(['cover_media_id' => $mediaFile->id]);

        if ($oldCover) {
            Storage::disk($oldCover->disk)->delete($oldCover->path);
            $oldCover->delete();
        }

        $article->setRelation('coverMedia', $mediaFile);
        $article->setRelation('entity', $entity);

        return (new EntityArticleResource($article))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
