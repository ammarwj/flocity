<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Models\EntityPage;
use App\Models\MediaFile;
use App\Services\EntityFormService;
use App\Support\ExtraCategories;
use App\Support\FeatureResolver;
use App\Support\OpeningHours;
use App\Support\PlanVisibleSlice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk entitas untuk PENGUNJUNG ANONIM — direktori dan profil publik
 * (docs/api-contract.md §6 "Publik"). TIDAK PERNAH mengembalikan: email
 * pemilik, `created_by`, `deleted_at`, koordinat privat, `platform_role_id`
 * mentah (kontrak §5). Resource ini SENGAJA punya bentuk lebih sempit
 * dari `EntityResource` dashboard — jangan satukan keduanya, satu
 * resource untuk dua konteks (publik vs pemilik) adalah sumber
 * kebocoran kolom internal yang menunggu.
 *
 * Tidak ada flag `can_*` di sini — pengunjung anonim tidak punya
 * wewenang apa pun untuk ditanyakan.
 *
 * @mixin Entity
 */
class EntityPublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->whenLoaded('primaryCategory', fn () => [
                'slug' => $this->primaryCategory?->slug,
                'name' => $this->primaryCategory?->name,
                'tint' => $this->primaryCategory?->tint,
            ]),
            // Kategori tambahan yang dicakup paket; `category` tetap yang utama.
            'extra_categories' => $this->whenLoaded('categories', fn () => ExtraCategories::visible($this->resource)
                ->map(fn ($category) => ['slug' => $category->slug, 'name' => $category->name])),
            'short_description' => $this->short_description,
            'is_published' => $this->status === 'published',
            'verification_status' => $this->entityVerification?->status ?? 'unverified',
            'location' => $this->whenLoaded('entityLocation', fn () => $this->entityLocation ? [
                'address' => $this->entityLocation->address,
                'maps_url' => $this->entityLocation->maps_url,
                'province' => $this->entityLocation->province?->name,
                'regency' => $this->entityLocation->regency?->name,
                'district' => $this->entityLocation->district?->name,
                'village' => $this->entityLocation->village?->name,
            ] : null),
            'links' => $this->whenLoaded('entityLinks', fn () => $this->entityLinks
                ->sortBy('sort_order')
                ->map(fn ($link) => [
                    'type' => $link->type,
                    'value' => $link->value,
                    'label' => $link->label,
                ])->values()),
            /*
             * Galeri publik dibatasi lewat `PlanVisibleSlice::take()` —
             * "downgrade menyembunyikan, tidak menghapus" (CLAUDE.md,
             * PRD §2.2 aturan 9, §7.4 poin 5), dan sejak Phase 4 Tahap 1
             * ini satu-satunya pemotong koleksi publik (katalog, artikel,
             * formulir memanggil kelas yang sama — docs/phase4-progress.md
             * §0.2). Foto di luar limit TETAP ada di `entity_media` dan
             * di R2; pemotongan di sini hanya menyaring KOLEKSI yang
             * SUDAH di-load (lihat eager load `entityMedia` di
             * `DirectoryController`), bukan query exclude dan BUKAN
             * penghapusan apa pun.
             */
            'gallery' => $this->whenLoaded('entityMedia', fn () => PlanVisibleSlice::take(
                $this->entityMedia->where('collection', 'gallery'),
                $this->resource,
                'gallery_max_photos'
            )
                ->map(fn ($media) => [
                    'id' => $media->mediaFile?->ulid,
                    'caption' => $media->caption,
                    'url' => $media->mediaFile
                        ? Storage::disk($media->mediaFile->disk)->url($media->mediaFile->path)
                        : null,
                    // Field BARU (2026-12-20): dimensi supaya web bisa
                    // menyusun galeri tanpa layout melompat.
                    'width' => $media->mediaFile?->width,
                    'height' => $media->mediaFile?->height,
                ])),
            /*
             * Logo & cover (field BARU 2026-12-20 — aman bagi web
             * ter-deploy). Keduanya sudah bisa diunggah sejak Phase 1/4
             * tetapi belum pernah tampil publik.
             *
             * Cover ditegakkan saat TAMPIL juga, bukan hanya saat tambah
             * ("downgrade menyembunyikan, tidak menghapus"): entitas yang
             * turun ke paket tanpa `custom_cover` tetap menyimpan baris &
             * objek R2-nya, tetapi profil publik menerima `null`. Satu
             * penjawab: `FeatureResolver::enabled()`, bukan nama paket.
             * Unggahan terbaru yang menang bila ada beberapa.
             */
            'logo' => $this->whenLoaded('entityMedia', fn () => $this->publicImage('logo')),
            'cover' => $this->whenLoaded('entityMedia', fn () => FeatureResolver::enabled($this->resource, 'custom_cover')
                ? $this->publicImage('cover')
                : null),
            'opening_hours' => $this->whenLoaded('entityDetail', fn () => $this->openingHours()),
            // HTML yang sudah disanitasi saat disimpan; `null` kalau kosong atau
            // paketnya tidak mencakup `full_description`.
            'full_description' => $this->whenLoaded('entityDetail', fn () => FeatureResolver::enabled($this->resource, 'full_description')
                ? $this->entityDetail?->description_long
                : null),
            // Tombol khusus: `null` kalau belum diisi ATAU paketnya tidak mencakup
            // `custom_cta` (isinya tetap tersimpan, sama seperti cover).
            'cta' => $this->whenLoaded('entityDetail', fn () => FeatureResolver::enabled($this->resource, 'custom_cta')
                ? $this->entityDetail?->custom_cta
                : null),
            // Menu sub halaman; isinya di `/public/pages/{slug}`.
            'pages' => $this->whenLoaded('entityPages', fn () => EntityPage::visibleFor($this->resource)
                ->map(fn (EntityPage $page) => ['slug' => $page->slug, 'title' => $page->title])),
            'promo' => $this->whenLoaded('entityPromo', fn () => $this->publicPromo()),
            /*
             * Katalog produk & layanan (Phase 4 Tahap 2). Field BARU —
             * aman bagi web ter-deploy yang belum membacanya. Dipotong
             * lewat `PlanVisibleSlice` (penjawab tunggal, §0.2), bukan
             * `->take()` kedua di sini. `entity_id`, `media_file_id`
             * numerik, dan `created_at` SENGAJA tidak ikut — itu
             * kolom internal.
             */
            'catalog' => $this->whenLoaded('entityCatalogItems', fn () => PlanVisibleSlice::take(
                $this->entityCatalogItems,
                $this->resource,
                'catalog_max_items'
            )
                ->map(fn ($item) => [
                    'id' => $item->ulid,
                    'type' => $item->type,
                    'name' => $item->name,
                    'description' => $item->description,
                    'price' => $item->price,
                    'price_note' => $item->price_note,
                    'is_available' => $item->is_available,
                    'cta' => $item->cta,
                    'image' => $item->mediaFile
                        ? Storage::disk($item->mediaFile->disk)->url($item->mediaFile->path)
                        : null,
                ])),
            // Bentuk katalog dan artikel pilihan pengelola: `list` atau `grid`.
            'catalog_layout' => $this->catalog_layout,
            'article_layout' => $this->article_layout,
            /*
             * Formulir kustom (Phase 4 Tahap 5). Field BARU. HANYA
             * identitas formulir (slug, nama, deskripsi) — susunan field
             * dibaca lewat `GET /entities/{slug}/forms/{formSlug}`, dan
             * NOL hitungan/isi kiriman di mana pun. Pemotongan batas
             * paket + `is_active` dijawab `EntityFormService::publicSlice()`.
             */
            'forms' => $this->whenLoaded('entityForms', fn () => EntityFormService::publicSlice($this->entityForms, $this->resource)
                ->map(fn ($form) => [
                    'id' => $form->ulid,
                    'slug' => $form->slug,
                    'name' => $form->name,
                    'description' => $form->description,
                ])->values()),
            'published_at' => $this->published_at,
        ];
    }

    /**
     * @return array{url: string, width: int|null, height: int|null}|null
     */
    private function publicImage(string $collection): ?array
    {
        return $this->imageOf($this->entityMedia
            ->where('collection', $collection)
            ->sortByDesc('id')
            ->first()
            ?->mediaFile);
    }

    /**
     * Banner promo: `null` kalau belum ada, di luar tanggalnya, atau paketnya
     * tidak mencakup `promo_features` (isinya tetap tersimpan).
     *
     * @return array<string, mixed>|null
     */
    private function publicPromo(): ?array
    {
        $promo = $this->entityPromo;

        if ($promo?->phase() !== 'running' || ! FeatureResolver::enabled($this->resource, 'promo_features')) {
            return null;
        }

        return [
            'title' => $promo->title,
            'url' => $promo->url,
            'image' => $this->imageOf($promo->mediaFile),
            'ends_on' => $promo->ends_on->toDateString(),
        ];
    }

    /**
     * @return array{url: string, width: int|null, height: int|null}|null
     */
    private function imageOf(?MediaFile $file): ?array
    {
        if ($file === null) {
            return null;
        }

        return [
            'url' => Storage::disk($file->disk)->url($file->path),
            'width' => $file->width,
            'height' => $file->height,
        ];
    }

    /**
     * Jam buka setempat. `status` ("buka sekarang") dan `timezone_label`
     * null kalau provinsinya belum diisi: zonanya tidak ditebak.
     *
     * @return array<string, mixed>|null
     */
    private function openingHours(): ?array
    {
        $hours = $this->entityDetail?->operating_hours;
        if (! $hours) {
            return null;
        }

        $zone = OpeningHours::zone($this->entityLocation?->province?->code);

        return [
            'hours' => $hours,
            'timezone_label' => $zone['label'] ?? null,
            'status' => $zone ? OpeningHours::status($hours, $zone['name']) : null,
        ];
    }
}
