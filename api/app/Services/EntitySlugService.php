<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\EntitySlug;
use Illuminate\Support\Str;

/**
 * PENJAWAB TUNGGAL untuk "apa slug yang aman dipakai" dan "bagaimana
 * slug lama diarsipkan". CLAUDE.md invarian "slug profil stabil; slug
 * lama tetap hidup" (PRD §6.9, §14) — mengganti slug tanpa mengarsipkan
 * yang lama di `entity_slugs` mematikan QR Code yang sudah dicetak.
 *
 * Dipakai HANYA dari `EntityController` (create/update). Jangan tulis
 * generator slug lain di controller mana pun — slug yang dihasilkan dua
 * tempat berarti dua aturan keunikan yang bisa saling menyalip.
 *
 * `Str::slug()` dari framework (Laravel) dipakai, bukan paket slugifier
 * pihak ketiga — CLAUDE.md "Jangan bangun dari nol" langkah 2: "Cek
 * apakah framework sudah menyediakannya bawaan" lebih dulu sebelum
 * menambah dependency. `CategorySeeder` yang sudah ada juga memakai
 * `Str::slug()` untuk kebutuhan yang sama, jadi ini konsisten dengan
 * pola yang sudah berjalan, bukan keputusan baru.
 */
class EntitySlugService
{
    /**
     * Slug unik yang BELUM pernah dipakai entitas lain yang masih
     * hidup (`entities.slug`) maupun yang sudah diarsipkan
     * (`entity_slugs.slug`) — slug yang pernah jadi alias entitas lain
     * tidak boleh dipakai ulang, supaya redirect lama tidak pernah
     * menunjuk ke entitas yang salah.
     */
    public function unique(string $source, ?int $excludingEntityId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'entitas';
        }

        $candidate = $base;
        $suffix = 2;

        while ($this->isTaken($candidate, $excludingEntityId)) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Arsipkan slug LAMA entitas ke `entity_slugs` sebelum slug barunya
     * ditulis. Dipanggil oleh controller SEBELUM `$entity->slug` diubah
     * di memori — baris arsip harus berisi slug yang akan ditinggalkan,
     * bukan yang baru.
     */
    public function archive(Entity $entity): void
    {
        EntitySlug::create([
            'entity_id' => $entity->id,
            'slug' => $entity->slug,
        ]);
    }

    private function isTaken(string $candidate, ?int $excludingEntityId): bool
    {
        $existsAsLiveSlug = Entity::where('slug', $candidate)
            ->when($excludingEntityId !== null, fn ($q) => $q->where('id', '!=', $excludingEntityId))
            ->exists();

        if ($existsAsLiveSlug) {
            return true;
        }

        return EntitySlug::where('slug', $candidate)->exists();
    }
}
