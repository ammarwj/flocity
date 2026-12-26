<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Form\StoreFormRequest;
use App\Http\Requests\Form\SyncFieldsRequest;
use App\Http\Requests\Form\UpdateFormRequest;
use App\Http\Resources\EntityFormResource;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Services\EntityFormService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Perancang formulir — DASHBOARD pengelola (Phase 4 Tahap 5,
 * docs/phase4-progress.md). Gate wewenang SATU-SATUNYA
 * `EntityFormPolicy` (`entity.forms.manage`) lewat `$this->authorize()`;
 * gate PAKET (`custom_forms`, `form_fields_max`) di
 * `EntityFormService`. Controller ini TIDAK menyentuh `form_submissions`
 * sama sekali — itu `FormSubmissionController`, gerbang yang berbeda.
 */
class EntityFormController extends Controller
{
    public function __construct(private readonly EntityFormService $forms) {}

    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    private function resolveForm(Entity $entity, string $formUlid): EntityForm
    {
        $form = EntityForm::where('entity_id', $entity->id)
            ->where('ulid', $formUlid)
            ->firstOrFail();

        $form->setRelation('entity', $entity);

        return $form;
    }

    public function index(string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('viewAny', [EntityForm::class, $entity]);

        $forms = $entity->entityForms()->with('fields')->orderBy('id')->get();
        $forms->each(fn (EntityForm $f) => $f->setRelation('entity', $entity));

        return EntityFormResource::collection($forms)->response();
    }

    public function store(StoreFormRequest $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('create', [EntityForm::class, $entity]);

        $form = $this->forms->create($entity, $request->user(), $request->validated());
        // Default kolom (`is_active`) tidak ikut di model sesudah insert.
        $form->refresh()->load('fields');
        $form->setRelation('entity', $entity);

        return (new EntityFormResource($form))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Formulir kontak sederhana: satu saklar, `is_active`. */
    public function contact(Request $request, string $ulid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);

        $this->authorize('create', [EntityForm::class, $entity]);

        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $form = $this->forms->setContactForm($entity, $request->user(), (bool) $active);
        $form->setRelation('entity', $entity);

        return (new EntityFormResource($form->load('fields')))->response()->setStatusCode(Response::HTTP_OK);
    }

    public function update(UpdateFormRequest $request, string $ulid, string $formUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $form = $this->resolveForm($entity, $formUlid);

        $this->authorize('update', $form);

        $this->forms->update($form, $request->user(), $request->validated());

        return (new EntityFormResource($form->load('fields')))->response();
    }

    public function destroy(string $ulid, string $formUlid): Response
    {
        $entity = $this->resolveEntity($ulid);
        $form = $this->resolveForm($entity, $formUlid);

        $this->authorize('delete', $form);

        $this->forms->delete($form, request()->user());

        return response()->noContent();
    }

    public function fields(SyncFieldsRequest $request, string $ulid, string $formUlid): JsonResponse
    {
        $entity = $this->resolveEntity($ulid);
        $form = $this->resolveForm($entity, $formUlid);

        $this->authorize('update', $form);

        $this->forms->syncFields($form, $request->user(), $request->validated('fields'));

        return (new EntityFormResource($form->load('fields')))->response();
    }
}
