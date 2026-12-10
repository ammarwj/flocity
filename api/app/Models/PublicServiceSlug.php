<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §7 `public_service_slugs` — satu-satunya alasan URL layanan
 * publik yang sudah beredar (spanduk, WhatsApp, stiker posko) tetap
 * berfungsi sesudah nama/slug berganti. Baris di sini TIDAK PERNAH
 * dihapus; jangan tulis kode yang men-delete darinya.
 */
class PublicServiceSlug extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['public_service_id', 'slug'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function publicService(): BelongsTo
    {
        return $this->belongsTo(PublicService::class);
    }
}
