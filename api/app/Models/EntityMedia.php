<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_media` — satu tabel untuk logo/cover/gallery/
 * product/article, dibedakan `collection`. Batas jumlah foto ditegakkan
 * aplikasi lewat plan_features (Phase 2), bukan constraint di sini.
 */
class EntityMedia extends Model
{
    use HasFactory;

    protected $fillable = ['entity_id', 'media_file_id', 'collection', 'caption', 'sort_order'];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    public function scopeCollection($query, string $collection)
    {
        return $query->where('collection', $collection);
    }
}
