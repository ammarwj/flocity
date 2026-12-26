<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * Bentuk `operating_hours`/`alt_phones` DITETAPKAN dan divalidasi,
 * tidak dibiarkan jadi `jsonb` bebas (docs/phase3-progress.md Tahap 3
 * — Phase 2 Tahap 4 pernah membalas 500 berisi isi perut aplikasi
 * untuk payload bertipe tak terduga; kolom JSONB tanpa batas juga
 * menerima payload megabyte).
 *
 * `operating_hours`: objek berkunci `mon`..`sun`, tiap nilai `null`
 * (tutup) atau `{"open":"HH:MM","close":"HH:MM"}`, plus `always_open`
 * boolean opsional. Kunci yang tidak dikenal DITOLAK, bukan disimpan
 * diam-diam — rule bawaan Laravel tidak bisa menyatakan "tolak kunci
 * lain", jadi dicek manual di `withValidator()`.
 *
 * Dipakai Form Request layanan publik (`StoreRequest`, `UpdateRequest`)
 * dan jam buka entitas (`UpdateOpeningHoursRequest`) — jangan duplikasi aturan ini di tempat lain.
 */
trait ValidatesOperatingHours
{
    private const OPERATING_HOURS_DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * @return array<string, mixed>
     */
    protected function operatingHoursRules(): array
    {
        $rules = [
            'operating_hours' => ['nullable', 'array'],
            'operating_hours.always_open' => ['sometimes', 'nullable', 'boolean'],
        ];

        foreach (self::OPERATING_HOURS_DAYS as $day) {
            $rules["operating_hours.{$day}"] = ['nullable', 'array'];
            $rules["operating_hours.{$day}.open"] = ['required_with:operating_hours.'.$day, 'date_format:H:i'];
            $rules["operating_hours.{$day}.close"] = ['required_with:operating_hours.'.$day, 'date_format:H:i'];
        }

        return $rules;
    }

    /**
     * `alt_phones`: array string, maksimal 5 elemen, panjang elemen
     * terbatas — nomor telepon manusia tidak pernah melebihi 30
     * karakter, dan batas ini mencegah payload yang mengisi satu
     * elemen dengan teks panjang sembarangan.
     *
     * @return array<string, mixed>
     */
    protected function altPhonesRules(): array
    {
        return [
            'alt_phones' => ['nullable', 'array', 'max:5'],
            'alt_phones.*' => ['string', 'max:30'],
        ];
    }

    protected function rejectUnknownOperatingHoursKeys(Validator $validator): void
    {
        $operatingHours = $this->input('operating_hours');

        if (! is_array($operatingHours)) {
            return;
        }

        $allowedTopLevelKeys = array_merge(self::OPERATING_HOURS_DAYS, ['always_open']);
        $unknownTopLevelKeys = array_diff(array_keys($operatingHours), $allowedTopLevelKeys);

        if ($unknownTopLevelKeys !== []) {
            $validator->errors()->add(
                'operating_hours',
                'Kunci jam operasional tidak dikenal: '.implode(', ', $unknownTopLevelKeys).'.'
            );
        }

        foreach (self::OPERATING_HOURS_DAYS as $day) {
            if (! array_key_exists($day, $operatingHours) || $operatingHours[$day] === null) {
                continue;
            }

            if (! is_array($operatingHours[$day])) {
                $validator->errors()->add(
                    "operating_hours.{$day}",
                    'Nilai jam operasional harus null (tutup) atau objek open/close.'
                );

                continue;
            }

            // `[]` lolos `required_with` (dianggap kosong), dan jam yang sama
            // tidak menyatakan apa pun: 24 jam punya `always_open`.
            $slot = $operatingHours[$day];

            if ($slot === [] || (isset($slot['open'], $slot['close']) && $slot['open'] === $slot['close'])) {
                $validator->errors()->add(
                    "operating_hours.{$day}",
                    'Jam buka dan jam tutup wajib diisi dan tidak boleh sama.'
                );
            }

            $unknownDayKeys = array_diff(array_keys($operatingHours[$day]), ['open', 'close']);

            if ($unknownDayKeys !== []) {
                $validator->errors()->add(
                    "operating_hours.{$day}",
                    'Kunci tidak dikenal: '.implode(', ', $unknownDayKeys).'.'
                );
            }
        }
    }
}
