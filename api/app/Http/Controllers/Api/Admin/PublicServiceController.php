<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PublicService\StoreRequest;
use App\Http\Requests\Admin\PublicService\UpdateRequest;
use App\Http\Requests\Admin\PublicService\VerifyRequest;
use App\Http\Resources\Admin\PublicServiceResource;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\Province;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\Regency;
use App\Models\Village;
use App\Services\PublicServicePublishingService;
use App\Services\PublicServiceSlugService;
use App\Services\PublicServiceVerificationService;
use App\Support\QueryParam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard admin — Layanan Publik (docs/phase3-progress.md Tahap 3).
 * Gerbang pertama di route: `auth:api` + `platform.staff`
 * (`EnsurePlatformStaff`, 403 "Hanya staf platform yang dapat
 * mengakses area ini." — pengelola entitas berhenti di sini walau
 * punya seratus entitas). Gerbang kedua: `PublicServicePolicy` per
 * method — `create`/`update`/`delete`/`verify` → `public_services.manage`,
 * `publish`/`unpublish` → `public_services.publish` (§0.2, PRD §5.6).
 *
 * `store`/`update` TIDAK PERNAH menulis `is_published`,
 * `last_verified_at`, `verified_by` — ketiganya tidak ada di rule
 * Form Request (`StoreRequest`/`UpdateRequest`) MAUPUN dibaca dari
 * `$request` di sini. Satu-satunya jalur penulisnya
 * `PublicServicePublishingService` (publish/unpublish) dan
 * `PublicServiceVerificationService` (verify) — dipanggil lewat
 * method khusus di controller ini, bukan lewat `update()`.
 */
class PublicServiceController extends Controller
{
    /**
     * GET /api/admin/public-services — termasuk DRAFT (bukan hanya
     * published, berbeda dari endpoint publik). Default diurut
     * `last_verified_at` tertua lebih dulu, `NULL` paling atas — daftar
     * "perlu verifikasi ulang" (§0.10, keputusan user 2026-12-10) ADALAH
     * urutan baris ini, bukan fitur/gerbang terpisah. Ini TIDAK PERNAH
     * mengubah satu kolom pun.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', PublicService::class);

        $query = PublicService::query()->with(['category', 'province', 'regency', 'district', 'village', 'verifier']);

        if ($request->has('published')) {
            $query->where('is_published', $request->boolean('published'));
        }

        if ($slug = QueryParam::string($request, 'category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $slug));
        }

        $services = $query
            ->orderByRaw('last_verified_at ASC NULLS FIRST')
            ->paginate(20);

        return PublicServiceResource::collection($services)->response();
    }

    public function store(StoreRequest $request, PublicServiceSlugService $slugService)
    {
        $this->authorize('create', PublicService::class);

        $category = PublicServiceCategory::where('slug', $request->string('category')->toString())->firstOrFail();

        $service = DB::transaction(function () use ($request, $category, $slugService) {
            $name = $request->string('name')->toString();

            return PublicService::create([
                'category_id' => $category->id,
                'name' => $name,
                'slug' => $slugService->unique($name),
                'description' => $request->input('description'),
                'phone' => $request->string('phone')->toString(),
                'alt_phones' => $request->input('alt_phones'),
                'website_url' => $request->input('website_url'),
                'address' => $request->input('address'),
                'source' => $request->input('source'),
                'operating_hours' => $request->input('operating_hours'),
                'province_id' => $this->resolveRegionId(Province::class, $request->input('province_code')),
                'regency_id' => $this->resolveRegionId(Regency::class, $request->input('regency_code')),
                'district_id' => $this->resolveRegionId(District::class, $request->input('district_code')),
                'village_id' => $this->resolveRegionId(Village::class, $request->input('village_code')),
            ]);
        });

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'public_service.created',
            subjectType: 'public_service',
            subjectId: $service->id,
            changes: ['name' => $service->name, 'slug' => $service->slug],
        );

        return (new PublicServiceResource($service->load(['category', 'province', 'regency', 'district', 'village'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(PublicService $publicService)
    {
        $this->authorize('view', $publicService);

        return new PublicServiceResource(
            $publicService->load(['category', 'province', 'regency', 'district', 'village', 'verifier'])
        );
    }

    /**
     * PUT /api/admin/public-services/{ulid}. Slug diturunkan OTOMATIS
     * dari nama baru sama seperti entitas (CLAUDE.md "slug profil
     * stabil") — slug lama diarsipkan ke `public_service_slugs`
     * SEBELUM ditimpa, dan hanya kalau slug barunya benar-benar
     * berbeda.
     */
    public function update(UpdateRequest $request, PublicService $publicService, PublicServiceSlugService $slugService)
    {
        $this->authorize('update', $publicService);

        $category = PublicServiceCategory::where('slug', $request->string('category')->toString())->firstOrFail();

        $original = $publicService->getOriginal();

        DB::transaction(function () use ($request, $publicService, $category, $slugService) {
            $newName = $request->string('name')->toString();

            if ($newName !== $publicService->name) {
                $newSlug = $slugService->unique($newName, $publicService->id);

                if ($newSlug !== $publicService->slug) {
                    $slugService->archive($publicService);
                    $publicService->slug = $newSlug;
                }

                $publicService->name = $newName;
            }

            $publicService->category_id = $category->id;
            $publicService->phone = $request->string('phone')->toString();

            /*
             * Field OPSIONAL hanya ditulis kalau klien benar-benar
             * mengirim kuncinya — PUT di dashboard admin bukan
             * "replace semua field selalu", sama pola dengan
             * `EntityController::update()` (`$request->has(...)`).
             * Tanpa ini, admin yang mengubah nama tanpa mengirim ulang
             * `source` diam-diam akan menghapus kelayakan terbit
             * layanan (§0.1/§0.9) — bug nyata, bukan hipotetis.
             */
            if ($request->has('description')) {
                $publicService->description = $request->input('description');
            }

            if ($request->has('alt_phones')) {
                $publicService->alt_phones = $request->input('alt_phones');
            }

            if ($request->has('website_url')) {
                $publicService->website_url = $request->input('website_url');
            }

            if ($request->has('address')) {
                $publicService->address = $request->input('address');
            }

            if ($request->has('source')) {
                $publicService->source = $request->input('source');
            }

            if ($request->has('operating_hours')) {
                $publicService->operating_hours = $request->input('operating_hours');
            }

            if ($request->has('province_code')) {
                $publicService->province_id = $this->resolveRegionId(Province::class, $request->input('province_code'));
            }

            if ($request->has('regency_code')) {
                $publicService->regency_id = $this->resolveRegionId(Regency::class, $request->input('regency_code'));
            }

            if ($request->has('district_code')) {
                $publicService->district_id = $this->resolveRegionId(District::class, $request->input('district_code'));
            }

            if ($request->has('village_code')) {
                $publicService->village_id = $this->resolveRegionId(Village::class, $request->input('village_code'));
            }

            $publicService->save();
        });

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'public_service.updated',
            subjectType: 'public_service',
            subjectId: $publicService->id,
            changes: $this->diffChanges($original, $publicService->getChanges()),
        );

        return new PublicServiceResource(
            $publicService->fresh()->load(['category', 'province', 'regency', 'district', 'village', 'verifier'])
        );
    }

    /**
     * DELETE — soft delete (CLAUDE.md §9.2 "data transaksi tidak
     * dihapus sembarangan"; `entities` soft-delete, ditiru supaya
     * konsisten). Baris tetap ada di database, hilang dari publik
     * karena `scopePublished()`/global scope `SoftDeletes` menyaringnya.
     */
    public function destroy(Request $request, PublicService $publicService)
    {
        $this->authorize('delete', $publicService);

        $publicService->delete();

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'public_service.deleted',
            subjectType: 'public_service',
            subjectId: $publicService->id,
            changes: ['name' => $publicService->name, 'slug' => $publicService->slug],
        );

        return response()->noContent();
    }

    public function publish(PublicService $publicService, PublicServicePublishingService $service)
    {
        $this->authorize('publish', $publicService);

        $service->publish($publicService, request()->user());

        return new PublicServiceResource($publicService->fresh());
    }

    public function unpublish(PublicService $publicService, PublicServicePublishingService $service)
    {
        $this->authorize('unpublish', $publicService);

        $service->unpublish($publicService, request()->user());

        return new PublicServiceResource($publicService->fresh());
    }

    public function verify(VerifyRequest $request, PublicService $publicService, PublicServiceVerificationService $service)
    {
        $this->authorize('verify', $publicService);

        $service->verify($publicService);

        return new PublicServiceResource($publicService->fresh());
    }

    /**
     * Diff generik atas atribut yang benar-benar berubah nilainya
     * (`$model->getChanges()` sesudah `save()`), bukan daftar putih
     * manual — field baru di masa depan otomatis ikut tercatat tanpa
     * perlu menyentuh baris ini. `updated_at` dikeluarkan karena ia
     * selalu "berubah" setiap save dan bukan field bisnis.
     *
     * @param  array<string, mixed>  $original  Atribut SEBELUM mutasi (`getOriginal()` dipanggil sebelum field di-set).
     * @param  array<string, mixed>  $changedAttributes  Hasil `getChanges()` sesudah `save()`.
     * @return array<string, array{before: mixed, after: mixed}>
     */
    private function diffChanges(array $original, array $changedAttributes): array
    {
        unset($changedAttributes['updated_at']);

        $diff = [];

        foreach ($changedAttributes as $key => $after) {
            $before = $original[$key] ?? null;

            if ($before === $after) {
                continue;
            }

            $diff[$key] = ['before' => $before, 'after' => $after];
        }

        return $diff;
    }

    /**
     * @param  class-string<Province|Regency|District|Village>  $model
     */
    private function resolveRegionId(string $model, ?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        return $model::where('code', $code)->value('id');
    }
}
