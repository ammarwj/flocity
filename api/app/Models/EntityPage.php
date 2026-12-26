<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Support\FeatureResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Sub halaman profil publik. `slug` dibuat sekali dari judul pertama dan
 * tidak berubah lagi (di luar `$fillable`): tautannya sudah beredar.
 */
class EntityPage extends Model
{
    use HasUlid;

    protected $fillable = ['title', 'body'];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    /**
     * PENJAWAB TUNGGAL "sub halaman mana yang boleh dibaca publik". Menu
     * profil, isi halaman, dan sitemap memanggil ini. Turun paket
     * menyembunyikan semuanya, barisnya tetap ada.
     *
     * @return Collection<int, self>
     */
    public static function visibleFor(Entity $entity): Collection
    {
        $pages = $entity->entityPages;

        if ($pages->isEmpty() || ! FeatureResolver::enabled($entity, 'subpages')) {
            return collect();
        }

        return $pages->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->take((int) config('pages.max_per_entity'))
            ->values();
    }
}
