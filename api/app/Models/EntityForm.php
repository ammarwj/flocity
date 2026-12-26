<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phase 4 Tahap 5 — formulir kustom entitas (PRD §6.8). `entity_id` dan
 * `slug` di luar `$fillable`: `entity_id` selalu dari entitas yang
 * sudah diotorisasi di route, `slug` dibuat SEKALI saat formulir
 * dibuat (URL formulir yang sudah ditanam di profil tidak berubah saat
 * nama diubah).
 */
class EntityForm extends Model
{
    use HasUlid;

    /** Dirancang pengelola sendiri, dihitung ke jatah `custom_forms`. */
    public const CUSTOM = 'custom';

    /** Formulir kontak: isian tetap, satu per entitas, fitur `contact_form`. */
    public const CONTACT = 'contact';

    // Di luar `$fillable`: hanya `EntityFormService` yang menentukan jenisnya.
    protected $attributes = ['kind' => self::CUSTOM];

    protected $fillable = [
        'name',
        'description',
        'success_message',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function isContact(): bool
    {
        return $this->kind === self::CONTACT;
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class, 'form_id')->orderBy('sort_order')->orderBy('id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class, 'form_id');
    }
}
