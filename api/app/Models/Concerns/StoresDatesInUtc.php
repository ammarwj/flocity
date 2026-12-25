<?php

namespace App\Models\Concerns;

/**
 * Untuk model yang tanggalnya datang dari request beroffset
 * (`2026-12-06T07:03:00+07:00`). Bawaan Laravel memformat tanggal tanpa
 * mengonversi zona waktunya, jadi `+07:00` hilang dan jam WIB tersimpan
 * sebagai jam UTC: nilainya maju 7 jam di setiap simpan.
 */
trait StoresDatesInUtc
{
    public function fromDateTime($value)
    {
        return empty($value)
            ? $value
            : $this->asDateTime($value)->copy()->utc()->format($this->getDateFormat());
    }
}
