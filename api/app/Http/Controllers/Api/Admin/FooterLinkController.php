<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFooterLinkRequest;
use App\Http\Requests\Admin\UpdateFooterLinkRequest;
use App\Http\Resources\Admin\AdminFooterLinkResource;
use App\Models\FooterLink;
use Illuminate\Http\Request;

/**
 * CRUD tautan footer. Gate `footer_links.manage` dicek manual, pola yang
 * sama dengan `Admin\FaqController`: baris ini tidak punya sumbu
 * kepemilikan sama sekali.
 *
 * DELETE disediakan karena tidak ada baris lain yang menunjuk ke sini.
 * Untuk menyembunyikan sementara, `is_published = false`.
 */
class FooterLinkController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        return AdminFooterLinkResource::collection(
            FooterLink::query()->inDisplayOrder()->get()
        );
    }

    public function store(StoreFooterLinkRequest $request)
    {
        $this->authorizeManage($request);

        $link = FooterLink::create($this->attributes($request));

        return new AdminFooterLinkResource($link);
    }

    public function update(UpdateFooterLinkRequest $request, FooterLink $footerLink)
    {
        $this->authorizeManage($request);

        $footerLink->update($this->attributes($request));

        return new AdminFooterLinkResource($footerLink->fresh());
    }

    public function destroy(Request $request, FooterLink $footerLink)
    {
        $this->authorizeManage($request);

        $footerLink->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(StoreFooterLinkRequest $request): array
    {
        $label = trim((string) $request->input('label', ''));

        return [
            'type' => $request->string('type')->toString(),
            'value' => trim($request->string('value')->toString()),
            'label' => $label === '' ? null : $label,
            'sort_order' => $request->integer('sort_order', 0),
            'is_published' => $request->boolean('is_published', true),
        ];
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('footer_links.manage')) {
            abort(403, 'Tidak berhak mengelola tautan footer.');
        }
    }
}
