<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Support\TsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ERD §7 `public_services` — TIDAK punya entity_id, dikelola langsung
 * admin platform (PRD §5.6). Tidak ada keanggotaan entitas untuk
 * disaring di sini; otorisasinya murni PublicServicePolicy (admin
 * platform).
 */
class PublicService extends Model
{
    use HasFactory, HasUlid, SoftDeletes;

    /**
     * `is_published`, `last_verified_at`, `verified_by` SENGAJA tidak
     * ada di sini (docs/phase3-progress.md §0.1). Ketiganya punya
     * penulis tunggalnya sendiri — `PublicServicePublishingService`
     * untuk `is_published`, `PublicServiceVerificationService` untuk
     * `last_verified_at`+`verified_by` — supaya payload `update()` yang
     * menumpangkan salah satu kolom ini tidak pernah tertulis lewat
     * mass assignment. Jangan tambahkan kembali tanpa menghapus
     * penulis tunggalnya; itu berarti dua pembaca satu aturan.
     */
    protected $fillable = [
        'category_id', 'name', 'description', 'phone', 'alt_phones', 'website_url', 'address',
        'village_id', 'district_id', 'regency_id', 'province_id',
        'latitude', 'longitude', 'operating_hours', 'source', 'slug',
    ];

    protected function casts(): array
    {
        return [
            'alt_phones' => 'array',
            'operating_hours' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'last_verified_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PublicServiceCategory::class);
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function regency(): BelongsTo
    {
        return $this->belongsTo(Regency::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function serviceSlugs(): HasMany
    {
        return $this->hasMany(PublicServiceSlug::class);
    }

    /**
     * Konteks publik — siapapun boleh panggil, tanpa gate role apa pun
     * (PRD §5.6: layanan publik gratis & tanpa login).
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * ERD §7: `source` dan `last_verified_at` wajib terisi sebelum
     * `is_published` boleh true. Dipanggil dari service/controller
     * sebelum menulis `is_published = true`, bukan constraint database.
     */
    public function isEligibleForPublishing(): bool
    {
        return filled($this->source) && $this->last_verified_at !== null;
    }

    /**
     * `search_vector` (tsvector tersimpan+generated dari `name`,
     * `description`, `address` — migration …_add_search_vector_to_public_services_table)
     * OR trigram similarity pada `name` OR nama kategori (sama pola
     * dengan `Entity::scopeMatching()`). Sanitizer `to_tsquery` dipakai
     * BERSAMA lewat `App\Support\TsQuery` — jangan tulis sanitizer
     * kedua, itu bug `?q='` → 500 (2026-12-09) yang akan kembali.
     *
     * TIDAK memanggil `published()` sendiri — pemanggil
     * (`PublicServiceQuery`) WAJIB merangkainya. Sama jebakan dengan
     * `Entity::scopeMatching()` (docs/phase3-progress.md §0.5).
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $tsQuery = TsQuery::toTsQuery($term);

        return $query->where(function (Builder $q) use ($term, $tsQuery): void {
            if ($tsQuery !== '') {
                $q->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$tsQuery]);
            }

            $q->orWhereRaw('name % ?', [$term])
                ->orWhereHas('category', function (Builder $categoryQuery) use ($term): void {
                    $categoryQuery->where('name', 'ILIKE', "%{$term}%");
                });
        });
    }
}
