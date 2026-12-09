<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePlanRequest;
use App\Http\Requests\Admin\SyncPlanFeaturesRequest;
use App\Http\Requests\Admin\UpdatePlanRequest;
use App\Http\Resources\Admin\PlanResource;
use App\Models\Plan;
use App\Services\PlanConfigurationService;
use Illuminate\Http\Request;

/**
 * CRUD paket admin platform — "tanpa deploy" (PRD §2.2 aturan 4,
 * docs/phase2-progress.md Tahap 3). Gate lewat `PlanPolicy`
 * (`plans.view`/`plans.manage`), TIDAK PERNAH `$role->slug ===
 * 'admin'`. Penulisan sesungguhnya ke `plans`/`plan_features` SELALU
 * lewat `PlanConfigurationService` (satu-satunya penulis + satu-satunya
 * pemanggil audit log untuk perubahan paket) — controller ini tidak
 * menyentuh `Plan::create()`/`update()` langsung.
 */
class PlanController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Plan::class);

        $query = Plan::query()->with('features');

        return PlanResource::collection($query->orderBy('sort_order')->paginate(20));
    }

    public function store(StorePlanRequest $request, PlanConfigurationService $service)
    {
        $this->authorize('create', Plan::class);

        $plan = $service->createPlan($request->user(), $request->only([
            'slug', 'name', 'description', 'price_monthly', 'price_yearly',
            'is_active', 'is_default', 'sort_order',
        ]));

        return new PlanResource($plan->load('features'));
    }

    public function update(UpdatePlanRequest $request, Plan $plan, PlanConfigurationService $service)
    {
        $this->authorize('update', $plan);

        $plan = $service->updatePlan($request->user(), $plan, $request->only([
            'slug', 'name', 'description', 'price_monthly', 'price_yearly',
            'is_active', 'is_default', 'sort_order',
        ]));

        return new PlanResource($plan->load('features'));
    }

    /**
     * Sync fitur satu paket — "admin menambah/mengubah paket, harga,
     * fitur, dan batas tanpa deploy" (acceptance Phase 2, CLAUDE.md).
     * `FeatureResolver` membaca `plan_features` langsung dari DB setiap
     * request, jadi perubahan di sini terlihat di
     * `GET /api/entities/{ulid}` pada request BERIKUTNYA tanpa
     * restart, tanpa `config:clear`.
     */
    public function syncFeatures(SyncPlanFeaturesRequest $request, Plan $plan, PlanConfigurationService $service)
    {
        $this->authorize('syncFeatures', $plan);

        $plan = $service->syncFeatures($request->user(), $plan, $request->input('features', []));

        return new PlanResource($plan->load('features'));
    }
}
