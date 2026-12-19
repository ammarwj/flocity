<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * `faqs` — isi section FAQ beranda (PRD §8.7). Dikelola admin lewat
 * `faqs.manage`; dibaca publik tanpa token.
 *
 * "BOLEH TAMPIL" dijawab SATU tempat: `scopePublished()`. Controller
 * publik memanggilnya, bukan menulis `where('is_published', true)`
 * sendiri — pola yang sama dengan `Advertisement::scopeLive()`.
 */
class Faq extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = ['question', 'answer', 'sort_order', 'is_published'];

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
