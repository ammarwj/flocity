<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\User;
use App\Support\ExtraCategories;
use App\Support\FeatureResolver;
use App\Support\OpeningHours;
use App\Support\PlanVisibleSlice;
use App\Support\PrioritySupport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk entitas di dashboard pengelola (docs/api-contract.md §6
 * "Dashboard entitas"). `id` yang keluar adalah `ulid`, PK auto-increment
 * TIDAK PERNAH ikut (kontrak §3).
 *
 * Flag turunan (kontrak §4) — PENJAWAB TUNGGAL untuk tiap flag adalah
 * `EntityPolicy`/`User::hasEntityPermission()` (izin) dan
 * `FeatureResolver` (batas paket, Phase 2 Tahap 2), dipanggil di sini,
 * bukan dihitung ulang. Frontend tidak pernah menulis
 * `if (role === 'owner')` atau `if (plan.slug === 'premium')`.
 * `$request->user()` WAJIB ada (resource ini hanya dipakai di balik
 * `auth:api`) — tidak ada null-check di sini sengaja, supaya pemanggilan
 * dari context publik/anon yang tidak punya user akan error keras lebih
 * dulu daripada diam-diam menganggap "tidak bisa apa-apa".
 *
 * @mixin Entity
 */
class EntityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Entity $entity */
        $entity = $this->resource;

        $plan = FeatureResolver::plan($entity);
        $galleryLimit = FeatureResolver::limit($entity, 'gallery_max_photos');
        $galleryUsed = $this->whenLoaded(
            'entityMedia',
            fn () => $this->entityMedia->where('collection', 'gallery')->count(),
            fn () => $this->entityMedia()->where('collection', 'gallery')->count()
        );

        // Phase 4 Tahap 4 (keputusan user 2026-12-11) — sama pola
        // dengan `gallery_limit`/`gallery_used` di atas: limit dari
        // `FeatureResolver` (paket), pemakaian dari hitungan baris
        // nyata. `catalog_limit`/`articles_limit` BUKAN gate "boleh
        // tulis" (itu `can_manage_catalog`/`can_manage_articles` di
        // bawah) — ini batas TAMPIL yang `PlanVisibleSlice` tegakkan
        // di sisi publik, supaya dashboard bisa menunjukkan "N dari M"
        // tanpa menyusun ulang aturan paket sendiri.
        $catalogLimit = FeatureResolver::limit($entity, 'catalog_max_items');
        $catalogUsed = $this->whenLoaded(
            'entityCatalogItems',
            fn () => $this->entityCatalogItems->count(),
            fn () => $this->entityCatalogItems()->count()
        );
        $articlesLimit = FeatureResolver::limit($entity, 'articles_max');
        $articlesUsed = $this->whenLoaded(
            'entityArticles',
            fn () => $this->entityArticles->count(),
            fn () => $this->entityArticles()->count()
        );

        // Phase 4 Tahap 5 — formulir. Sama pola katalog/artikel di atas.
        $formsLimit = FeatureResolver::limit($entity, 'custom_forms');
        $formsUsed = $this->whenLoaded(
            'entityForms',
            fn () => $this->entityForms->where('kind', EntityForm::CUSTOM)->count(),
            fn () => $this->entityForms()->where('kind', EntityForm::CUSTOM)->count()
        );

        $subscription = $entity->subscription;

        /*
         * Keanggotaan, BUKAN izin spesifik — `EntityPolicy::view()`
         * meloloskan SIAPA PUN yang login untuk entitas `published`
         * (itu memang disengaja: dashboard boleh menampilkan entitas
         * orang lain yang sudah publik). Konsekuensinya: kolom
         * KOMERSIAL di bawah tidak boleh ikut keluar lewat jalur itu.
         *
         * Paket efektif, tanggal berakhir langganan, dan batas/pemakaian
         * galeri adalah data bisnis entitas itu — pesaing yang punya
         * satu akun gratis bisa memanen ULID dari `/api/directory`
         * (anonim) lalu membaca tier dan tanggal jatuh tempo seluruh
         * entitas published. `gallery_limit` ikut digerbangi karena
         * angkanya SENDIRI yang menyebut tier sejak Phase 2 (100 =
         * Premium) — menggerbangi `plan` saja menutup nama tanpa
         * menutup fakta.
         */
        $isMember = $user->entityMembershipFor($entity) !== null;

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->whenLoaded('primaryCategory', fn () => [
                'slug' => $this->primaryCategory?->slug,
                'name' => $this->primaryCategory?->name,
                // Field tambahan 2026-12-20 (aman bagi web lama): kartu di
                // daftar entitas dashboard memakai tint kategori sebagai
                // pengganti cover — sama dengan `CategorySummary` di web.
                'tint' => $this->primaryCategory?->tint,
            ]),
            'short_description' => $this->short_description,
            'status' => $this->status,
            'is_published' => $this->status === 'published',
            'published_at' => $this->published_at,
            'verification_status' => $this->entityVerification?->status ?? 'unverified',

            // Flag turunan — klien tidak menyusun ulang aturan server
            // (CLAUDE.md "UI & design system"; kontrak §4).
            'can_edit' => $user->hasEntityPermission($this->resource, 'entity.profile.manage'),
            'can_publish' => $this->status !== 'suspended'
                && $user->hasEntityPermission($this->resource, 'entity.publish'),
            'can_upload_photo' => $user->hasEntityPermission($this->resource, 'entity.gallery.manage')
                && $galleryUsed < $galleryLimit,
            'can_manage_members' => $user->hasEntityPermission($this->resource, 'entity.members.manage'),

            /*
             * Phase 4 Tahap 4 (B) — menutup gate optimis di frontend
             * (tombol tampil lalu hilang pas 403, melanggar invarian
             * "klien tidak menyusun ulang aturan server"). Satu-satunya
             * penjawab: `User::hasEntityPermission()` → `PermissionResolver`
             * (deny > grant > role), BUKAN nama role — anggota ber-role
             * identik bisa berbeda hasil kalau salah satu diberi/dicabut
             * izin per-anggota.
             */
            'can_manage_catalog' => $user->hasEntityPermission($this->resource, 'entity.catalog.manage'),
            'can_manage_articles' => $user->hasEntityPermission($this->resource, 'entity.articles.manage'),

            /*
             * Phase 4 Tahap 5. TIGA wewenang formulir, tiga flag — bukan
             * satu "can_manage_forms": merancang, membaca kiriman, dan
             * menghapus kiriman adalah tiga gerbang berbeda. Yang
             * terakhir HAK OWNER (kepemilikan), bukan izin per-anggota
             * (§0.0f) — operator berizin apa pun tetap false.
             */
            'can_manage_forms' => $user->hasEntityPermission($this->resource, 'entity.forms.manage'),
            'can_view_form_submissions' => $user->hasEntityPermission($this->resource, 'entity.forms.submissions.view'),
            'can_delete_form_submissions' => $user->entityMembershipFor($this->resource)?->isRole('owner') ?? false,

            /*
             * Phase 4 Tahap 6. Satu-satunya penjawab menu "Statistik":
             * izin DAN paket mencakup `basic_analytics`. `breakdown` =
             * `advanced_analytics`. Klien tidak menyusun ulang aturan ini.
             */
            'can_view_analytics' => $user->hasEntityPermission($this->resource, 'entity.analytics.view')
                && FeatureResolver::enabled($this->resource, 'basic_analytics'),
            'can_view_analytics_breakdown' => $user->hasEntityPermission($this->resource, 'entity.analytics.view')
                && FeatureResolver::enabled($this->resource, 'advanced_analytics'),
            'analytics_history_days' => $isMember ? FeatureResolver::limit($this->resource, 'analytics_history_days') : 0,

            'gallery_limit' => $isMember ? $galleryLimit : 0,
            'gallery_used' => $isMember ? $galleryUsed : 0,
            'catalog_layout' => $this->catalog_layout,
            'article_layout' => $this->article_layout,
            'catalog_limit' => $isMember ? $catalogLimit : 0,
            'catalog_used' => $isMember ? $catalogUsed : 0,
            'articles_limit' => $isMember ? $articlesLimit : 0,
            'articles_used' => $isMember ? $articlesUsed : 0,
            'forms_limit' => $isMember ? $formsLimit : 0,
            'has_contact_form' => $isMember && FeatureResolver::enabled($entity, 'contact_form'),
            'forms_used' => $isMember ? $formsUsed : 0,
            'form_fields_limit' => $isMember ? FeatureResolver::limit($entity, 'form_fields_max') : 0,

            // Paket efektif — FeatureResolver::plan(), bukan baca
            // langsung `subscription.plan` (entitas tanpa baris
            // subscriptions tetap punya paket: default). `null` untuk
            // non-anggota: KEY-nya tetap ada supaya web yang sudah
            // ter-deploy tidak pecah (dua deploy, bukan satu —
            // CLAUDE.md), nilainya yang ditahan.
            'plan' => $isMember ? [
                'slug' => $plan->slug,
                'name' => $plan->name,
            ] : null,
            'subscription_active' => $isMember ? $subscription !== null : false,
            'subscription_ends_at' => $isMember ? $subscription?->ends_at : null,

            /*
             * Media tersimpan (field BARU 2026-12-20). Sebelumnya dashboard
             * tidak punya cara membaca galeri/logo/cover yang sudah
             * diunggah — halaman kosong tiap reload walau fotonya ada di
             * R2, dan pemilik mengunggah ulang sampai kuotanya habis.
             *
             * HANYA anggota: galeri di sini memuat foto yang DISEMBUNYIKAN
             * dari profil publik sesudah downgrade — memperlihatkannya ke
             * akun login mana pun (jalur `EntityPolicy::view()` untuk
             * entitas published) membocorkan apa yang paket entitas itu
             * sembunyikan. Hanya dikirim kalau `entityMedia` di-load
             * (`EntityController::show`), supaya daftar entitas tidak
             * menarik seluruh galeri.
             *
             * `is_public` dijawab `PlanVisibleSlice` — penjawab yang SAMA
             * dengan profil publik, bukan dihitung ulang di sini.
             */
            'logo' => $this->when($isMember && $this->relationLoaded('entityMedia'), fn () => $this->latestMedia('logo', $request)),
            'cover' => $this->when($isMember && $this->relationLoaded('entityMedia'), fn () => $this->latestMedia('cover', $request)),
            'gallery' => $this->when($isMember && $this->relationLoaded('entityMedia'), fn () => $this->galleryItems($request)),
            'can_manage_media' => $user->hasEntityPermission($this->resource, 'entity.gallery.manage'),
            // Paket mencakup cover khusus. Flag ini yang membuat dashboard
            // proaktif (bukan menunggu 403) — gate sungguhannya tetap di
            // `EntityMediaController::store()`.
            'can_upload_cover' => $user->hasEntityPermission($this->resource, 'entity.gallery.manage')
                && FeatureResolver::enabled($this->resource, 'custom_cover'),
            // Isi tersimpan, termasuk yang sedang disembunyikan paket: hanya anggota.
            'operating_hours' => $this->when(
                $isMember && $this->relationLoaded('entityDetail'),
                fn () => $this->entityDetail?->operating_hours,
            ),
            // Zona jam buka menurut provinsi entitas; null = lokasi belum diisi.
            'timezone_label' => $this->when(
                $isMember && $this->relationLoaded('entityDetail'),
                fn () => OpeningHours::zone($this->entityLocation?->province?->code)['label'] ?? null,
            ),
            'full_description' => $this->when(
                $isMember && $this->relationLoaded('entityDetail'),
                fn () => $this->entityDetail?->description_long,
            ),
            'can_set_full_description' => $user->hasEntityPermission($this->resource, 'entity.profile.manage')
                && FeatureResolver::enabled($this->resource, 'full_description'),
            'custom_cta' => $this->when(
                $isMember && $this->relationLoaded('entityDetail'),
                fn () => $this->entityDetail?->custom_cta,
            ),
            'can_set_custom_cta' => $user->hasEntityPermission($this->resource, 'entity.profile.manage')
                && FeatureResolver::enabled($this->resource, 'custom_cta'),

            'promo' => $this->when(
                $isMember && $this->relationLoaded('entityPromo'),
                fn () => $this->entityPromo ? new EntityPromoResource($this->entityPromo) : null,
            ),
            'can_set_promo' => $user->hasEntityPermission($this->resource, 'entity.profile.manage')
                && FeatureResolver::enabled($this->resource, 'promo_features'),
            // Tersimpan, termasuk yang sedang disembunyikan paket: hanya anggota.
            'extra_categories' => $this->when(
                $isMember && $this->relationLoaded('categories'),
                fn () => $this->extraCategories(),
            ),
            'extra_categories_limit' => $isMember ? ExtraCategories::allowance($entity) : 0,
            'priority_support_url' => $isMember ? PrioritySupport::urlFor($this->resource) : null,

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return list<array{slug: string, name: string, is_public: bool}>
     */
    private function extraCategories(): array
    {
        $publicIds = ExtraCategories::visible($this->resource)->pluck('id')->all();

        return ExtraCategories::stored($this->resource)
            ->map(fn ($category) => [
                'slug' => $category->slug,
                'name' => $category->name,
                'is_public' => in_array($category->id, $publicIds, true),
            ])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function latestMedia(string $collection, Request $request): ?array
    {
        $media = $this->entityMedia
            ->where('collection', $collection)
            ->sortByDesc('id')
            ->first();

        return $media ? (new MediaResource($media))->toArray($request) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function galleryItems(Request $request): array
    {
        $gallery = $this->entityMedia->where('collection', 'gallery');
        $publicIds = PlanVisibleSlice::take($gallery, $this->resource, 'gallery_max_photos')
            ->pluck('id')
            ->all();

        return $gallery
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values()
            ->map(fn ($media) => (new MediaResource($media))->toArray($request) + [
                'is_public' => in_array($media->id, $publicIds, true),
            ])
            ->all();
    }
}
