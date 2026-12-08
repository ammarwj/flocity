<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_slugs` — satu-satunya alasan QR Code yang sudah
 * dicetak tetap berfungsi. Baris di sini TIDAK PERNAH dihapus; jangan
 * tulis kode yang men-delete darinya.
 */
class EntitySlug extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['entity_id', 'slug'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
