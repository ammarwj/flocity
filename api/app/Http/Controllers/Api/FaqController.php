<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FaqResource;
use App\Models\Faq;

/**
 * GET /api/faqs — FAQ terbit, PUBLIK tanpa token. Bantuan dasar adalah
 * informasi yang dicari orang yang BELUM punya akun ("apakah benar-benar
 * gratis?"), jadi gerbang login di sini akan menutup jawaban itu dari
 * justru orang yang menanyakannya (PRD §19 poin 3).
 *
 * Beda dari `App\Http\Controllers\Api\Admin\FaqController` (CRUD, butuh
 * `faqs.manage`) — namespace `Api` vs `Api\Admin` memisahkan keduanya
 * eksplisit, sama pola dengan `CategoryController`.
 *
 * Tanpa paginasi, sengaja: FAQ adalah daftar pendek yang dibaca utuh di
 * satu section beranda, dan halaman kedua FAQ tidak punya arti bagi
 * pengunjung.
 */
class FaqController extends Controller
{
    public function index()
    {
        return FaqResource::collection(
            Faq::query()->published()->inDisplayOrder()->get()
        );
    }
}
