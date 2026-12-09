<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * ERD §5 `plans`. Admin mengelola paket, harga, fitur lewat dashboard
 * (Tahap 3) — kode membaca `is_default`, tidak pernah `slug`/`name`
 * (CLAUDE.md invarian "tidak ada nama paket di dalam kode").
 *
 * Route binding publik via `ulid`, bukan PK auto-increment —
 * `HasUlid` mengisi kolomnya sendiri saat dibuat.
 */
class Plan extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'ulid',
        'slug',
        'name',
        'description',
        'price_monthly',
        'price_yearly',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'integer',
            'price_yearly' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'plan_features')
            ->withPivot(['value', 'enabled']);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Nominal paket ini untuk satu `billing_period` ('monthly'/'yearly').
     * SATU-SATUNYA tempat yang memutuskan kolom harga mana yang dipakai
     * untuk perbandingan "lebih mahal" (docs/phase2-progress.md Tahap 6
     * KEPUTUSAN MENGIKAT) — dipanggil dari `SubscriptionChangeService`
     * (gerbang 1, saat `POST .../downgrade`) DAN `ExpireSubscriptions`
     * (gerbang 2, saat jadwal diterapkan), supaya kedua gerbang
     * membandingkan angka dengan cara yang SAMA persis, bukan dua
     * pembaca satu aturan yang diam-diam berbeda.
     *
     * `price_yearly` nullable di skema — paket berbayar yang belum
     * diisi harga tahunannya dibaca sebagai `0`, bukan `null`, supaya
     * perbandingan numerik tidak pernah gagal diam-diam.
     */
    public function priceFor(string $billingPeriod): int
    {
        return (int) ($billingPeriod === 'yearly' ? $this->price_yearly : $this->price_monthly);
    }
}
