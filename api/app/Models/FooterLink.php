<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * `footer_links` — media sosial, kontak, dan tautan lain Flocity di footer
 * halaman publik. Dikelola admin (`footer_links.manage`), dibaca publik
 * tanpa token.
 *
 * "BOLEH TAMPIL" dijawab satu tempat: `scopePublished()` (pola `Faq`).
 */
class FooterLink extends Model
{
    use HasFactory, HasUlid;

    /** Akun media sosial: nilainya URL https ke profil. */
    public const SOCIAL_TYPES = ['instagram', 'facebook', 'tiktok', 'youtube', 'x', 'threads'];

    /** Nomor: disimpan seperti diketik admin, web yang membentuk `tel:` / `wa.me`. */
    public const NUMBER_TYPES = ['whatsapp', 'phone'];

    /**
     * Semua jenis yang sah, persis CHECK `footer_links_type_check`.
     * `address` teks biasa tanpa tautan; `link` tautan bebas berlabel
     * (mis. kebijakan privasi, LinkedIn, blog).
     */
    public const TYPES = [
        ...self::SOCIAL_TYPES,
        ...self::NUMBER_TYPES,
        'email',
        'address',
        'link',
    ];

    protected $fillable = ['type', 'value', 'label', 'sort_order', 'is_published'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** Urutan tampil tunggal: `sort_order` dulu, lalu umur baris sebagai pemecah seri. */
    public function scopeInDisplayOrder(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
