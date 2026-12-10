<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicServiceCategoryResource;
use App\Models\PublicServiceCategory;

/**
 * GET /api/public-services/categories — PUBLIK tanpa token
 * (docs/phase3-progress.md Tahap 2). Membawa `is_emergency` supaya
 * halaman darurat web bisa memfilter tanpa daftar slug hardcode
 * (§0.8).
 */
class PublicServiceCategoryController extends Controller
{
    public function index()
    {
        $categories = PublicServiceCategory::orderBy('sort_order')->get();

        return PublicServiceCategoryResource::collection($categories);
    }
}
