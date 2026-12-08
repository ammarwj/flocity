<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §10 `media_files` — semua berkas lewat tabel ini, selalu R2
 * (CLAUDE.md "bucket R2... termasuk saat development"). `mime` di sini
 * adalah hasil deteksi SESUDAH konversi server, bukan input klien.
 */
class MediaFile extends Model
{
    use HasFactory, HasUlid;

    public $timestamps = false;

    protected $fillable = ['disk', 'path', 'mime', 'size_bytes', 'width', 'height', 'checksum', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
