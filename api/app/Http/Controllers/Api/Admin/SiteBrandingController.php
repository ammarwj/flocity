<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSiteBrandingImageRequest;
use App\Http\Resources\SiteBrandingResource;
use App\Services\SiteBrandingService;
use Illuminate\Http\Request;

/**
 * Logo & favicon situs, diganti tanpa deploy.
 *
 * SUPER ADMIN SAJA, bukan izin yang bisa diberikan ke admin: logo tampil
 * di setiap halaman untuk setiap pengunjung, jadi mengubahnya setara
 * dengan mengubah identitas platform. Pola guard-nya sama dengan
 * `PaymentSettingsController`.
 *
 * `{asset}` dibatasi `logo|favicon` di route; nilai lain 404 sebelum
 * sampai ke sini.
 */
class SiteBrandingController extends Controller
{
    public function show(Request $request, SiteBrandingService $branding): SiteBrandingResource
    {
        $this->authorizeSuperAdmin($request);

        return new SiteBrandingResource($branding->current());
    }

    public function store(StoreSiteBrandingImageRequest $request, string $asset, SiteBrandingService $branding): SiteBrandingResource
    {
        $this->authorizeSuperAdmin($request);

        $branding->replace($asset, $request->file('file'), $request->user(), $this->ipHash($request));

        return new SiteBrandingResource($branding->current());
    }

    public function destroy(Request $request, string $asset, SiteBrandingService $branding): SiteBrandingResource
    {
        $this->authorizeSuperAdmin($request);

        $branding->remove($asset, $request->user(), $this->ipHash($request));

        return new SiteBrandingResource($branding->current());
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        if (! $request->user()?->hasPlatformRole('super_admin')) {
            abort(403, 'Hanya super admin yang dapat mengubah logo dan favicon.');
        }
    }
}
