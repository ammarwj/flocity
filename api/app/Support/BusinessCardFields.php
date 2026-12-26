<?php

namespace App\Support;

use App\Models\Entity;
use App\Services\EntityQrCodeService;

/**
 * PENJAWAB TUNGGAL isian kartu nama: kunci yang ada, batasnya, dan isi
 * awalnya dari profil. Web membaca batasnya dari `meta.fields`.
 *
 * Letak dan ukuran dalam satuan 0,1 mm di kartu 90 x 55 mm, jadi tidak
 * tergantung resolusi pratinjau maupun berkas cetak. Keduanya hanya
 * dipakai desain `custom`; template punya tata letak sendiri.
 */
class BusinessCardFields
{
    public const WIDTH = 900;

    public const HEIGHT = 550;

    /**
     * `max_length` null = isian gambar, bukan teks. Ukuran terkecil teks 20
     * (sekitar 5,7 pt) masih terbaca; QR di bawah 15 mm sulit dipindai.
     */
    public const FIELDS = [
        'name' => ['max_length' => 40, 'min_size' => 20, 'max_size' => 90, 'x' => 60, 'y' => 200, 'size' => 50],
        'role' => ['max_length' => 40, 'min_size' => 20, 'max_size' => 60, 'x' => 60, 'y' => 264, 'size' => 26],
        'business' => ['max_length' => 60, 'min_size' => 20, 'max_size' => 90, 'x' => 60, 'y' => 60, 'size' => 34],
        'phone' => ['max_length' => 30, 'min_size' => 20, 'max_size' => 60, 'x' => 60, 'y' => 340, 'size' => 24],
        'email' => ['max_length' => 60, 'min_size' => 20, 'max_size' => 60, 'x' => 60, 'y' => 376, 'size' => 24],
        'website' => ['max_length' => 80, 'min_size' => 20, 'max_size' => 60, 'x' => 60, 'y' => 412, 'size' => 24],
        'address' => ['max_length' => 100, 'min_size' => 20, 'max_size' => 60, 'x' => 60, 'y' => 448, 'size' => 24],
        'logo' => ['max_length' => null, 'min_size' => 60, 'max_size' => 300, 'x' => 730, 'y' => 50, 'size' => 110],
        'qr' => ['max_length' => null, 'min_size' => 150, 'max_size' => 300, 'x' => 690, 'y' => 340, 'size' => 150],
    ];

    /** @return array<string, array{text: ?string, show: bool, x: int, y: int, size: int}> */
    public static function fromProfile(Entity $entity): array
    {
        $entity->loadMissing(['entityLinks', 'entityLocation.regency', 'primaryCategory']);

        $links = $entity->entityLinks->sortBy('sort_order');
        $link = fn (string $type): ?string => $links->firstWhere('type', $type)?->value;
        $location = $entity->entityLocation;

        $texts = [
            'name' => $entity->ownerUser()?->name,
            'role' => 'Pemilik',
            'business' => $entity->name,
            'phone' => $link('whatsapp') ?? $link('phone'),
            'email' => $link('email'),
            'website' => $entity->primaryCategory
                ? preg_replace('#^https?://#', '', app(EntityQrCodeService::class)->profileUrl($entity))
                : null,
            'address' => implode(', ', array_filter([$location?->address, $location?->regency?->name])),
        ];

        $fields = [];
        foreach (self::FIELDS as $key => $field) {
            $isText = $field['max_length'] !== null;
            $text = $isText ? trim(mb_substr((string) ($texts[$key] ?? ''), 0, $field['max_length'])) : '';

            $fields[$key] = [
                'text' => $text === '' ? null : $text,
                'show' => ! $isText || $text !== '',
                'x' => $field['x'],
                'y' => $field['y'],
                'size' => $field['size'],
            ];
        }

        return self::stacked($fields);
    }

    /**
     * Letak awal kontak menurut panjang isinya, supaya baris yang turun tidak
     * menimpa baris di bawahnya. Perkiraan saja; pengelola menggesernya sendiri.
     */
    private static function stacked(array $fields): array
    {
        if (mb_strlen((string) $fields['name']['text']) > 24) {
            $fields['name']['size'] = 32;
        }

        $y = 330;
        foreach (['phone', 'email', 'website', 'address'] as $key) {
            if ($fields[$key]['text'] === null) {
                continue;
            }
            $size = $fields[$key]['size'];
            // 600 = lebar kontak di `CUSTOM_WIDTH` (web/components/business-card/card-face.tsx).
            $lines = (int) ceil(mb_strlen($fields[$key]['text']) * $size * 0.58 / 600);
            $fields[$key]['y'] = min($y, self::HEIGHT - $size);
            $y += (int) round($lines * $size * 1.18) + 7;
        }

        return $fields;
    }

    /**
     * Batas per kunci untuk formulir di web.
     *
     * @return array<string, array{max_length: ?int, min_size: int, max_size: int}>
     */
    public static function limits(): array
    {
        return array_map(fn (array $field): array => [
            'max_length' => $field['max_length'],
            'min_size' => $field['min_size'],
            'max_size' => $field['max_size'],
        ], self::FIELDS);
    }
}
