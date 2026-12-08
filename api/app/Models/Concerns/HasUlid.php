<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * ERD §Konvensi — `ulid CHAR(26) UNIQUE` adalah identifier publik pada
 * tabel yang idnya pernah muncul di URL/API. Ini generator tunggal: model
 * manapun yang pakai trait ini mengisi kolom `ulid` sendiri saat dibuat,
 * tidak ada generator ULID lain ditulis di tempat lain (CLAUDE.md
 * "Jangan bangun dari nol" — pakai Str::ulid() bawaan Laravel).
 */
trait HasUlid
{
    public static function bootHasUlid(): void
    {
        static::creating(function ($model): void {
            if (empty($model->ulid)) {
                $model->ulid = (string) Str::ulid();
            }
        });
    }

    /**
     * Route model binding publik memakai ulid, bukan primary key
     * auto-increment (CLAUDE.md "Slug, QR Code, dan URL publik").
     */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
