<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §3 `entity_verifications` — SENGAJA tidak punya relasi ke
 * subscriptions/plans. Ketiadaan itu menegakkan "Verified tidak bisa
 * dibeli" (PRD §8.4). Jangan tambahkan accessor yang membaca paket di
 * sini.
 */
class EntityVerification extends Model
{
    use HasFactory;

    protected $fillable = ['entity_id', 'status', 'documents', 'reviewed_by', 'reviewed_at', 'notes', 'expires_at'];

    protected function casts(): array
    {
        return [
            'documents' => 'array',
            'reviewed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }
}
