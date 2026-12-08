<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: categories.manage, dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $currentSlug = is_string($category) ? $category : $category?->slug;

        return [
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($currentSlug, 'slug')],
            'name' => ['sometimes', 'string', 'max:255'],
            'parent' => ['nullable', 'string', 'exists:categories,slug'],
            'tint' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
