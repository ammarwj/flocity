<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phase 4 Tahap 3 — artikel & publikasi entitas (PRD §2.1, §6.7,
 * docs/phase4-progress.md "Tahap 3").
 *
 * `status` dan `published_at` SENGAJA DI LUAR `$fillable` — pelajaran
 * Phase 3 §0.1: `PUT` dengan `status: "published"` menumpang di
 * payload adalah jalur terbit tanpa izin `entity.articles.publish`.
 * Satu-satunya penulis kedua kolom ini adalah
 * `EntityArticlePublishingService` (lihat `ArticleSinglePublisherTest`
 * — pemindai statis atas `api/app/`).
 *
 * `slug` TIDAK di `$fillable` juga — dibuat SEKALI oleh
 * `EntityArticleSlugService` saat draft pertama dibuat, dan tidak
 * pernah berubah lagi sesudahnya (§0.4). Controller tidak pernah
 * mengisinya dari payload klien.
 *
 * `entity_id`, `ulid`, `created_by` juga di luar `$fillable` — selalu
 * diisi controller dari entitas/aktor yang SUDAH diotorisasi di route,
 * tidak pernah dari payload klien (mass assignment ke entitas lain).
 *
 * NOL `search_vector` di sini dan NOL relasi/scope apa pun ke
 * `Entity::scopeMatching()` — keputusan user 2026-12-10 (§0.0e):
 * artikel TIDAK masuk pencarian internal Flo City.
 */
class EntityArticle extends Model
{
    use HasFactory, HasUlid, SoftDeletes;

    protected $fillable = [
        'title',
        'excerpt',
        'body',
        'cover_media_id',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'cover_media_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Konteks PUBLIK — persis `Entity::scopePublished()`: siapa pun
     * boleh panggil, tidak menyaring keanggotaan. Draft TIDAK PERNAH
     * lolos scope ini.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
