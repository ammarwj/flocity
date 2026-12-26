<?php

namespace App\Http\Requests\Entity;

use App\Models\EntityBusinessCard;
use App\Support\BusinessCardFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/entities/{ulid}/business-card (multipart). Wewenang, paket, dan
 * "desain sendiri wajib punya gambar" diperiksa di controller.
 */
class SaveBusinessCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'design' => ['required', Rule::in(EntityBusinessCard::DESIGNS)],
            'text_color' => ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'fields' => ['required', 'array:'.implode(',', array_keys(BusinessCardFields::FIELDS))],
            'image' => ['sometimes', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'],
            'remove_image' => ['sometimes', 'boolean'],
        ];

        foreach (BusinessCardFields::FIELDS as $key => $field) {
            $rules["fields.{$key}"] = ['required', 'array:text,show,x,y,size'];
            $rules["fields.{$key}.text"] = $field['max_length'] === null
                ? ['prohibited']
                : ['nullable', 'string', 'max:'.$field['max_length']];
            $rules["fields.{$key}.show"] = ['required', 'boolean'];
            $rules["fields.{$key}.x"] = ['required', 'integer', 'between:0,'.BusinessCardFields::WIDTH];
            $rules["fields.{$key}.y"] = ['required', 'integer', 'between:0,'.BusinessCardFields::HEIGHT];
            $rules["fields.{$key}.size"] = ['required', 'integer', "between:{$field['min_size']},{$field['max_size']}"];
        }

        return $rules;
    }

    /**
     * Multipart mengirim semuanya sebagai string; yang disimpan bertipe benar.
     *
     * @return array<string, array{text: ?string, show: bool, x: int, y: int, size: int}>
     */
    public function cardFields(): array
    {
        $fields = [];
        foreach (array_keys(BusinessCardFields::FIELDS) as $key) {
            $field = $this->validated("fields.{$key}");
            $fields[$key] = [
                'text' => $field['text'] ?? null,
                'show' => filter_var($field['show'], FILTER_VALIDATE_BOOLEAN),
                'x' => (int) $field['x'],
                'y' => (int) $field['y'],
                'size' => (int) $field['size'],
            ];
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'design.*' => 'Pilih salah satu desain kartu.',
            'text_color.*' => 'Warna teks tidak valid.',
            'fields.*.text.max' => 'Teks terlalu panjang, maksimal :max karakter.',
            'fields.*.size.*' => 'Ukuran di luar batas.',
            'image.max' => 'Ukuran berkas maksimal 10MB.',
            'image.mimes' => 'Berkas harus berupa gambar (JPG, PNG, WebP, atau GIF).',
            'image.*' => 'Gambar gagal diunggah. Coba lagi.',
        ];
    }
}
