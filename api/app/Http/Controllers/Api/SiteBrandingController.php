<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SiteBrandingResource;
use App\Services\SiteBrandingService;

/**
 * GET /api/site-branding — logo & favicon yang tampil di setiap halaman.
 * PUBLIK tanpa token: pengunjung anonim melihat logo yang sama.
 */
class SiteBrandingController extends Controller
{
    public function show(SiteBrandingService $branding): SiteBrandingResource
    {
        return new SiteBrandingResource($branding->current());
    }
}
