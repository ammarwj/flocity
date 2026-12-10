<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PublicServiceCategory\StoreRequest;
use App\Http\Requests\Admin\PublicServiceCategory\UpdateRequest;
use App\Http\Resources\PublicServiceCategoryResource;
use App\Models\PublicServiceCategory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dashboard admin — kategori layanan publik (docs/phase3-progress.md
 * Tahap 3). `PublicServiceCategory` tidak punya Policy sendiri — gate
 * `public_services.manage` dicek manual, sama pola dengan
 * `Admin\CategoryController` (kategori entitas).
 */
class PublicServiceCategoryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        return PublicServiceCategoryResource::collection(
            PublicServiceCategory::orderBy('sort_order')->get()
        );
    }

    public function store(StoreRequest $request)
    {
        $this->authorizeManage($request);

        $category = PublicServiceCategory::create([
            'slug' => $request->string('slug')->toString(),
            'name' => $request->string('name')->toString(),
            'icon' => $request->input('icon'),
            'sort_order' => $request->integer('sort_order', 0),
            'is_emergency' => $request->boolean('is_emergency', false),
        ]);

        return (new PublicServiceCategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(UpdateRequest $request, PublicServiceCategory $publicServiceCategory)
    {
        $this->authorizeManage($request);

        $publicServiceCategory->update($request->only(['slug', 'name', 'icon', 'sort_order', 'is_emergency']));

        return new PublicServiceCategoryResource($publicServiceCategory->fresh());
    }

    /**
     * `category_id` di `public_services` punya `restrictOnDelete` —
     * menghapus kategori yang masih dipakai melempar `QueryException`
     * (SQLSTATE 23503, foreign_key_violation). Ditangkap di sini dan
     * dibalas 422 + field dengan pesan manusiawi — BUKAN dibiarkan
     * jadi 500 (CLAUDE.md "Keamanan"; pelajaran Phase 2 Tahap 4: 500
     * pada aksi yang penyerang/operator bisa picu membocorkan isi
     * perut aplikasi).
     *
     * `DB::transaction()` di sini bukan hiasan: PostgreSQL mengabaikan
     * SELURUH koneksi sesudah satu `QueryException` sampai ada
     * ROLLBACK — tanpa savepoint (yang `DB::transaction()` buat
     * otomatis saat sudah di dalam transaksi), request berikutnya di
     * koneksi yang sama ikut gagal dengan "current transaction is
     * aborted", bukan 422 yang bersih.
     */
    public function destroy(Request $request, PublicServiceCategory $publicServiceCategory)
    {
        $this->authorizeManage($request);

        try {
            DB::transaction(fn () => $publicServiceCategory->delete());
        } catch (QueryException $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw ValidationException::withMessages([
                    'category' => ['Kategori masih dipakai oleh layanan publik, tidak dapat dihapus.'],
                ]);
            }

            throw $e;
        }

        return response()->noContent();
    }

    private function isForeignKeyViolation(QueryException $e): bool
    {
        // 23503 = foreign_key_violation (PostgreSQL). Dicocokkan dari
        // SQLSTATE, bukan teks pesan — teks berubah antar versi driver
        // (pola sama dengan `InvoiceService::isUniqueViolation()`).
        return $e->getCode() === '23503';
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('public_services.manage')) {
            abort(403, 'Tidak berhak mengelola kategori layanan publik.');
        }
    }
}
