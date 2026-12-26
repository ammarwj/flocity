<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PENJAWAB TUNGGAL "kategori tambahan mana yang boleh tampil". Isi pivot
 * `entity_categories`; kategori utama tetap `primary_category_id` dan tetap
 * menentukan URL profil.
 *
 * Batas paket `multi_category` menghitung SEMUA kategori termasuk yang utama,
 * jadi jatah tambahannya batas dikurangi satu. Turun paket menyembunyikan
 * kelebihannya (urut `sort_order`, `id`), barisnya tetap ada.
 *
 * Aturan yang sama ada dalam dua bentuk, `visible()` untuk satu entitas dan
 * `scopeInCategory()` untuk filter direktori yang berhalaman.
 * `EntityExtraCategoriesTest` menuntut keduanya selalu sepakat.
 */
class ExtraCategories
{
    public const FEATURE = 'multi_category';

    public static function allowance(Entity $entity): int
    {
        return max(0, FeatureResolver::limit($entity, self::FEATURE) - 1);
    }

    /**
     * Tersimpan dan masih berlaku, termasuk yang disembunyikan paket.
     *
     * @return Collection<int, Category>
     */
    public static function stored(Entity $entity): Collection
    {
        return $entity->categories
            ->where('is_active', true)
            ->where('id', '!=', $entity->primary_category_id)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * @return Collection<int, Category>
     */
    public static function visible(Entity $entity): Collection
    {
        $stored = self::stored($entity);

        // Hampir semua entitas tidak punya kategori tambahan: jangan bertanya
        // paket untuk mereka.
        return $stored->isEmpty() ? $stored : $stored->take(self::allowance($entity))->values();
    }

    /** Entitas yang tampil di kategori ini: utamanya, atau tambahannya yang masih dicakup paket. */
    public static function scopeInCategory(Builder $query, string $slug): Builder
    {
        $limit = FeatureResolver::limitSubquery(self::FEATURE, 'entities.id');

        // Peringkat dihitung dari 1, jadi `peringkat < batas` = `peringkat <= batas - 1`.
        $rank = DB::table('entity_categories as other')
            ->join('categories as other_category', 'other_category.id', '=', 'other.category_id')
            ->selectRaw('count(*)')
            ->whereColumn('other.entity_id', 'entities.id')
            ->whereColumn('other.category_id', '!=', 'entities.primary_category_id')
            ->where('other_category.is_active', true)
            ->whereRaw('(other_category.sort_order, other_category.id) <= (extra_category.sort_order, extra_category.id)');

        return $query->where(fn (Builder $q) => $q
            ->whereHas('primaryCategory', fn (Builder $primary) => $primary->where('slug', $slug))
            ->orWhereExists(fn ($extra) => $extra
                ->selectRaw('1')
                ->from('entity_categories as extra')
                ->join('categories as extra_category', 'extra_category.id', '=', 'extra.category_id')
                ->whereColumn('extra.entity_id', 'entities.id')
                ->whereColumn('extra.category_id', '!=', 'entities.primary_category_id')
                ->where('extra_category.slug', $slug)
                ->where('extra_category.is_active', true)
                ->whereRaw(
                    "({$rank->toSql()}) < ({$limit->toSql()})",
                    [...$rank->getBindings(), ...$limit->getBindings()],
                )));
    }

    /**
     * Mengganti kategori tambahan. Mengurangi pilihan boleh di paket apa pun;
     * menambah hanya selama masih dalam batas paket.
     *
     * @param  list<string>  $slugs  sudah divalidasi ada dan aktif
     * @return bool `false` kalau paket tidak mencakup pilihan ini (tidak ada yang ditulis)
     */
    public static function replace(Entity $entity, array $slugs): bool
    {
        $wanted = Category::whereIn('slug', $slugs)
            ->where('id', '!=', $entity->primary_category_id)
            ->pluck('id');
        $current = DB::table('entity_categories')->where('entity_id', $entity->id)->pluck('category_id');

        if ($wanted->diff($current)->isNotEmpty() && $wanted->count() > self::allowance($entity)) {
            return false;
        }

        // Kategori yang sedang dinonaktifkan admin tidak ada di pilihan klien,
        // jadi tidak dikirimnya bukan berarti dihapus pemilik.
        $inactive = Category::whereIn('id', $current)->where('is_active', false)->pluck('id');

        $entity->categories()->sync($wanted->merge($inactive)->all());

        return true;
    }
}
