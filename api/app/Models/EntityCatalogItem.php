<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 4 Tahap 2 — katalog produk & layanan (PRD §2.1, §17). Satu
 * tabel untuk `type = product` dan `type = service`.
 *
 * `$fillable` SENGAJA tidak termasuk `entity_id`, `ulid`, `id` —
 * controller selalu mengisi `entity_id` dari entitas yang sudah
 * diotorisasi (route `{ulid}`), tidak pernah dari payload klien,
 * supaya item tidak bisa "dipindahkan" ke entitas lain lewat mass
 * assignment. `ulid` diisi `HasUlid` saat `creating`.
 *
 * NOL TRANSAKSI (PRD §17): `price` murni tampilan, tidak ada relasi
 * atau kolom apa pun ke arah pembelian/stok.
 */
class EntityCatalogItem extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'type',
        'name',
        'description',
        'price',
        'price_note',
        'is_available',
        'cta',
        'media_file_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_available' => 'boolean',
            'cta' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }
}
