<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\UpdateEntityLocationRequest;
use App\Http\Resources\EntityLocationResource;
use App\Models\District;
use App\Models\Entity;
use App\Models\EntityLocation;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;

/**
 * GET/PUT /api/entities/{ulid}/location (docs/api-contract.md §6).
 * Gate SATU-SATUNYA: `EntityPolicy::update()` (`entity.profile.manage`)
 * — lokasi adalah bagian profil (PRD §6.4 "mengelola alamat"), tidak
 * punya Policy sendiri karena tidak punya pertanyaan wewenang yang
 * berbeda dari mengubah profil lainnya.
 *
 * `{ulid}` di route di-resolve via `Entity::resolveRouteBindingQuery()`
 * yang sudah menerima slug ATAU ulid — konsisten dengan
 * `EntityController`, bukan jalur resolusi baru.
 */
class EntityLocationController extends Controller
{
    public function show(Entity $entity): EntityLocationResource
    {
        $this->authorize('update', $entity);

        $location = $entity->entityLocation()->with(['province', 'regency', 'district', 'village'])->first()
            ?? new EntityLocation(['entity_id' => $entity->id]);

        return new EntityLocationResource($location);
    }

    public function update(UpdateEntityLocationRequest $request, Entity $entity)
    {
        $this->authorize('update', $entity);

        $data = [
            'address' => $request->input('address'),
            'province_id' => $request->filled('province_code') ? Province::where('code', $request->input('province_code'))->value('id') : null,
            'regency_id' => $request->filled('regency_code') ? Regency::where('code', $request->input('regency_code'))->value('id') : null,
            'district_id' => $request->filled('district_code') ? District::where('code', $request->input('district_code'))->value('id') : null,
            'village_id' => $request->filled('village_code') ? Village::where('code', $request->input('village_code'))->value('id') : null,
        ];

        // Web lama belum mengirim field ini; tidak dikirim berarti tidak diubah.
        if ($request->has('maps_url')) {
            $data['maps_url'] = $request->validated('maps_url');
        }

        $location = EntityLocation::updateOrCreate(['entity_id' => $entity->id], $data);

        /*
         * `JsonResource::toResponse()` memberi 201 kalau model
         * `wasRecentlyCreated` — benar untuk POST, SALAH untuk PUT
         * idempotent di sini (lokasi pertama kali diisi via PUT, bukan
         * POST, karena kontrak §6 tidak punya endpoint POST terpisah
         * untuk lokasi). Dipaksa 200 eksplisit supaya semantik HTTP
         * konsisten dengan method yang dipakai klien.
         */
        return (new EntityLocationResource($location->load(['province', 'regency', 'district', 'village'])))
            ->response()
            ->setStatusCode(200);
    }
}
