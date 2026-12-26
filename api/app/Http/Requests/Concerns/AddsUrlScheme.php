<?php

namespace App\Http\Requests\Concerns;

trait AddsUrlScheme
{
    /** "tokosaya.com/pesan" diterima: orang jarang mengetik `https://`. */
    protected function addUrlScheme(string $field): void
    {
        $url = $this->input($field);

        if (! is_string($url)) {
            return;
        }

        $url = trim($url);

        // Tidak ada `:` sebelum `/` pertama berarti tidak ada skema. Skema lain
        // (`javascript:`, `data:`) dibiarkan apa adanya supaya DITOLAK aturan `url`.
        if ($url !== '' && preg_match('/^[^\/:?#]+\.[^\/:?#]+([\/?#]|$)/', $url) === 1) {
            $url = 'https://'.$url;
        }

        $this->merge([$field => $url]);
    }
}
