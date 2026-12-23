<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FooterLinkResource;
use App\Models\FooterLink;

/**
 * GET /api/footer-links: tautan footer yang terbit, PUBLIK tanpa token.
 * Footer tampil di setiap halaman publik, termasuk untuk pengunjung yang
 * belum punya akun dan justru sedang mencari cara menghubungi Flocity.
 *
 * Tanpa paginasi: daftar pendek yang selalu dibaca utuh.
 */
class FooterLinkController extends Controller
{
    public function index()
    {
        return FooterLinkResource::collection(
            FooterLink::query()->published()->inDisplayOrder()->get()
        );
    }
}
