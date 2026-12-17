<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 4 Tahap 5. `type` adalah daftar tertutup yang juga dijaga
 * `CHECK` database — TANPA `file` (keputusan user 2026-12-10, §0.0a).
 */
class FormField extends Model
{
    use HasUlid;

    /** Satu-satunya daftar tipe; dipakai Form Request dan renderer. */
    public const TYPES = ['name', 'email', 'phone', 'text', 'textarea', 'radio', 'checkbox', 'date'];

    /** Tipe yang wajib punya `options`. */
    public const OPTION_TYPES = ['radio', 'checkbox'];

    protected $fillable = [
        'type',
        'label',
        'help_text',
        'is_required',
        'options',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'options' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(EntityForm::class, 'form_id');
    }
}
