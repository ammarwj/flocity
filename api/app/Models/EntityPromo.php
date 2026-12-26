<?php

namespace App\Models;

use App\Support\DisplayTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Banner promo di profil publik entitas, satu per entitas. `phase()`
 * PENJAWAB TUNGGAL "sedang berlaku atau tidak": dihitung dari tanggal saat
 * dibaca, jadi banner berhenti tampil tanpa scheduler.
 */
class EntityPromo extends Model
{
    protected $fillable = ['title', 'url', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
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

    /** @return 'scheduled'|'running'|'ended' */
    public function phase(): string
    {
        $today = DisplayTime::today()->toDateString();

        return match (true) {
            $today < $this->starts_on->toDateString() => 'scheduled',
            $today > $this->ends_on->toDateString() => 'ended',
            default => 'running',
        };
    }
}
