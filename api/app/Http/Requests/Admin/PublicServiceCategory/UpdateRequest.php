<?php

namespace App\Http\Requests\Admin\PublicServiceCategory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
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
        $category = $this->route('publicServiceCategory');
        $currentSlug = is_string($category) ? $category : $category?->slug;

        return [
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('public_service_categories', 'slug')->ignore($currentSlug, 'slug')],
            'name' => ['sometimes', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_emergency' => ['sometimes', 'boolean'],
        ];
    }
}
