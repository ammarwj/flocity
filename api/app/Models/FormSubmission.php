<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 4 Tahap 5 — kiriman formulir: data pribadi WARGA yang bukan
 * pengguna sistem (PRD §6.8, §11.4 UU PDP). Append-only: tanpa
 * `updated_at`, dan tidak ada kolom yang boleh diisi lewat mass
 * assignment — satu-satunya penulis (INSERT) dan satu-satunya penghapus
 * (DELETE) adalah `FormSubmissionService`.
 *
 * `$hidden` adalah sabuk pengaman kedua: kalau suatu hari ada kode yang
 * men-serialize model mentah, `ip_hash` dan id numerik tetap tidak
 * ikut. Pertahanan utamanya tetap tidak pernah mengembalikan model
 * mentah (lihat `FormSubmissionDetailResource`).
 */
class FormSubmission extends Model
{
    use HasUlid;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['id', 'form_id', 'entity_id', 'ip_hash'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(EntityForm::class, 'form_id');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
