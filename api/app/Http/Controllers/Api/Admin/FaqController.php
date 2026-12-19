<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFaqRequest;
use App\Http\Requests\Admin\UpdateFaqRequest;
use App\Http\Resources\Admin\AdminFaqResource;
use App\Models\Faq;
use Illuminate\Http\Request;

/**
 * CRUD FAQ admin (PRD §8.7). Gate `faqs.manage` dicek manual, bukan
 * lewat Policy — `Faq` tidak punya sumbu kepemilikan sama sekali, sama
 * perlakuannya dengan `Admin\CategoryController`.
 *
 * DELETE disediakan, berbeda dari kategori: FAQ tidak direferensikan
 * baris lain (nol foreign key menunjuk ke sini), jadi menghapus
 * pertanyaan yang salah tidak meninggalkan apa pun yang menggantung.
 * Untuk menyembunyikan sementara, `is_published = false` yang dipakai.
 */
class FaqController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        return AdminFaqResource::collection(
            Faq::query()->inDisplayOrder()->get()
        );
    }

    public function store(StoreFaqRequest $request)
    {
        $this->authorizeManage($request);

        $faq = Faq::create([
            'question' => $request->string('question')->toString(),
            'answer' => $request->string('answer')->toString(),
            'sort_order' => $request->integer('sort_order', 0),
            'is_published' => $request->boolean('is_published', true),
        ]);

        return new AdminFaqResource($faq);
    }

    public function update(UpdateFaqRequest $request, Faq $faq)
    {
        $this->authorizeManage($request);

        $faq->update($request->only(['question', 'answer', 'sort_order', 'is_published']));

        return new AdminFaqResource($faq->fresh());
    }

    public function destroy(Request $request, Faq $faq)
    {
        $this->authorizeManage($request);

        $faq->delete();

        return response()->noContent();
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('faqs.manage')) {
            abort(403, 'Tidak berhak mengelola FAQ.');
        }
    }
}
