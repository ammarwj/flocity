<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Satu artikel publik, penuh: bentuk daftar + `body` (sudah disanitasi
 * saat ditulis). Untuk `show` saja — jangan dipakai lewat `::collection()`.
 */
class EntityArticleFullPublicResource extends EntityArticlePublicResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['body' => $this->body];
    }
}
