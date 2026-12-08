<?php

namespace App\Services;

use App\Models\Entity;
use SimpleSoftwareIO\QrCode\Generator;

/**
 * PENJAWAB TUNGGAL untuk "QR Code entitas ini mengarah ke mana dan
 * seperti apa". `EntityQrController` memanggil ini, tidak menyusun URL
 * atau memanggil Generator sendiri.
 *
 * CLAUDE.md invarian "slug profil stabil": QR dibuat on-demand dari
 * `entity->slug` dan `entity->primaryCategory->slug` TERKINI tiap
 * dipanggil — tidak ada cache URL lama dibakar ke dalam gambar, jadi
 * slug yang baru diganti otomatis tercermin di panggilan berikutnya.
 * Base domain dari `config('app.frontend_url')` (env `FRONTEND_URL`),
 * tidak pernah string literal.
 */
class EntityQrCodeService
{
    /**
     * Bentuk URL publik profil: `<frontend_base_url>/<kategori>/<slug>`
     * (CLAUDE.md "Slug, QR Code, dan URL publik"; ERD §3 `entities`).
     */
    public function profileUrl(Entity $entity): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $category = $entity->primaryCategory?->slug;
        $slug = $entity->slug;

        return "{$base}/{$category}/{$slug}";
    }

    /**
     * Encode URL profil sebagai QR Code.
     *
     * Format default SVG — bacon-qr-code hanya punya backend SVG, EPS,
     * dan Imagick(PNG); ekstensi `imagick` tidak terpasang di
     * lingkungan ini (host maupun image Docker API saat ini, lihat
     * laporan), jadi PNG hanya dilayani kalau ekstensinya benar-benar
     * ada di runtime yang menjalankannya.
     *
     * @return array{bytes: string, content_type: string}
     */
    public function generate(Entity $entity, string $format = 'svg'): array
    {
        $format = $format === 'png' ? 'png' : 'svg';

        if ($format === 'png' && ! extension_loaded('imagick')) {
            // Jatuh ke SVG daripada melempar 500 — SVG tetap QR yang
            // sah dan bisa dicetak, hanya beda format berkas.
            $format = 'svg';
        }

        $url = $this->profileUrl($entity);

        /** @var Generator $generator */
        $generator = app(Generator::class);

        $bytes = (string) $generator->format($format)->size(400)->margin(1)->generate($url);

        return [
            'bytes' => $bytes,
            'content_type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'format' => $format,
        ];
    }
}
