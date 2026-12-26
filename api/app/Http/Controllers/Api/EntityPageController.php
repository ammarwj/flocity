<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\SavePageRequest;
use App\Http\Resources\EntityPageResource;
use App\Models\Entity;
use App\Models\EntityPage;
use App\Models\EntitySlug;
use App\Services\EntityImageService;
use App\Support\FeatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sub halaman profil (fitur paket `subpages`). Paket ditegakkan saat SIMPAN
 * di sini dan saat TAMPIL di `EntityPage::visibleFor()`. Menghapus boleh di
 * paket apa pun.
 */
class EntityPageController extends Controller
{
    public function __construct(private readonly EntityImageService $images) {}

    /** Seluruh halaman tersimpan, termasuk yang disembunyikan paket. */
    public function index(string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);

        return EntityPageResource::collection(
            $entity->entityPages()->with('mediaFile')->orderBy('sort_order')->orderBy('id')->get()
        )->additional(['meta' => [
            'enabled' => FeatureResolver::enabled($entity, 'subpages'),
            'max' => (int) config('pages.max_per_entity'),
        ]])->response();
    }

    public function store(SavePageRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->editable($ulid);
        $this->requirePlan($entity);
        // Ditolak sebelum gambarnya dikonversi; diperiksa ulang di balik kunci.
        $this->requireRoom($entity);

        $page = new EntityPage;
        $page->entity_id = $entity->id;

        return $this->save($request, $entity, $page)->response()->setStatusCode(201);
    }

    public function update(SavePageRequest $request, string $ulid, string $pageUlid): JsonResponse
    {
        $entity = $this->editable($ulid);
        $page = $this->page($entity, $pageUlid);
        $this->requirePlan($entity);

        return $this->save($request, $entity, $page)->response();
    }

    /** `{items: [pageUlid, ...]}`: seluruh halaman, dalam urutan barunya. */
    public function reorder(Request $request, string $ulid): Response
    {
        $entity = $this->editable($ulid);
        $this->requirePlan($entity);

        $items = $request->validate([
            'items' => ['required', 'array', 'max:50'],
            'items.*' => ['required', 'string', 'distinct'],
        ])['items'];

        $owned = $entity->entityPages()->pluck('id', 'ulid');
        if ($owned->keys()->diff($items)->isNotEmpty() || count($items) !== $owned->count()) {
            throw ValidationException::withMessages(['items' => ['Daftar halaman sudah berubah. Muat ulang halaman ini.']]);
        }

        DB::transaction(function () use ($items, $owned): void {
            foreach ($items as $position => $pageUlid) {
                EntityPage::whereKey($owned[$pageUlid])->update(['sort_order' => $position]);
            }
        });

        return response()->noContent();
    }

    public function destroy(string $ulid, string $pageUlid): Response
    {
        $page = $this->page($this->editable($ulid), $pageUlid);
        $image = $page->mediaFile;

        $page->delete();
        $this->images->discard($image);

        return response()->noContent();
    }

    /**
     * GET /api/entities/{slug}/public/pages/{pageSlug}, tanpa token. 404 untuk
     * semua alasan (tidak ada, paket, entitas belum terbit).
     */
    public function showPublic(string $slug, string $pageSlug): EntityPageResource
    {
        // Slug lama tetap membuka halaman yang sama (QR dan tautan yang beredar).
        $entity = Entity::published()->where('slug', $slug)->first()
            ?? Entity::published()->find(EntitySlug::where('slug', $slug)->value('entity_id'));

        $page = $entity
            ? EntityPage::visibleFor($entity)->first(fn (EntityPage $page) => strcasecmp($page->slug, $pageSlug) === 0)
            : null;

        abort_if($page === null, 404, 'Halaman tidak ditemukan.');

        return new EntityPageResource($page->load('mediaFile'));
    }

    private function editable(string $ulid): Entity
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();
        $this->authorize('update', $entity);

        return $entity;
    }

    private function page(Entity $entity, string $pageUlid): EntityPage
    {
        return $entity->entityPages()->where('ulid', $pageUlid)->firstOrFail();
    }

    private function requirePlan(Entity $entity): void
    {
        if (! FeatureResolver::enabled($entity, 'subpages')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup sub halaman. Tingkatkan paket untuk mengaktifkannya.',
                'subpages',
                0,
            );
        }
    }

    private function requireRoom(Entity $entity): void
    {
        $max = (int) config('pages.max_per_entity');

        if ($entity->entityPages()->count() >= $max) {
            throw ValidationException::withMessages(['title' => ["Maksimal {$max} halaman. Hapus satu untuk menambah."]]);
        }
    }

    private function save(SavePageRequest $request, Entity $entity, EntityPage $page): EntityPageResource
    {
        $upload = $request->file('image');
        $image = $upload ? $this->images->store($entity, $upload, 'page', $request->user()->id) : null;

        try {
            $replaced = DB::transaction(function () use ($request, $entity, $page, $image) {
                // Batas jumlah dan slug unik dihitung dengan entitas terkunci.
                Entity::whereKey($entity->id)->lockForUpdate()->first();

                $page->fill($request->safe()->only(['title', 'body']));

                if (! $page->exists) {
                    $this->requireRoom($entity);
                    $page->slug = $this->uniqueSlug($entity, $page->title);
                    $page->sort_order = (int) $entity->entityPages()->max('sort_order') + 1;
                }

                $replaced = null;
                if ($image !== null || $request->boolean('remove_image')) {
                    $replaced = $page->mediaFile;
                    $page->media_file_id = $image?->id;
                }
                $page->save();

                return $replaced;
            });
        } catch (ValidationException $e) {
            $this->images->discard($image);

            throw $e;
        }

        $this->images->discard($replaced);

        return new EntityPageResource($page->load('mediaFile'));
    }

    private function uniqueSlug(Entity $entity, string $title): string
    {
        $base = Str::slug($title) ?: 'halaman';
        $slug = $base;

        for ($suffix = 2; $entity->entityPages()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
