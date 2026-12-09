<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §5 `subscription_history`. Model TIPIS, dibuat Phase 2 Tahap 7
 * HANYA untuk membaca — `SubscriptionChangeService` (Tahap 5) dan
 * `ExpireSubscriptions`/scheduler (Tahap 6) menulis barisnya lewat
 * `DB::table('subscription_history')->insert()` langsung, tidak lewat
 * model ini, dan itu TIDAK diubah di sini (berkasnya di luar lingkup
 * tugas ini).
 *
 * Append-only (PRD §2.2 aturan 11): `$guarded = ['*']` membuat
 * `create()`/`update()` lewat model ini gagal diam-diam kalau dicoba —
 * sengaja, supaya satu-satunya jalur tulis tetap `DB::table()->insert()`
 * eksplisit di service yang sudah ada, dan model ini tidak diam-diam
 * jadi jalur tulis kedua.
 *
 * `$timestamps = false` — hanya `created_at` (lihat migration), tidak
 * ada `updated_at` sama sekali.
 */
class SubscriptionHistory extends Model
{
    protected $table = 'subscription_history';

    public $timestamps = false;

    protected $guarded = ['*'];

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

    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'from_plan_id');
    }

    public function toPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'to_plan_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
