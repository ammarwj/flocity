<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Form\DeleteSubmissionsRequest;
use App\Http\Requests\Form\ExportSubmissionsRequest;
use App\Http\Resources\FormSubmissionDetailResource;
use App\Http\Resources\FormSubmissionListResource;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\FormSubmission;
use App\Services\FormSubmissionExportService;
use App\Services\FormSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kiriman formulir — DASHBOARD, data pribadi warga (Phase 4 Tahap 5,
 * §0.5, §0.0f). Dua gerbang yang SENGAJA berbeda jenis:
 *   - BACA   → izin per-anggota `entity.forms.submissions.view`
 *   - HAPUS  → KEPEMILIKAN (owner), bukan izin
 * Ekspor memakai gerbang yang sama dengan HAPUS (owner).
 * Semuanya di `FormSubmissionPolicy`; tidak ada `if` role di sini.
 *
 * Tidak ada endpoint publik yang membaca kiriman. EKSPOR CSV ada
 * (keputusan user 2026-12-17) dan digerbangi kepemilikan, sama seperti
 * hapus.
 */
class FormSubmissionController extends Controller
{
    public function __construct(
        private readonly FormSubmissionService $submissions,
        private readonly FormSubmissionExportService $exports,
    ) {}

    private function resolveForm(string $ulid, string $formUlid): EntityForm
    {
        $entity = Entity::where('ulid', $ulid)->firstOrFail();

        $form = EntityForm::where('entity_id', $entity->id)
            ->where('ulid', $formUlid)
            ->firstOrFail();

        $form->setRelation('entity', $entity);

        return $form;
    }

    /**
     * GET /api/entities/{ulid}/forms/{formUlid}/submissions — hanya
     * kiriman formulir INI (isolasi lintas-formulir), terbaru dulu,
     * tanpa isi (lihat `FormSubmissionListResource`).
     */
    public function index(string $ulid, string $formUlid): JsonResponse
    {
        $form = $this->resolveForm($ulid, $formUlid);

        $this->authorize('viewAny', [FormSubmission::class, $form]);

        $page = FormSubmission::where('form_id', $form->id)
            ->where('entity_id', $form->entity_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20);

        return FormSubmissionListResource::collection($page)->response();
    }

    /**
     * GET /api/submissions/{ulid}. Isolasi dari `entity_id` BARIS
     * kiriman, bukan dari URL. ULID tak dikenal 404; kiriman milik
     * entitas yang bukan hak pemanggil 403 (konteks dashboard).
     */
    public function show(string $ulid): JsonResponse
    {
        $submission = FormSubmission::where('ulid', $ulid)->with(['form', 'entity'])->firstOrFail();

        $this->authorize('view', $submission);

        return (new FormSubmissionDetailResource($submission))->response();
    }

    /**
     * DELETE /api/submissions/{ulid} — OWNER saja.
     */
    public function destroy(Request $request, string $ulid): Response
    {
        $submission = FormSubmission::where('ulid', $ulid)->with('entity')->firstOrFail();

        $this->authorize('delete', $submission);

        $this->submissions->delete($submission, $request->user());

        return response()->noContent();
    }

    /**
     * DELETE /api/entities/{ulid}/forms/{formUlid}/submissions —
     * hapus sekaligus, gate dan penulis SAMA dengan satu-satu.
     */
    public function destroyMany(DeleteSubmissionsRequest $request, string $ulid, string $formUlid): Response
    {
        $form = $this->resolveForm($ulid, $formUlid);

        $this->authorize('deleteMany', [FormSubmission::class, $form]);

        $this->submissions->deleteMany($form, $request->validated('submissions'), $request->user());

        return response()->noContent();
    }

    /**
     * GET /api/entities/{ulid}/forms/{formUlid}/submissions/export —
     * unduh CSV, OWNER saja. `from`/`to` opsional. Audit log + jumlah
     * baris ditulis service sebelum berkas dikirim.
     */
    public function export(ExportSubmissionsRequest $request, string $ulid, string $formUlid): StreamedResponse
    {
        $form = $this->resolveForm($ulid, $formUlid);

        $this->authorize('export', [FormSubmission::class, $form]);

        return $this->exports->export(
            $form,
            $request->user(),
            $request->validated('from'),
            $request->validated('to'),
            $request->ip(),
        );
    }
}
