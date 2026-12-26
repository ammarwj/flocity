<?php

namespace App\Support;

use App\Models\Entity;
use App\Models\Plan;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PENJAWAB TUNGGAL untuk "paket efektif entitas ini, dan apa batasnya".
 * Namanya sengaja sejajar `PermissionResolver` — dua gate, dua sumbu,
 * pola yang sama (docs/phase2-progress.md §0.1).
 *
 * Menjawab PERSIS tiga pertanyaan, tidak ada yang lain:
 *   - limit(Entity, key): int   — batas numerik (`plan_features.value`)
 *   - enabled(Entity, key): bool — fitur boolean (`plan_features.enabled`)
 *   - plan(Entity): Plan         — paket efektif entitas saat ini
 *
 * Menerima `Entity`, TIDAK PERNAH `User` — langganan milik entitas,
 * bukan akun (CLAUDE.md). Signature-nya sendiri yang menegakkan ini:
 * tidak ada cara memanggil resolver ini dengan akun.
 *
 * ATURAN PAKET EFEKTIF (docs/phase2-progress.md §0.2) — dari TANGGAL,
 * bukan dari kolom `status`:
 *
 *   Paket efektif = subscriptions.plan_id KALAU baris subscriptions ada
 *   DAN now() <= ends_at + config('subscription.grace_days') hari.
 *   Selain itu: plans.is_default.
 *
 * `status` SENGAJA tidak diperiksa di sini. Grace bukan keadaan yang
 * perlu ditulis dulu oleh scheduler supaya akses berlanjut — ia
 * jendela waktu, dihitung dari tanggal. Resolver yang membaca `status`
 * saja akan membuat langganan kedaluwarsa terlihat abadi kalau
 * scheduler mati satu malam — persis bug yang aturan ini mencegah.
 *
 * `scheduled_plan_id` TIDAK dibaca di sini — itu scope Tahap 5/6.
 *
 * "Paket Free" tidak boleh jadi nama di kode (docs/phase2-progress.md
 * §0.3): resolver bertanya `plans.is_default`, tidak pernah
 * `plans.slug`/`name`.
 */
class FeatureResolver
{
    public static function limit(Entity $entity, string $featureKey): int
    {
        $value = static::plan($entity)
            ->features()
            ->where('key', $featureKey)
            ->first()
            ?->pivot
            ?->value;

        return (int) ($value ?? 0);
    }

    public static function enabled(Entity $entity, string $featureKey): bool
    {
        $feature = static::plan($entity)
            ->features()
            ->where('key', $featureKey)
            ->first();

        return (bool) ($feature?->pivot?->enabled ?? false);
    }

    public static function plan(Entity $entity): Plan
    {
        $subscription = $entity->subscription;

        if ($subscription !== null && static::withinActiveWindow($subscription->ends_at)) {
            return $subscription->plan;
        }

        $default = Plan::default()->first();

        if ($default !== null) {
            return $default;
        }

        // Tidak ada baris `plans.is_default` sama sekali — lingkungan
        // belum di-seed (PlanSeeder belum jalan). Production SELALU
        // punya satu baris default (seeder + partial unique index
        // menjaminnya); ini murni jaring pengaman supaya endpoint yang
        // TIDAK terkait paket sama sekali (lihat EntityResource, dipakai
        // di hampir setiap response dashboard) tidak ikut 404/500 hanya
        // karena `plans` kosong. Model TIDAK disimpan ke DB — relasi
        // `features()`-nya memakai `plan_id = null` dan otomatis
        // mengembalikan koleksi kosong, jadi `limit()`/`enabled()` jatuh
        // ke nilai amannya (0/false), bukan melempar exception.
        return new Plan(['is_default' => true]);
    }

    /**
     * `limit()` sebagai subquery, untuk menyaring daftar berhalaman tanpa
     * bertanya per baris. Aturan paket efektifnya WAJIB sama dengan `plan()`;
     * `EntityExtraCategoriesTest` membandingkan keduanya.
     *
     * @param  string  $entityIdColumn  kolom query luar, ditulis di kode (bukan masukan pengguna)
     */
    public static function limitSubquery(string $featureKey, string $entityIdColumn): Builder
    {
        return static::planFeatureSubquery('value', $featureKey, $entityIdColumn);
    }

    /**
     * `enabled()` sebagai subquery, aturan dan peringatannya sama dengan
     * `limitSubquery()`. NULL (fitur tidak terpasang di paket) = tidak.
     *
     * @param  string  $entityIdColumn  kolom query luar, ditulis di kode (bukan masukan pengguna)
     */
    public static function enabledSubquery(string $featureKey, string $entityIdColumn): Builder
    {
        return static::planFeatureSubquery('enabled', $featureKey, $entityIdColumn);
    }

    private static function planFeatureSubquery(string $column, string $featureKey, string $entityIdColumn): Builder
    {
        $graceDays = (int) config('subscription.grace_days', 3);

        return DB::table('plan_features as limit_pivot')
            ->join('features as limit_feature', 'limit_feature.id', '=', 'limit_pivot.feature_id')
            ->select("limit_pivot.{$column}")
            ->where('limit_feature.key', $featureKey)
            ->whereRaw(
                "limit_pivot.plan_id = coalesce(
                    (select plan_id from subscriptions where entity_id = {$entityIdColumn} and ends_at >= ?),
                    (select id from plans where is_default limit 1)
                )",
                [now()->subDays($graceDays)],
            );
    }

    private static function withinActiveWindow(CarbonInterface $endsAt): bool
    {
        $graceDays = (int) config('subscription.grace_days', 3);

        $windowEnd = Carbon::instance($endsAt)->addDays($graceDays);

        return now()->lessThanOrEqualTo($windowEnd);
    }
}
