<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\UpdateEntityLinksRequest;
use App\Http\Resources\EntityLinkResource;
use App\Models\Entity;
use App\Models\EntityLink;
use Illuminate\Support\Facades\DB;

/**
 * GET/PUT /api/entities/{ulid}/links (docs/api-contract.md §6: "kontak
 * & media sosial"). Gate sama dengan location: `EntityPolicy::update()`
 * (`entity.profile.manage`) — kontak adalah bagian profil (PRD §6.4
 * "mengelola kontak", "mengelola media sosial").
 *
 * `update()` mengganti SELURUH daftar link sekali jalan (replace, bukan
 * patch satu baris) — lihat docblock `UpdateEntityLinksRequest`.
 * Dibungkus transaksi supaya tidak ada jendela di mana link lama sudah
 * terhapus tapi yang baru belum tersimpan.
 */
class EntityLinkController extends Controller
{
    public function show(Entity $entity)
    {
        $this->authorize('update', $entity);

        return EntityLinkResource::collection(
            $entity->entityLinks()->orderBy('sort_order')->get()
        );
    }

    public function update(UpdateEntityLinksRequest $request, Entity $entity)
    {
        $this->authorize('update', $entity);

        DB::transaction(function () use ($request, $entity): void {
            $entity->entityLinks()->delete();

            foreach ($request->input('links', []) as $index => $link) {
                EntityLink::create([
                    'entity_id' => $entity->id,
                    'type' => $link['type'],
                    'value' => $link['value'],
                    'label' => $link['label'] ?? null,
                    'sort_order' => $index,
                ]);
            }
        });

        return EntityLinkResource::collection(
            $entity->entityLinks()->orderBy('sort_order')->get()
        );
    }
}
