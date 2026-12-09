<?php

namespace App\Exceptions;

use Exception;

/**
 * Satu-satunya penghasil bentuk body "403 + feature" (docs/phase2-progress.md
 * §0.4). Dilempar saat batas PAKET menolak sebuah aksi — beda dari 403
 * izin/role polos yang TIDAK PERNAH menyebut `feature`. Frontend
 * membedakan dua 403 ini dari ada-tidaknya key `feature`, bukan dari
 * angka status (402 ditolak, lihat §0.4).
 *
 * Pesannya wajib dalam bahasa pengguna nonteknis — "Paket Anda mencakup
 * N foto. Hapus satu foto atau tingkatkan paket untuk menambah." —
 * bukan "feature limit exceeded".
 */
class FeatureLimitException extends Exception
{
    public function __construct(
        string $message,
        private readonly string $featureKey,
        private readonly int $limit,
    ) {
        parent::__construct($message);
    }

    public function featureKey(): string
    {
        return $this->featureKey;
    }

    public function limit(): int
    {
        return $this->limit;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'feature' => $this->featureKey,
            'limit' => $this->limit,
        ];
    }
}
