<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use Illuminate\Http\Request;

/**
 * Controller minimal untuk membuktikan EntityPolicy bekerja lewat HTTP
 * (tugas test #5a). `show`/`update` menerima `entity_id` dari request
 * (lewat route model binding slug) — titik IDOR klasik, dan di sinilah
 * `$this->authorize()` wajib dipanggil, bukan `where` manual.
 */
class EntityController extends Controller
{
    public function index(Request $request)
    {
        // Konteks publik: Entity::published(), tidak menyaring keanggotaan.
        return Entity::query()->published()->get(['id', 'slug', 'name', 'status']);
    }

    public function show(Request $request, Entity $entity)
    {
        $this->authorize('view', $entity);

        return $entity;
    }

    public function update(Request $request, Entity $entity)
    {
        $this->authorize('update', $entity);

        $entity->update($request->only(['name', 'short_description']));

        return $entity;
    }
}
