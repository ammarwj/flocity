<?php

namespace App\Http\Resources;

use App\Models\EntityArticle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk artikel untuk PENGUNJUNG ANONIM (docs/phase4-progress.md
 * Tahap 3). TIDAK PERNAH mengembalikan: `entity_id`/`cover_media_id`
 * numerik, `created_by`, `status` mentah (dipanggil hanya untuk
 * artikel yang SUDAH `published` — lihat `PublicArticleController`,
 * jadi kolomnya tidak perlu ikut), `deleted_at`. `body` yang keluar
 * di sini SUDAH disanitasi `Purify::config('articles')` saat ditulis
 * (CLAUDE.md "Keamanan" — sanitasi di SERVER, bukan di sini maupun di
 * klien), resource ini sekadar membentuk ulang, tidak membersihkan
 * ulang.
 *
 * Class ini bentuk DAFTAR (ringkas, `excerpt` saja); bentuk SATU artikel
 * (penuh, `body` ikut) ada di `EntityArticleFullPublicResource`. Dua class,
 * bukan flag constructor: `::collection()` mengirim kunci koleksi sebagai
 * argumen kedua dan menyalakan flag di baris indeks 1 ke atas — daftar artikel yang
 * membawa `body` penuh tiap baris adalah payload yang tidak perlu
 * untuk halaman indeks.
 *
 * @mixin EntityArticle
 */
class EntityArticlePublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'slug' => $this->slug,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'cover' => $this->whenLoaded('coverMedia', fn () => $this->coverMedia ? [
                'id' => $this->coverMedia->ulid,
                'url' => Storage::disk($this->coverMedia->disk)->url($this->coverMedia->path),
            ] : null),
            'published_at' => $this->published_at,
        ];
    }
}
