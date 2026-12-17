<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;

/**
 * PENJAWAB TUNGGAL untuk "apakah `cta` item katalog sah". Dipakai
 * `Catalog\StoreRequest` dan `Catalog\UpdateRequest` — dua Form Request
 * yang menerima bentuk `cta` yang sama persis, jadi aturannya hidup di
 * satu tempat (audit keamanan 2026-12-11: dua salinan aturan `cta`
 * berarti perbaikan di satu salinan tidak berlaku di jalur `PUT`).
 *
 * Dua hal yang ditegakkan:
 *
 * 1. WHITELIST key (`label`, `url`, `type`) — JSONB tanpa batas adalah
 *    jalur 500 yang sudah pernah terjadi di Phase 2/3.
 * 2. WHITELIST SKEMA pada `url`. Aturan `url` bawaan Laravel memakai
 *    daftar protokol raksasa (`Str::isUrl()` tanpa argumen) yang
 *    meloloskan `file://`, `data://`, `blob://`, dan `view-source://` —
 *    audit keamanan 2026-12-11 membuktikannya lewat HTTP (201, bukan
 *    422). Nilai ini dipasang MENTAH sebagai `href` di profil publik
 *    (`web/components/entity/catalog-list.tsx`), jadi skemanya adalah
 *    permukaan serangan, bukan detail bentuk. `javascript:` memang
 *    sudah tertolak daftar bawaan itu — tetapi ia tertolak karena
 *    kebetulan tidak ada di daftar yang panjang, bukan karena ada
 *    daftar yang pendek.
 *
 * `tel:` diizinkan HANYA untuk `type = call`, dan di situ ia WAJIB:
 * tombol "telepon" yang isinya `https://` bukan tombol telepon. Sebelum
 * audit ini `tel:` justru 422 di kedua jalur, sehingga `type = call`
 * adalah pilihan yang tidak pernah bisa disimpan.
 */
trait ValidatesCatalogCta
{
    /**
     * @return array<string, mixed>
     */
    protected function ctaRules(): array
    {
        return [
            'cta' => ['sometimes', 'nullable', 'array'],
            'cta.label' => ['sometimes', 'nullable', 'string', 'max:50'],
            // Skema diperiksa di `validateCta()`, bukan lewat aturan
            // `url` di sini — `tel:` tidak punya `://` dan tidak akan
            // pernah lolos `url` apa pun.
            'cta.url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'cta.type' => ['sometimes', 'nullable', 'string', 'in:whatsapp,call,link'],
        ];
    }

    protected function validateCta(Validator $validator): void
    {
        $cta = $this->input('cta');

        if (! is_array($cta)) {
            return;
        }

        $unknown = array_diff(array_keys($cta), ['label', 'url', 'type']);

        if ($unknown !== []) {
            $validator->errors()->add(
                'cta',
                'Field cta mengandung kunci yang tidak dikenal: '.implode(', ', $unknown).'.'
            );
        }

        $url = $cta['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return;
        }

        if (($cta['type'] ?? null) === 'call') {
            if (preg_match('/^tel:\+?[0-9][0-9 .-]{3,30}$/', $url) !== 1) {
                $validator->errors()->add(
                    'cta.url',
                    'Tombol telepon harus berisi nomor dalam bentuk tel:+628xxxxxxxx.'
                );
            }

            return;
        }

        if (ValidatorFacade::make(['url' => $url], ['url' => ['url:http,https']])->fails()) {
            $validator->errors()->add(
                'cta.url',
                'Tautan tombol harus diawali http:// atau https://.'
            );
        }
    }
}
