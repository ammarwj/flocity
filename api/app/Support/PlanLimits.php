<?php

namespace App\Support;

/**
 * PENJAWAB TUNGGAL sementara untuk "berapa batas fitur paket Free" di
 * Phase 1 — docs/api-contract.md §4: "`gallery_limit`, `gallery_used` |
 * batas paket; Phase 2 mengisinya dari `plan_features`, Phase 1 memakai
 * nilai Free". Belum ada tabel `plans`/`subscriptions`/`plan_features`
 * (itu Phase 2, lihat docs/erd.md §5), dan `entities` TIDAK PERNAH
 * punya `plan_id` (CLAUDE.md invarian "langganan milik entitas, bukan
 * akun") — jadi nilai di sini BUKAN dibaca dari kolom apa pun, ia
 * konstanta berdiri sendiri yang mewakili satu-satunya paket yang ada
 * di Phase 1: Free.
 *
 * PRD §2.1 Free package TIDAK menyebut galeri sama sekali (galeri mulai
 * Basic: "Galeri maksimal 10 foto"), jadi batasnya 0 — bukan tebakan,
 * ini pembacaan harfiah PRD §2.1.A.
 *
 * Seluruh class ini DIBUANG saat Phase 2 mendarat: penjawabnya pindah
 * ke `plan_features` lewat entity->activeSubscription()->plan->features
 * (atau sejenisnya). Dipanggil HANYA dari EntityResource — jangan
 * tambahkan pembaca kedua untuk angka ini di controller atau tempat
 * lain.
 */
class PlanLimits
{
    public const FREE_GALLERY_MAX_PHOTOS = 0;

    public static function freeGalleryLimit(): int
    {
        return self::FREE_GALLERY_MAX_PHOTOS;
    }
}
