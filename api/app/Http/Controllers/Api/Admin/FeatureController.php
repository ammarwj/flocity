<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFeatureRequest;
use App\Http\Requests\Admin\UpdateFeatureRequest;
use App\Http\Resources\Admin\FeatureResource;
use App\Models\AuditLog;
use App\Models\Feature;
use Illuminate\Http\Request;

/**
 * CRUD katalog feature key admin platform (docs/phase2-progress.md
 * Tahap 3). `Feature` tidak punya sumbu kepemilikan — sama perlakuannya
 * dengan `CategoryController` (gate `plans.manage`/`plans.view` dicek
 * manual, bukan Policy terpisah, karena tidak ada permission
 * `features.*` sendiri: fitur adalah bagian dari konfigurasi paket, dan
 * `plans.manage` sudah mencakupnya — PRD §2.2 aturan 4 "paket, harga,
 * FITUR, dan batas dikelola admin").
 *
 * `key` TIDAK PERNAH diubah lewat `update()` — mengganti key memutus
 * hubungan ke `plan_features` yang sudah ada dan ke `FeatureResolver`
 * yang membacanya saat runtime.
 */
class FeatureController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeView($request);

        return FeatureResource::collection(Feature::query()->orderBy('key')->paginate(20));
    }

    public function store(StoreFeatureRequest $request)
    {
        $this->authorizeManage($request);

        $feature = Feature::create([
            'key' => $request->string('key')->toString(),
            'name' => $request->string('name')->toString(),
            'type' => $request->string('type')->toString(),
            'unit' => $request->input('unit'),
        ]);

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'feature.created',
            subjectType: 'feature',
            subjectId: $feature->id,
            changes: ['key' => $feature->key, 'type' => $feature->type],
        );

        return new FeatureResource($feature);
    }

    public function update(UpdateFeatureRequest $request, Feature $feature)
    {
        $this->authorizeManage($request);

        $old = $feature->only(['name', 'type', 'unit']);
        $feature->update($request->only(['name', 'type', 'unit']));

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'feature.updated',
            subjectType: 'feature',
            subjectId: $feature->id,
            changes: ['from' => $old, 'to' => $request->only(['name', 'type', 'unit'])],
        );

        return new FeatureResource($feature->fresh());
    }

    private function authorizeView(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('plans.view')) {
            abort(403, 'Tidak berhak melihat daftar fitur.');
        }
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('plans.manage')) {
            abort(403, 'Tidak berhak mengelola fitur.');
        }
    }
}
