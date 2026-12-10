<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicServiceReport\StoreRequest;
use App\Models\PublicService;
use App\Models\PublicServiceReport;
use App\Models\PublicServiceSlug;
use Illuminate\Http\JsonResponse;

/**
 * Laporan warga "nomor ini salah" (docs/phase3-progress.md Tahap 6).
 * ANONIM, tanpa token — `store` saja ada di sini, SENGAJA tidak ada
 * `index`/`show` di controller publik ini maupun di rute manapun yang
 * tidak berada di belakang `EnsurePlatformStaff` (§Tahap 6: "tidak ada
 * endpoint publik yang membaca laporan, termasuk hitungannya").
 */
class PublicServiceReportController extends Controller
{
    /**
     * POST /api/public-services/{slug}/reports — `throttle:3,10` di
     * route. Menerima slug AKTIF maupun slug yang sudah diarsipkan
     * (sama pola toleransi dengan `PublicServiceController::show()`),
     * supaya laporan dari URL lama yang beredar lewat spanduk/stiker
     * tetap tersambung ke layanan yang benar.
     *
     * Respons konfirmasi TIDAK menyertakan `ulid` laporan — tidak ada
     * pegangan bagi pelapor (atau siapa pun) untuk menebak/membaca
     * laporan lain.
     */
    public function store(StoreRequest $request, string $slug): JsonResponse
    {
        $service = PublicService::published()->where('slug', $slug)->first();

        if (! $service) {
            $archived = PublicServiceSlug::where('slug', $slug)->with('publicService')->first();

            if ($archived?->publicService?->is_published) {
                $service = $archived->publicService;
            }
        }

        if (! $service) {
            abort(404, 'Layanan tidak ditemukan atau belum dipublikasikan.');
        }

        PublicServiceReport::create([
            'public_service_id' => $service->id,
            'issue_type' => $request->validated('issue_type'),
            'message' => $request->validated('message'),
            'reporter_name' => $request->validated('reporter_name'),
            'reporter_contact' => $request->validated('reporter_contact'),
            'ip_hash' => $this->ipHash($request),
        ]);

        return response()->json([
            'message' => 'Laporan Anda telah diterima. Terima kasih telah membantu memperbaiki data layanan ini.',
        ], 201);
    }

    /**
     * HMAC bergaram `config('app.key')`, BUKAN `hash('sha256', $ip)`
     * polos — audit `qa` 2026-12-10. SHA-256 tanpa garam dari input
     * berpanjang kecil (alamat IP) dapat dibalik lewat tabel pelangi
     * ("rainbow table") seluruh ruang alamat IPv4/IPv6 yang realistis;
     * HMAC dengan kunci rahasia aplikasi menutup itu. `APP_KEY` dipilih
     * karena project ini tidak punya kunci rahasia khusus untuk tujuan
     * ini — jangan taruh nilai garam literal di repo.
     */
    private function ipHash(StoreRequest $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }
}
