<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_details` — kolom profil yang hanya terisi pada paket
 * berbayar. 1:1 dengan Entity, tabel kedua supaya baris `entities` tetap
 * ramping untuk direktori/pencarian.
 */
class EntityDetail extends Model
{
    use HasFactory;

    protected $fillable = ['entity_id', 'description_long', 'cover_media_id', 'operating_hours', 'custom_cta'];

    protected function casts(): array
    {
        return [
            'operating_hours' => 'array',
            'custom_cta' => 'array',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'cover_media_id');
    }
}
