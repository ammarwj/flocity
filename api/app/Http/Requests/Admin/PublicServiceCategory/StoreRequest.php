<?php

namespace App\Http\Requests\Admin\PublicServiceCategory;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/public-service-categories (docs/phase3-progress.md
 * Tahap 3). Gate sesungguhnya (`public_services.manage`) dicek di
 * controller — `PublicServiceCategory` tidak punya Policy sendiri,
 * sama perlakuannya dengan `Category` admin (`CategoryController`).
 */
class StoreRequest extends FormRequest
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
        return [
            'slug' => ['required', 'string', 'max:255', 'unique:public_service_categories,slug'],
            'name' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_emergency' => ['nullable', 'boolean'],
        ];
    }
}
