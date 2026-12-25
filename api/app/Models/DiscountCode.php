<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Models\Concerns\StoresDatesInUtc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kode diskon checkout paket (keputusan user 2026-12-23). Model penyimpan
 * data saja: "boleh dipakai entitas ini?" dijawab `DiscountCodeResolver`,
 * "berapa potongannya?" dijawab `CheckoutQuoteService`.
 *
 * `plans` kosong = berlaku untuk semua paket berbayar. `billing_period`
 * NULL = kedua periode. `max_redemptions` NULL = tanpa kuota.
 */
class DiscountCode extends Model
{
    use HasUlid, StoresDatesInUtc;

    public const TYPES = ['percent', 'amount'];

    protected $fillable = [
        'code',
        'description',
        'type',
        'value',
        'billing_period',
        'max_redemptions',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_redemptions' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Bentuk baku kode: huruf besar, tanpa spasi di tepi. Dipakai saat
     * menyimpan DAN saat mencari, supaya "hemat10 " menemukan "HEMAT10".
     */
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class)->withTimestamps();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
