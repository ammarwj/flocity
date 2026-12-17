<?php

namespace App\Http\Resources;

use App\Models\EntityForm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Susunan formulir untuk PENGUNJUNG ANONIM — hanya yang dibutuhkan
 * untuk merender dan mengirim. TIDAK PERNAH memuat: hitungan kiriman,
 * data kiriman, `entity_id`/`form_id` numerik, `is_active`, timestamp,
 * dan apa pun tentang pengelola (§0.5 poin 1, 8).
 *
 * `fields` HARUS sudah dipotong batas paket oleh pemanggil
 * (`PlanVisibleSlice`, relasi `visibleFields`).
 *
 * @mixin EntityForm
 */
class PublicFormResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'fields' => $this->visibleFields->map(fn ($f) => [
                'id' => $f->ulid,
                'type' => $f->type,
                'label' => $f->label,
                'help_text' => $f->help_text,
                'is_required' => $f->is_required,
                'options' => $f->options,
            ])->values(),
        ];
    }
}
