<?php

namespace App\Http\Resources\Admin;

use App\Models\Faq;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FAQ di dashboard admin — bentuknya BERBEDA dari `FaqResource` publik
 * karena admin perlu melihat draft dan urutannya. Dua resource terpisah,
 * bukan satu resource dengan argumen `$detail` (CLAUDE.md Phase 4:
 * argumen posisi pada Resource ditempati kunci koleksi).
 *
 * @mixin Faq
 */
class AdminFaqResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'question' => $this->question,
            'answer' => $this->answer,
            'sort_order' => $this->sort_order,
            'is_published' => $this->is_published,
        ];
    }
}
