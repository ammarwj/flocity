<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_links` — satu tabel untuk kontak dan media sosial,
 * dibedakan `type`.
 */
class EntityLink extends Model
{
    use HasFactory;

    protected $fillable = ['entity_id', 'type', 'value', 'label', 'sort_order'];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
