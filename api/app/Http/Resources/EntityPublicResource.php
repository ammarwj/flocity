<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Support\FeatureResolver;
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
            'short_description' => $this->short_description,
            'is_published' => $this->status === 'published',
            'verification_status' => $this->entityVerification?->status ?? 'unverified',
            'location' => $this->whenLoaded('entityLocation', fn () => $this->entityLocation ? [
                'address' => $this->entityLocation->address,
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
             * Galeri publik dibatasi `FeatureResolver::limit($entity,
             * 'gallery_max_photos')` — "downgrade menyembunyikan, tidak
             * menghapus" (CLAUDE.md, PRD §2.2 aturan 9, §7.4 poin 5).
             * Foto di luar limit TETAP ada di `entity_media` dan di R2;
             * `->take($limit)` di sini hanya memotong KOLEKSI yang SUDAH
             * di-load (lihat eager load `entityMedia` di
             * `DirectoryController`), bukan query exclude dan BUKAN
             * penghapusan apa pun. Urutan deterministik `sort_order`
             * lalu `id` — tanpa pembanding kedua, dua foto dengan
             * `sort_order` sama (mis. keduanya 0, kondisi lama sebelum
             * `sort_order` konsisten diisi) tampil dalam urutan acak
             * tiap request.
             */
            'gallery' => $this->whenLoaded('entityMedia', fn () => $this->entityMedia
                ->where('collection', 'gallery')
                ->sortBy(['sort_order', 'id'])
                ->take(FeatureResolver::limit($this->resource, 'gallery_max_photos'))
                ->values()
                ->map(fn ($media) => [
                    'id' => $media->mediaFile?->ulid,
                    'caption' => $media->caption,
                    'url' => $media->mediaFile
                        ? Storage::disk($media->mediaFile->disk)->url($media->mediaFile->path)
                        : null,
                ])),
            'published_at' => $this->published_at,
        ];
    }
}
