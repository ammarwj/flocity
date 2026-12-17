<?php

namespace App\Services;

use App\Models\Entity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PENULIS TUNGGAL `profile_events` (Phase 4 Tahap 6,
 * docs/phase4-progress.md §0.6). `ProfileEventSingleWriterTest`
 * memindai `api/app/` untuk memastikan tidak ada INSERT lain.
 *
 * Dua jalur pencatatan yang SENGAJA berbeda jenis:
 *
 *  - `recordVisit()` — kejadian PENGUNJUNG dari klien (daftar tertutup
 *    {@see self::INGEST_TYPES}). `visitor_hash` terisi.
 *  - `recordQrDownload()` / `recordFormSubmit()` — kejadian SERVER.
 *    `visitor_hash` NULL: aktornya pengelola (QR, endpoint ber-token) atau
 *    warga yang datanya sudah punya tempatnya sendiri. Menyimpan hash
 *    akun pengelola di tabel kejadian pengunjung menciptakan satu
 *    pengenal orang yang tidak dibutuhkan siapa pun. Keduanya TIDAK
 *    ada di daftar ingest — klien tidak bisa menaikkan angkanya.
 *
 * `visitor_hash` = HMAC-SHA256(IP + "\n" + user agent + "\n" + id entitas,
 * kunci = garam HARIAN acak di cache). Garam hilang sesudah
 * `analytics.salt_ttl_hours`, jadi hash kemarin tidak bisa dihitung ulang
 * dari IP walau APP_KEY bocor, dan satu pengunjung di dua hari = dua
 * hash tak berhubungan (definisi "unik per hari", §0.6c). Id entitas ikut
 * di pesan supaya satu pengunjung tidak bisa dikaitkan antar-entitas.
 * IP dan user agent mentah TIDAK PERNAH ditulis.
 */
class ProfileEventService
{
    /** Satu-satunya jenis yang boleh datang dari klien. */
    public const INGEST_TYPES = ['view', 'whatsapp', 'phone', 'location', 'catalog', 'article'];

    public function recordVisit(Entity $entity, string $type, ?string $referrer, ?string $ip, ?string $userAgent): void
    {
        // Pertahanan kedua: validasi Form Request bisa saja berubah.
        if (! in_array($type, self::INGEST_TYPES, true)) {
            throw new \InvalidArgumentException('Jenis kejadian tidak boleh dicatat dari pengunjung.');
        }

        $this->insert($entity, $type, $this->visitorHash($entity, $ip, $userAgent), self::sanitizeReferrer($referrer));
    }

    public function recordQrDownload(Entity $entity): void
    {
        $this->insert($entity, 'qr_download', null, null);
    }

    public function recordFormSubmit(Entity $entity): void
    {
        $this->insert($entity, 'form', null, null);
    }

    /**
     * Referrer dipotong ke `origin + path`: tanpa query string, fragment,
     * userinfo. Bukan http(s) atau tak terurai → null.
     */
    public static function sanitizeReferrer(?string $referrer): ?string
    {
        if ($referrer === null || $referrer === '') {
            return null;
        }

        $parts = parse_url($referrer);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $clean = strtolower($parts['scheme']).'://'.strtolower($parts['host']).$port.($parts['path'] ?? '');

        return mb_substr($clean, 0, 255);
    }

    private function insert(Entity $entity, string $type, ?string $visitorHash, ?string $referrer): void
    {
        DB::table('profile_events')->insert([
            'entity_id' => $entity->id,
            'type' => $type,
            'occurred_at' => now(),
            'visitor_hash' => $visitorHash,
            'referrer' => $referrer,
        ]);
    }

    private function visitorHash(Entity $entity, ?string $ip, ?string $userAgent): string
    {
        $message = ($ip ?? '')."\n".mb_substr((string) $userAgent, 0, 512)."\n".$entity->id;

        return hash_hmac('sha256', $message, $this->dailySalt());
    }

    /**
     * Garam acak per hari, hidup di cache dengan umur terbatas. `add`
     * atomik: dua request pertama bersamaan sepakat pada satu garam.
     */
    private function dailySalt(): string
    {
        $tz = config('analytics.timezone') ?: config('app.timezone');
        $key = 'analytics:salt:'.Carbon::now($tz)->format('Y-m-d');

        Cache::add($key, bin2hex(random_bytes(32)), now()->addHours((int) config('analytics.salt_ttl_hours', 36)));

        return (string) Cache::get($key);
    }
}
