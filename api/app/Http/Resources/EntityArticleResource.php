<?php

namespace App\Http\Resources;

use App\Models\EntityArticle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk artikel untuk DASHBOARD pengelola entitas (butuh token;
 * cukup keanggotaan untuk membaca, termasuk `draft`). SENGAJA
 * terpisah dari `EntityArticlePublicResource` (CLAUDE.md "Resource/
 * serializer eksplisit... tidak pernah mengembalikan seluruh model")
 * — dua konteks tidak berbagi satu bentuk yang nanti kebocoran satu
 * arah: di sini `status`/`created_by` memang perlu tampil ke
 * pengelola, di publik tidak.
 *
 * Flag turunan `can_edit`/`can_publish` — klien TIDAK menyusun ulang
 * aturan server (CLAUDE.md), tombol "Ubah" dan "Terbitkan" di dashboard
 * dibaca dari sini, bukan dihitung ulang dari role.
 *
 * @mixin EntityArticle
 */
class EntityArticleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        /** @var EntityArticle $article */
        $article = $this->resource;

        return [
            'id' => $this->ulid,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'body' => $this->body,
            'cover' => $this->whenLoaded('coverMedia', fn () => $this->coverMedia ? [
                'id' => $this->coverMedia->ulid,
                'url' => Storage::disk($this->coverMedia->disk)->url($this->coverMedia->path),
            ] : null),
            'status' => $this->status,
            'is_published' => $this->status === 'published',
            'published_at' => $this->published_at,

            'can_edit' => $user->hasEntityPermission($article->entity, 'entity.articles.manage'),
            'can_publish' => $user->hasEntityPermission($article->entity, 'entity.articles.publish'),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
