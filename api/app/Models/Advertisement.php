<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Models\Concerns\StoresDatesInUtc;
use App\Support\FeatureResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ERD §8 `advertisements`.
 *
 * `status` TIDAK di `$fillable`: satu-satunya penulisnya
 * `AdvertisementPublishingService` (`ads.publish`).
 *
 * "BOLEH TAYANG" dijawab SATU tempat: `scopeLive()`. Resource, resolver,
 * endpoint klik, dan beacon impresi semua memanggilnya; tidak ada yang
 * menghitung ulang tanggalnya sendiri.
 *
 * LABEL: `LABEL` adalah satu-satunya tempat kata "Sponsor" ditulis
 * (keputusan user 2026-12-17, PRD §5.5). Semua resource iklan —
 * publik maupun admin — menerbitkannya; tidak ada parameter request
 * yang bisa mematikannya.
 */
class Advertisement extends Model
{
    use HasFactory, HasUlid, SoftDeletes, StoresDatesInUtc;

    public const LABEL = 'Sponsor';

    public const PLACEMENTS = ['home', 'directory', 'profile'];

    /**
     * Hanya kolom konten. `status`, `advertiser_id` (diset eksplisit oleh
     * controller dari ULID tervalidasi), `media_file_id` (diset jalur
     * unggah), `target_entity_id` (diset dari ULID tervalidasi) sengaja
     * di luar `$fillable`.
     */
    protected $fillable = ['title', 'target_url', 'placement', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(Advertiser::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    public function targetEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'target_entity_id');
    }

    /** Terisi = banner buatan pemilik entitas ini; NULL = iklan admin. */
    public function ownerEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'owner_entity_id');
    }

    public function stats(): HasMany
    {
        return $this->hasMany(AdvertisementStat::class);
    }

    /**
     * PENJAWAB TUNGGAL "boleh tayang": status `active` DAN di dalam
     * jendela `starts_at <= now < ends_at` DAN punya banner DAN pengiklannya aktif DAN
     * punya tujuan yang masih hidup (URL, atau entitas yang MASIH
     * `published` — iklan yang mengarah ke 404 tidak boleh tayang).
     * Iklan kedaluwarsa berhenti tayang karena tanggal, tanpa job apa pun.
     * Banner buatan pemilik entitas juga harus masih dalam jatah paketnya.
     */
    public function scopeLive(Builder $query, ?Carbon $now = null): Builder
    {
        $now ??= now();

        return $query
            ->where('advertisements.status', 'active')
            ->where('advertisements.starts_at', '<=', $now)
            ->where('advertisements.ends_at', '>', $now)
            ->whereNotNull('advertisements.media_file_id')
            ->whereHas('advertiser', fn (Builder $q) => $q->where('is_active', true))
            ->where(function (Builder $q): void {
                $q->whereNotNull('advertisements.target_url')
                    ->orWhereHas('targetEntity', fn (Builder $e) => $e->where('status', 'published'));
            })
            ->where(fn (Builder $q) => $q
                ->whereNull('advertisements.owner_entity_id')
                ->orWhere(fn (Builder $owned) => $this->withinPlan($owned, $now)));
    }

    /**
     * Turun paket menyisakan banner yang paling lama dibuat; sisanya
     * berhenti tayang tanpa dihapus. Yang dihitung hanya yang sedang
     * berjalan, jadi banner terjadwal tidak memakan tempat.
     */
    private function withinPlan(Builder $query, Carbon $now): void
    {
        $limit = FeatureResolver::limitSubquery('sponsor_banners', 'advertisements.owner_entity_id');
        $earlier = DB::table('advertisements as earlier')
            ->selectRaw('count(*)')
            ->whereColumn('earlier.owner_entity_id', 'advertisements.owner_entity_id')
            ->whereColumn('earlier.id', '<', 'advertisements.id')
            ->whereNull('earlier.deleted_at')
            ->where('earlier.status', 'active')
            ->where('earlier.starts_at', '<=', $now)
            ->where('earlier.ends_at', '>', $now);

        $query->whereRaw(
            "({$earlier->toSql()}) < ({$limit->toSql()})",
            [...$earlier->getBindings(), ...$limit->getBindings()],
        );
    }

    /**
     * PENJAWAB TUNGGAL "boleh DIALIHKAN saat diklik" — pertanyaan yang
     * BERBEDA dari `scopeLive()` ("boleh tayang"). Dipakai endpoint klik
     * SESUDAH `live()` tidak menemukan apa pun: iklan `active` yang
     * `ends_at`-nya baru lewat (dalam `ads.click_redirect_grace_hours`),
     * supaya pengunjung yang mengklik slot basi dari halaman ISR tidak
     * membentur 404. Iklan `draft` (belum pernah disetujui) dan `paused`
     * (ditarik admin) TIDAK termasuk. Klik di sini TIDAK dihitung.
     * Render slot tidak pernah memanggil ini.
     */
    public function scopeRedirectableAfterEnd(Builder $query, ?Carbon $now = null): Builder
    {
        $now ??= now();
        $since = $now->copy()->subHours((int) config('ads.click_redirect_grace_hours'));

        return $query
            ->where('advertisements.status', 'active')
            ->where('advertisements.ends_at', '<=', $now)
            ->where('advertisements.ends_at', '>', $since)
            ->whereHas('advertiser', fn (Builder $q) => $q->where('is_active', true))
            ->where(function (Builder $q): void {
                $q->whereNotNull('advertisements.target_url')
                    ->orWhereHas('targetEntity', fn (Builder $e) => $e->where('status', 'published'));
            });
    }

    /**
     * Fase jadwal untuk dashboard admin, DITURUNKAN dari tanggal — bukan
     * kolom. Bukan jawaban "boleh tayang" (itu `scopeLive`).
     */
    public function schedulePhase(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $now->lt($this->starts_at) => 'scheduled',
            $now->gte($this->ends_at) => 'ended',
            default => 'running',
        };
    }
}
