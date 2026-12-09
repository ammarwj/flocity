<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanPublicResource;
use App\Models\Plan;

/**
 * GET /api/plans — daftar paket aktif, PUBLIK tanpa token
 * (docs/api-contract.md §6; docs/phase2-progress.md Tahap 3 → Tahap 8
 * prasyarat). Prasyarat halaman harga publik `/paket`: orang membaca
 * paket & fitur sebelum mendaftar, jadi endpoint ini sengaja di luar
 * grup `auth:api` mana pun — sama alasan `CategoryController` (`Api`,
 * bukan `Api\Admin`).
 *
 * Hanya `Plan::active()` yang muncul — paket yang admin matikan hilang
 * dari daftar publik, tapi entitas yang sedang berlangganan padanya
 * tetap mempertahankan fiturnya lewat `FeatureResolver` (tidak disentuh
 * di sini sama sekali).
 */
class PlanController extends Controller
{
    public function index()
    {
        $plans = Plan::active()
            ->with('features')
            ->orderBy('sort_order')
            ->get();

        return PlanPublicResource::collection($plans);
    }
}
