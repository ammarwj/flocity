<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/phase3-progress.md Tahap 6 — "Laporan warga nomor ini salah".
 * Laporan adalah MASUKAN, bukan koreksi (lihat docblock
 * `PublicServiceReportService`): tidak ada relasi atau method di sini
 * yang menulis ke `PublicService`.
 *
 * `status`, `handled_by`, `handled_at` SENGAJA tidak ada di
 * `$fillable` — satu-satunya penulisnya `PublicServiceReportService`
 * (pola sama dengan `is_published` di `PublicService`, §0.1).
 */
class PublicServiceReport extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'public_service_id', 'issue_type', 'message', 'reporter_name', 'reporter_contact', 'ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }

    public function publicService(): BelongsTo
    {
        return $this->belongsTo(PublicService::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
