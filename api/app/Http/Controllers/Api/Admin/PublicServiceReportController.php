<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PublicServiceReport\HandleRequest;
use App\Http\Resources\Admin\PublicServiceReportResource;
use App\Models\PublicServiceReport;
use App\Services\PublicServiceReportService;
use App\Support\QueryParam;
use Illuminate\Http\Request;

/**
 * Dashboard admin — antrean moderasi laporan warga
 * (docs/phase3-progress.md Tahap 6). Gerbang pertama di route:
 * `auth:api` + `platform.staff` (`EnsurePlatformStaff`). Gerbang kedua:
 * `PublicServiceReportPolicy` — `public_services.manage`, BUKAN
 * permission baru, BUKAN `publish` (menindak laporan tidak
 * menerbitkan apa pun).
 *
 * TIDAK PERNAH menulis ke `PublicService` di controller ini — satu-
 * satunya penulis status laporan adalah `PublicServiceReportService`.
 */
class PublicServiceReportController extends Controller
{
    /**
     * GET /api/admin/public-service-reports — `?status=`,
     * `?public_service=` (ulid ATAU slug layanan).
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', PublicServiceReport::class);

        $query = PublicServiceReport::query()->with(['publicService', 'handler']);

        if ($status = QueryParam::string($request, 'status')) {
            $query->where('status', $status);
        }

        if ($identifier = QueryParam::string($request, 'public_service')) {
            $query->whereHas('publicService', function ($q) use ($identifier): void {
                $q->where('ulid', $identifier)->orWhere('slug', $identifier);
            });
        }

        $reports = $query->orderBy('status')->orderBy('created_at')->paginate(20);

        return PublicServiceReportResource::collection($reports)->response();
    }

    public function show(PublicServiceReport $publicServiceReport)
    {
        $this->authorize('view', $publicServiceReport);

        return new PublicServiceReportResource(
            $publicServiceReport->load(['publicService', 'handler'])
        );
    }

    /**
     * POST /api/admin/public-service-reports/{ulid}/handle —
     * `status` wajib `resolved`/`rejected`. `handled_by` SELALU
     * `request()->user()` yang DILEWATKAN sebagai aktor ke service;
     * payload TIDAK PERNAH dibaca untuk `handled_by` (lihat docblock
     * `HandleRequest`).
     */
    public function handle(HandleRequest $request, PublicServiceReport $publicServiceReport, PublicServiceReportService $service)
    {
        $this->authorize('handle', $publicServiceReport);

        $service->handle(
            $publicServiceReport,
            $request->user(),
            $request->validated('status'),
            $request->validated('admin_note'),
        );

        return new PublicServiceReportResource(
            $publicServiceReport->fresh()->load(['publicService', 'handler'])
        );
    }
}
