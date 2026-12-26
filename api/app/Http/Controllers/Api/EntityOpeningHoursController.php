<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\UpdateOpeningHoursRequest;
use App\Models\Entity;
use App\Models\EntityDetail;
use App\Support\OpeningHours;
use Illuminate\Http\JsonResponse;

/**
 * Jam buka entitas, untuk SEMUA paket (PRD §2.1 menaruhnya di Free).
 * Satu-satunya penulis `entity_details.operating_hours`.
 */
class EntityOpeningHoursController extends Controller
{
    public function update(UpdateOpeningHoursRequest $request, string $ulid): JsonResponse
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $this->authorize('update', $entity);

        $hours = OpeningHours::normalize($request->validated('operating_hours'));
        EntityDetail::updateOrCreate(['entity_id' => $entity->id], ['operating_hours' => $hours]);

        return response()->json(['data' => ['operating_hours' => $hours]]);
    }
}
