<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;

/**
 * GET /api/categories — pohon kategori aktif, PUBLIK tanpa token
 * (docs/api-contract.md §6). Beda dari
 * `App\Http\Controllers\Api\Admin\CategoryController` (CRUD, butuh
 * `categories.manage`) — namespace `Api` vs `Api\Admin` memisahkan
 * keduanya eksplisit, sama pola dengan `EntityVerificationController`
 * yang sudah ada.
 */
class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::active()
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->active()->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        return CategoryResource::collection($categories);
    }
}
