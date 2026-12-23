<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\Admin\AdminCategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;

/**
 * CRUD kategori admin. Gate `categories.manage` dicek manual (bukan
 * Policy) karena `Category` tidak punya sumbu kepemilikan — sama
 * perlakuannya dengan `PublicServicePolicy` (murni platform), tapi
 * CLAUDE.md "Jangan bangun dari nol" tidak mewajibkan Policy untuk
 * resource tanpa konsep "pemilik lain". `parent` diterima/diterbitkan
 * sebagai slug (docs/api-contract.md §3), tidak pernah `parent_id`
 * BIGINT.
 */
class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        $query = Category::query()->with('parent');

        return AdminCategoryResource::collection($query->orderBy('sort_order')->paginate(20));
    }

    public function store(StoreCategoryRequest $request)
    {
        $this->authorizeManage($request);

        $parentId = $this->resolveParentId($request->input('parent'));

        $category = Category::create([
            'slug' => $request->string('slug')->toString(),
            'name' => $request->string('name')->toString(),
            'parent_id' => $parentId,
            'tint' => $request->input('tint'),
            'icon' => $request->input('icon'),
            'sort_order' => $request->integer('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return new AdminCategoryResource($category->load('parent'));
    }

    public function update(UpdateCategoryRequest $request, Category $category)
    {
        $this->authorizeManage($request);

        $data = $request->only(['slug', 'name', 'tint', 'icon', 'sort_order', 'is_active']);

        if ($request->has('parent')) {
            $data['parent_id'] = $this->resolveParentId($request->input('parent'));
        }

        $category->update($data);

        return new AdminCategoryResource($category->fresh('parent'));
    }

    private function resolveParentId(?string $parentSlug): ?int
    {
        if ($parentSlug === null) {
            return null;
        }

        return Category::where('slug', $parentSlug)->value('id');
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('categories.manage')) {
            abort(403, 'Tidak berhak mengelola kategori.');
        }
    }
}
