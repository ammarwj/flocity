<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya pembaca & penulis `platform_settings`.
 *
 * Kode = default, DB = override. `get()` mengembalikan null untuk key
 * yang tidak ditimpa, dan PEMANGGIL yang tahu default-nya (mis.
 * `MidtransFinishUrl::template()`). `put()` menghapus baris saat nilai
 * baru kosong atau sama dengan default, supaya tabel hanya memuat apa
 * yang benar-benar berbeda dari kode.
 *
 * Sengaja tidak di-cache: dibaca sekali per checkout, dan cache yang
 * basi di sini berarti super admin menyimpan URL baru lalu pembeli
 * berikutnya tetap dikirim ke URL lama.
 */
final class PlatformSettings
{
    /**
     * Key yang sah. Kolom `key` cuma string, jadi daftar inilah yang
     * menolak salah ketik: tanpa ini `midtrans_finish_ur` tersimpan sukses
     * lalu tidak ada yang membacanya.
     */
    public const KEYS = ['midtrans_finish_url', 'site_logo', 'site_favicon'];

    public static function get(string $key): ?string
    {
        self::assertKnown($key);

        return PlatformSetting::where('key', $key)->value('value');
    }

    /**
     * Tulis override, atau hapus kalau `$value` kosong / sama dengan
     * `$default`. Mencatat audit log beraktor HANYA kalau ada yang
     * benar-benar berubah: simpanan bernilai-sama bukan peristiwa.
     */
    public static function put(string $key, ?string $value, string $default, User $actor, ?string $ipHash): void
    {
        self::assertKnown($key);

        $value = ($value === null || trim($value) === '' || $value === $default) ? null : $value;

        DB::transaction(function () use ($key, $value, $default, $actor, $ipHash): void {
            $row = PlatformSetting::where('key', $key)->lockForUpdate()->first();
            $before = $row?->value;

            if ($before === $value) {
                return;
            }

            if ($value === null) {
                $subjectId = $row->id;
                $row->delete();
            } else {
                $row ??= new PlatformSetting(['key' => $key]);
                $row->fill(['value' => $value, 'updated_by' => $actor->id])->save();
                $subjectId = $row->id;
            }

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'platform_setting.updated',
                subjectType: 'platform_setting',
                subjectId: $subjectId,
                changes: [
                    'key' => $key,
                    'from' => $before ?? $default,
                    'to' => $value ?? $default,
                    'override' => $value !== null,
                ],
                ipHash: $ipHash,
            );
        });
    }

    private static function assertKnown(string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException("Setelan platform tidak dikenal: {$key}");
        }
    }
}
