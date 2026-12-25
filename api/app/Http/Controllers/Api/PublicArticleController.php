<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntityArticleFullPublicResource;
use App\Http\Resources\EntityArticlePublicResource;
use App\Models\Entity;
use App\Models\EntityArticle;
use App\Models\EntitySlug;
use App\Support\PlanVisibleSlice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Artikel — PUBLIK, tanpa token (Phase 4 Tahap 3,
 * docs/phase4-progress.md). Sengaja TERPISAH dari
 * `EntityArticleController` (dashboard) — dua Resource, dua
 * controller, bukan satu dengan `if` (pelajaran kebocoran data publik
 * Phase 1/3: satu bentuk yang melayani dua konteks lambat laun
 * kebocoran satu arah).
 *
 * **Artikel TIDAK PERNAH masuk pencarian internal** (keputusan user
 * 2026-12-10, §0.0e) — controller ini TIDAK menyentuh
 * `Entity::scopeMatching()`/`DirectoryController` sama sekali, dan
 * TIDAK ADA endpoint pencarian kedua di sini. Pencarian Flocity tetap
 * hanya entitas.
 */
class PublicArticleController extends Controller
{
    public const SITEMAP_ENTITIES_PER_PAGE = 100;

    /**
     * Resolusi entitas publik dari slug, DENGAN fallback slug
     * arsip + redirect 301 — pola persis `DirectoryController::show()`
     * (CLAUDE.md "slug profil stabil; slug lama tetap hidup"). Artikel
     * bersarang di bawah slug entitas, jadi slug entitas yang berubah
     * wajib tetap membuka artikel yang sama lewat redirect, bukan 404.
     *
     * @return Entity|RedirectResponse
     */
    private function resolveEntityOrRedirect(string $slug, string $redirectToSuffix)
    {
        $entity = Entity::published()->where('slug', $slug)->first();

        if ($entity) {
            return $entity;
        }

        $archived = EntitySlug::where('slug', $slug)->with('entity')->first();

        if ($archived?->entity && $archived->entity->status === 'published') {
            return redirect()->to('/api/entities/'.$archived->entity->slug.'/public'.$redirectToSuffix, 301);
        }

        abort(404, 'Profil tidak ditemukan atau belum dipublikasikan.');
    }

    /**
     * PENJAWAB TUNGGAL "artikel mana dari entitas ini yang boleh dibaca
     * anonim": terbit, dan di dalam batas paket. Daftar, detail, dan
     * sitemap memanggil ini, jadi sitemap tidak bisa memuat tautan yang
     * detailnya 404.
     */
    private function visibleArticles(Entity $entity): Collection
    {
        return PlanVisibleSlice::take(
            $entity->entityArticles()->published(),
            $entity,
            'articles_max',
            ['published_at' => 'desc', 'id' => 'desc'],
        );
    }

    /**
     * GET /api/sitemap/articles — alamat artikel semua entitas untuk
     * `web/app/sitemap.ts`. Halamannya dihitung per ENTITAS, bukan per
     * artikel: satu permintaan per entitas melewati limiter begitu
     * entitas publik lebih dari 60, dan itu menggagalkan `bun run build`.
     *
     * Bukan pencarian artikel (§0.0e): tidak ada `?q=`, filter, judul,
     * maupun isi. Hanya bagian-bagian URL dan tanggal terbit.
     */
    public function sitemap(): JsonResponse
    {
        $entities = Entity::published()
            ->whereHas('entityArticles', fn ($query) => $query->published())
            ->with(['primaryCategory', 'subscription.plan'])
            ->orderBy('id')
            ->paginate(self::SITEMAP_ENTITIES_PER_PAGE);

        $rows = $entities->getCollection()->flatMap(
            fn (Entity $entity) => $this->visibleArticles($entity)->map(fn (EntityArticle $article) => [
                'category_slug' => $entity->primaryCategory->slug,
                'entity_slug' => $entity->slug,
                'slug' => $article->slug,
                'published_at' => $article->published_at,
            ])
        );

        return response()->json([
            'data' => $rows->values(),
            'meta' => [
                'current_page' => $entities->currentPage(),
                'last_page' => $entities->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/entities/{slug}/public/articles — hanya `published`,
     * berhalaman. Dipotong `PlanVisibleSlice` (§0.2, featureKey
     * `articles_max`) SEBELUM dipaginasi — "downgrade menyembunyikan"
     * berarti artikel di luar batas paket TIDAK PERNAH masuk universe
     * yang dipaginasi, bukan hanya disembunyikan dari halaman
     * pertama.
     */
    public function index(Request $request, string $slug)
    {
        $entity = $this->resolveEntityOrRedirect($slug, '/articles');

        if (! $entity instanceof Entity) {
            return $entity;
        }

        $visible = $this->visibleArticles($entity);

        $perPage = 10;
        $page = max(1, (int) $request->integer('page', 1));

        // `coverMedia` dimuat HANYA untuk satu halaman yang dikirim. Tanpa
        // ini `whenLoaded('coverMedia')` di resource membuang `cover` dari
        // setiap baris daftar — pratinjau artikel di profil tampil tanpa
        // gambar walau cover-nya tersimpan.
        $paginator = new LengthAwarePaginator(
            $visible->forPage($page, $perPage)->values()->load('coverMedia'),
            $visible->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return EntityArticlePublicResource::collection($paginator)->response();
    }

    /**
     * GET /api/entities/{slug}/public/articles/{articleSlug} — 404 kalau
     * `draft` (kontrak §2: 403 membocorkan bahwa slug itu terpakai,
     * sama alasan `DirectoryController::show()`).
     *
     * Artikel di luar batas `articles_max` sesudah downgrade JUGA
     * 404 lewat tautannya sendiri, bukan hanya hilang dari daftar —
     * konsisten dengan invarian "downgrade menyembunyikan dari profil
     * PUBLIK" (CLAUDE.md), yang tidak membatasi dirinya ke daftar
     * saja. Ini keputusan yang disengaja dan layak dikonfirmasi user:
     * §0.4 menulis slug artikel stabil justru supaya tautan yang
     * beredar tidak mati — kalau nanti produk ingin tautan tetap
     * hidup walau di luar batas paket (mirip profil entitas yang tetap
     * bisa dibuka lewat QR walau paketnya turun), yang diubah adalah
     * daftar `$visible` yang dibangun di bawah, bukan aturan lain.
     *
     * SATU gerbang, bukan dua (audit keamanan 2026-12-11). Versi
     * sebelumnya menyaring `->published()` di query artikel DAN
     * memeriksa `$visible->contains()` sesudahnya. Dua lapis yang
     * menutupi satu sama lain: sabotase yang MENCABUT `->published()`
     * dari query itu membuat 471 test tetap hijau, karena `$visible`
     * (yang juga hanya memuat `published`) masih menyaring draft —
     * sementara docblock ini justru mengundang orang berikutnya
     * mencabut lapis `$visible`, yaitu satu-satunya lapis yang
     * benar-benar bekerja. Pelajaran yang sama dengan
     * `PublicServicePolicy::viewAny()` di Phase 3. Sekarang
     * "artikel apa yang boleh dibaca anonim" dijawab SEKALI oleh
     * `$visible`, dan pencariannya dibatasi ke himpunan itu — jadi
     * mencabutnya memerahkan `test_draft_article_is_404_...`.
     */
    public function show(string $slug, string $articleSlug)
    {
        $entity = $this->resolveEntityOrRedirect($slug, '/articles/'.$articleSlug);

        if (! $entity instanceof Entity) {
            return $entity;
        }

        $visible = $this->visibleArticles($entity);

        // `where('slug', …)` lewat database, bukan `firstWhere()` di
        // PHP: `entity_articles.slug` adalah `CITEXT`, jadi pencocokan
        // di database tetap case-insensitive seperti slug entitas.
        $article = EntityArticle::whereIn('id', $visible->pluck('id'))
            ->where('slug', $articleSlug)
            ->with('coverMedia')
            ->first();

        if (! $article) {
            abort(404, 'Artikel tidak ditemukan atau belum diterbitkan.');
        }

        return new EntityArticleFullPublicResource($article);
    }
}
