<?php

namespace App\Models;

use App\Support\Impersonation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §10 `audit_logs`. `actor_id` NULL hanya untuk aksi sistem
 * (scheduler, webhook); `actor_type` menjelaskan mana yang mana.
 * `subject_type`/`subject_id` BUKAN morph Eloquent — ERD menyimpannya
 * sebagai string bebas (nama tabel/konsep), tanpa FK sungguhan ke
 * banyak tabel berbeda, jadi sengaja tidak dibuat relasi `morphTo()`
 * yang akan gagal resolve class-nya.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['actor_id', 'actor_type', 'action', 'subject_type', 'subject_id', 'changes', 'ip_hash'];

    /**
     * `impersonator_id` diisi DI SINI, untuk setiap baris, dari token
     * request yang sedang berjalan (lihat migration `impersonator_id`).
     * Sengaja tidak ada di `$fillable`: tidak ada pemanggil yang boleh
     * menulis "siapa yang sedang menyamar", nilainya hanya dari guard.
     */
    protected static function booted(): void
    {
        static::creating(function (AuditLog $log): void {
            if ($log->impersonator_id === null) {
                $log->impersonator_id = Impersonation::currentImpersonatorId();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    /**
     * PENJAWAB TUNGGAL untuk menulis audit log data penting (verifikasi,
     * perubahan paket, pembayaran, perubahan role, publikasi — PRD
     * §9.2 aturan 7). `actorId` null berarti aksi sistem; isi
     * `actorType` = 'system' saat itu, jangan biarkan kosong.
     */
    public static function record(
        ?int $actorId,
        string $actorType,
        string $action,
        string $subjectType,
        int $subjectId,
        ?array $changes = null,
        ?string $ipHash = null,
    ): self {
        return static::create([
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => $changes,
            'ip_hash' => $ipHash,
            'created_at' => now(),
        ]);
    }
}
