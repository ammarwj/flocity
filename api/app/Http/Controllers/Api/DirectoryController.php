<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntityPublicResource;
use App\Http\Resources\SponsoredEntityResource;
use App\Models\Entity;
use App\Models\EntitySlug;
use App\Support\ExtraCategories;
use App\Support\FeatureResolver;
use App\Support\QueryParam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Direktori & profil publik (docs/api-contract.md §6 "Publik";
 * §7 "Search"). TANPA token — tidak pernah dipasang di balik
 * `auth:api` (PRD §19 poin 3–4, CLAUDE.md "guard global yang dipasang
 * sembarangan akan mengunci direktori"). `PublicRouteNoGuardTest` dan
 * `PublicDirectoryAnonymousTest` yang sudah ada menjaga ini — jangan
 * pindahkan route method ini ke grup `auth:api`.
 *
 * Satu-satunya penjawab "entitas apa yang layak tampil ke pengunjung
 * anonim": `Entity::scopePublished()`. TIDAK PERNAH memakai
 * `Entity::accessibleBy()` di sini — itu scope keanggotaan untuk
 * dashboard, mencampurnya berarti draft orang lain ikut tampil ke
 * publik (kebalikan dari yang diinginkan) atau sebaliknya.
 */
class DirectoryController extends Controller
{
    /** Hanya untuk menu dan sitemap: isi halamannya (`body`) tidak ikut dibaca. */
    private const PAGE_MENU = 'entityPages:id,entity_id,slug,title,sort_order';

    /**
     * GET /api/directory — `?q=`, `?category=`, `?province=`,
     * `?regency=`, `?page=`, `?per_page=` (kontrak §6). `q` lewat
     * `Entity::scopeMatching()` (FTS + trigram, kontrak §7); filter
     * kategori/wilayah dengan `where` biasa karena itu kesamaan, bukan
     * pencarian teks.
     *
     * Urutan `published()` dipanggil LEBIH DULU, baru `matching()` —
     * urutan pemanggilan scope tidak mengubah SQL akhir (keduanya
     * `WHERE` yang di-AND), tapi ditulis begini supaya pembaca kode
     * melihat gerbang publikasi sebagai yang pertama, sejalan dengan
     * peringatan kontrak §7 "query yang lupa published() membocorkan
     * draft".
     */
    public function index(Request $request)
    {
        $query = Entity::published()->with(['primaryCategory', 'categories', 'entityVerification', 'entityMedia.mediaFile', 'entityCatalogItems.mediaFile', self::PAGE_MENU]);

        if ($q = QueryParam::string($request, 'q')) {
            $query->matching($q);
        }

        if ($category = QueryParam::string($request, 'category')) {
            ExtraCategories::scopeInCategory($query, $category);
        }

        $this->inRegion($query, $request);

        $entities = $query->orderByDesc('published_at')->orderByDesc('id')->paginate(QueryParam::perPage($request));

        return EntityPublicResource::collection($entities)->response();
    }

    /**
     * GET /api/directory/featured?category=, `province`, `regency`: "Pilihan di
     * kategori ini", entitas yang paketnya mencakup `category_priority`.
     *
     * Endpoint TERPISAH dari `index()`: urutan direktori dan pencarian tidak
     * pernah dipengaruhi paket (keputusan user 2026-12-17). Tanpa kategori
     * jawabannya kosong. Kalau yang berhak lebih banyak dari tempatnya,
     * urutannya diacak ulang tiap jam, bukan yang terbaru yang selalu menang.
     */
    public function featured(Request $request)
    {
        $category = QueryParam::string($request, 'category');

        if (! $category) {
            return SponsoredEntityResource::collection([])->response();
        }

        $query = Entity::published()->with(['primaryCategory', 'categories', 'entityVerification', 'entityMedia.mediaFile']);
        ExtraCategories::scopeInCategory($query, $category);
        $this->inRegion($query, $request);

        $enabled = FeatureResolver::enabledSubquery('category_priority', 'entities.id');

        $entities = $query
            ->whereRaw("coalesce(({$enabled->toSql()}), false)", $enabled->getBindings())
            ->orderByRaw('md5(entities.ulid || ?)', [now()->format('YmdH')])
            ->limit((int) config('directory.featured_per_category'))
            ->get();

        return SponsoredEntityResource::collection($entities)->response();
    }

    private function inRegion(Builder $query, Request $request): void
    {
        $province = QueryParam::string($request, 'province');
        $regency = QueryParam::string($request, 'regency');

        if ($province || $regency) {
            $query->whereHas('entityLocation', function ($q) use ($province, $regency): void {
                if ($province) {
                    $q->whereHas('province', fn ($p) => $p->where('code', $province));
                }
                if ($regency) {
                    $q->whereHas('regency', fn ($r) => $r->where('code', $regency));
                }
            });
        }
    }

    /**
     * GET /api/entities/{slug}/public — 404 kalau belum dipublikasikan
     * (kontrak §2 "di konteks publik... harus 404, bukan 403": 403
     * membocorkan bahwa slug itu terpakai ke orang luar).
     *
     * `{slug}` di sini SENGAJA tidak lewat route-model-binding implisit
     * `Entity $entity` — binding model itu (lihat
     * `Entity::resolveRouteBindingQuery()`) menerima slug ATAU ulid dan
     * tidak menyaring status, sedangkan endpoint publik HARUS menolak
     * entitas non-published dengan 404 walau ulid/slug-nya valid.
     * Resolusi manual + `published()` di query yang sama memastikan
     * draft tidak pernah "ketemu lalu ditolak", tapi "tidak pernah
     * ketemu" — konsisten dengan prinsip 404 kontrak §2.
     */
    public function show(Request $request, string $slug)
    {
        $entity = Entity::published()
            ->where('slug', $slug)
            ->with(['primaryCategory', 'categories', 'entityVerification', 'entityLocation.province', 'entityLocation.regency', 'entityLocation.district', 'entityLocation.village', 'entityLinks', 'entityMedia.mediaFile', 'entityCatalogItems.mediaFile', 'entityForms', 'entityDetail', 'entityPromo.mediaFile', self::PAGE_MENU])
            ->first();

        if ($entity) {
            return new EntityPublicResource($entity);
        }

        /*
         * CLAUDE.md invarian "slug profil stabil; slug lama tetap
         * hidup" (PRD §6.9, §14) — QR Code yang sudah dicetak membawa
         * slug LAMA selamanya. Slug tidak ketemu langsung di
         * `entities` tidak berarti 404: cek `entity_slugs` dulu, dan
         * kalau entitasnya masih published, respons 301 ke slug
         * TERKINI. Ini satu-satunya tempat redirect ini terjadi —
         * jangan duplikasi logikanya di controller lain.
         */
        $archived = EntitySlug::where('slug', $slug)->with('entity')->first();

        if ($archived?->entity && $archived->entity->status === 'published') {
            return redirect()->to('/api/entities/'.$archived->entity->slug.'/public', 301);
        }

        abort(404, 'Profil tidak ditemukan atau belum dipublikasikan.');
    }
}
