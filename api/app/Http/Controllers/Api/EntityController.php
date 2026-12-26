<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FeatureLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Entity\StoreEntityRequest;
use App\Http\Requests\Entity\UpdateEntityRequest;
use App\Http\Resources\EntityResource;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Services\EntitySlugService;
use App\Support\ExtraCategories;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard entitas (docs/api-contract.md §6 "Dashboard entitas").
 * Ditulis ulang dari controller minimal Phase 0 (lihat git history) —
 * `show`/`update` di sana sudah membuktikan `EntityPolicy` bekerja lewat
 * HTTP; controller ini melengkapi `index`/`store`/`publish`/`unpublish`
 * dan menukar response mentah jadi `EntityResource` (flag turunan,
 * kontrak §4).
 *
 * Setiap method yang menerima `{entity}` dari route adalah calon IDOR —
 * `$this->authorize()` lewat `EntityPolicy` di SETIAP satu, tidak ada
 * `where('user_id', ...)` manual (CLAUDE.md invarian isolasi
 * antarentitas). `index()` adalah satu-satunya yang tidak authorize per
 * baris karena sumbernya sudah `User::accessibleEntities()` — scope,
 * bukan filter after-the-fact.
 */
class EntityController extends Controller
{
    public function __construct(
        private readonly EntitySlugService $slugService,
    ) {}

    /**
     * GET /api/entities — "entitas yang bisa diakses pemanggil"
     * (kontrak §6; PRD §3.3 one-account-multiple-entities). TIDAK
     * memakai `Entity::published()` (itu konteks publik, lihat
     * `DirectoryController`) — scope-nya `accessibleEntities()`,
     * PENJAWAB TUNGGAL yang sama dipakai `EntityIsolationTest`.
     */
    public function index(Request $request): JsonResponse
    {
        $entities = $request->user()
            ->accessibleEntities()
            ->with(['primaryCategory', 'entityVerification'])
            ->orderByDesc('created_at')
            ->paginate(20);

        return EntityResource::collection($entities)->response();
    }

    /**
     * POST /api/entities — pembuatnya jadi `owner` (kontrak §6).
     * Transaksi tunggal: baris `entities` + baris `entity_members`
     * (owner, `accepted_at` terisi — pembuat tidak pernah berstatus
     * undangan tertunda untuk entitasnya sendiri) dibuat bersama,
     * supaya tidak ada jendela waktu entitas ada tanpa pemilik.
     */
    public function store(StoreEntityRequest $request): JsonResponse
    {
        $this->authorize('create', Entity::class);

        $user = $request->user();
        $category = Category::where('slug', $request->string('category')->toString())->firstOrFail();

        $entity = DB::transaction(function () use ($request, $user, $category) {
            $entity = Entity::create([
                'slug' => $this->slugService->unique($request->string('name')->toString()),
                'name' => $request->string('name')->toString(),
                'primary_category_id' => $category->id,
                'short_description' => $request->input('short_description'),
                'status' => 'draft',
                'created_by' => $user->id,
            ]);

            $ownerRole = EntityRole::where('slug', 'owner')->firstOrFail();

            EntityMember::create([
                'entity_id' => $entity->id,
                'user_id' => $user->id,
                'entity_role_id' => $ownerRole->id,
                'accepted_at' => now(),
            ]);

            return $entity;
        });

        return (new EntityResource($entity->load(['primaryCategory', 'entityVerification'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/entities/{ulid|slug}. 403 (bukan 404) — konteks
     * dashboard, pemanggil berhak TAHU entitas itu ada tapi bukan
     * miliknya (kontrak §2 "403 vs 404 adalah keputusan kebocoran
     * informasi").
     */
    public function show(Request $request, Entity $entity): EntityResource
    {
        $this->authorize('view', $entity);

        // `entityMedia.mediaFile`: galeri/logo/cover tersimpan untuk anggota
        // (lihat `EntityResource`). Hanya di `show` — bukan di daftar.
        return new EntityResource($entity->load(['primaryCategory', 'categories', 'entityVerification', 'entityMedia.mediaFile', 'entityDetail', 'entityPromo.mediaFile']));
    }

    /**
     * PUT /api/entities/{ulid|slug}. Slug diturunkan OTOMATIS dari nama
     * baru (CLAUDE.md invarian "slug profil stabil") — slug lama
     * diarsipkan ke `entity_slugs` SEBELUM ditimpa, dan HANYA kalau
     * slug barunya benar-benar berbeda (nama yang hanya beda huruf
     * besar/kecil tidak memicu arsip slug baru yang sia-sia).
     */
    public function update(UpdateEntityRequest $request, Entity $entity): EntityResource
    {
        $this->authorize('update', $entity);

        DB::transaction(function () use ($request, $entity) {
            if ($request->filled('name') && $request->string('name')->toString() !== $entity->name) {
                $newName = $request->string('name')->toString();
                $newSlug = $this->slugService->unique($newName, $entity->id);

                if ($newSlug !== $entity->slug) {
                    $this->slugService->archive($entity);
                    $entity->slug = $newSlug;
                }

                $entity->name = $newName;
            }

            if ($request->has('category')) {
                $category = Category::where('slug', $request->string('category')->toString())->firstOrFail();
                $entity->primary_category_id = $category->id;
            }

            if ($request->has('short_description')) {
                $entity->short_description = $request->input('short_description');
            }

            $entity->save();

            if ($request->has('extra_categories') && ! ExtraCategories::replace($entity, $request->input('extra_categories'))) {
                $limit = ExtraCategories::allowance($entity) + 1;

                throw new FeatureLimitException(
                    $limit > 1
                        ? "Paket Anda mencakup {$limit} kategori, termasuk kategori utama."
                        : 'Paket Anda hanya mencakup satu kategori. Tingkatkan paket untuk menambah.',
                    ExtraCategories::FEATURE,
                    $limit,
                );
            }

            // Kategori utama yang baru tidak boleh tercatat dua kali.
            $entity->categories()->detach($entity->primary_category_id);
        });

        return new EntityResource($entity->fresh(['primaryCategory', 'entityVerification']));
    }

    /**
     * POST /api/entities/{ulid}/publish — butuh `entity.publish`
     * (kontrak §6). Publikasi WAJIB masuk audit log beserta aktornya
     * (CLAUDE.md "Audit log"; kontrak §8).
     */
    public function publish(Request $request, Entity $entity): EntityResource|JsonResponse
    {
        $this->authorize('publish', $entity);

        // Yang menayangkan harus bisa dihubungi (keputusan user 2026-12-26).
        // Hanya di sini: menyunting draf dan profil yang sudah tayang tidak
        // terpengaruh. Web membaca `code`, bukan pesannya.
        if (! $request->user()->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Konfirmasi email Anda dulu untuk memublikasikan profil.',
                'code' => 'email_verification_required',
            ], 403);
        }

        $oldStatus = $this->changePublication($entity, 'published');

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'entity.published',
            subjectType: 'entity',
            subjectId: $entity->id,
            changes: ['from' => $oldStatus, 'to' => 'published'],
            ipHash: $this->ipHash($request),
        );

        return new EntityResource($entity->fresh(['primaryCategory', 'entityVerification']));
    }

    /**
     * Mengembalikan status sebelumnya. Entitas yang ditangguhkan admin
     * ditolak di DUA arah: "batalkan publikasi" yang lolos akan mengganti
     * `suspended` jadi `unpublished`, dan sesudah itu publikasi terbuka lagi.
     * Baris dikunci supaya penangguhan yang datang bersamaan tidak tertimpa.
     */
    private function changePublication(Entity $entity, string $status): string
    {
        return DB::transaction(function () use ($entity, $status): string {
            $locked = Entity::query()->lockForUpdate()->findOrFail($entity->id);

            if ($locked->status === 'suspended') {
                throw new HttpResponseException(response()->json([
                    'message' => 'Profil ini sedang ditangguhkan admin Flocity.',
                    'code' => 'entity_suspended',
                ], 403));
            }

            $oldStatus = $locked->status;
            $locked->update($status === 'published'
                ? ['status' => $status, 'published_at' => $locked->published_at ?? now()]
                : ['status' => $status]);

            return $oldStatus;
        });
    }

    /**
     * POST /api/entities/{ulid}/unpublish (kontrak §6). Sama gerbang
     * wewenang dengan publish — `entity.publish` adalah izin "mengatur
     * status publikasi" (dua arah), bukan dua izin terpisah.
     */
    public function unpublish(Request $request, Entity $entity): EntityResource
    {
        $this->authorize('publish', $entity);

        $oldStatus = $this->changePublication($entity, 'unpublished');

        AuditLog::record(
            actorId: $request->user()->id,
            actorType: 'user',
            action: 'entity.unpublished',
            subjectType: 'entity',
            subjectId: $entity->id,
            changes: ['from' => $oldStatus, 'to' => 'unpublished'],
            ipHash: $this->ipHash($request),
        );

        return new EntityResource($entity->fresh(['primaryCategory', 'entityVerification']));
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash('sha256', $ip) : null;
    }
}
