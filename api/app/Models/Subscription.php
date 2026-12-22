<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §5 `subscriptions`. Satu baris per entitas (`UNIQUE entity_id`).
 * `FeatureResolver` (bukan class ini) adalah penjawab tunggal "paket
 * efektif" — model ini hanya menyimpan data, tidak punya method yang
 * menjawab batas atau menentukan akses.
 *
 * `scheduled_plan_id` ada di skema sejak Tahap 2 tapi TIDAK dibaca di
 * mana pun sampai Tahap 5/6 (docs/phase2-progress.md §0, Tahap 2).
 */
class Subscription extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'ulid',
        'entity_id',
        'plan_id',
        'scheduled_plan_id',
        'source_invoice_id',
        'status',
        'billing_period',
        'started_at',
        'ends_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    /** Invoice yang membayar periode berjalan; dasar kredit upgrade prorata. */
    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id');
    }
}
