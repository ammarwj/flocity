<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePaymentSettingsRequest;
use App\Support\MidtransFinishUrl;
use App\Support\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Setelan pembayaran yang diubah tanpa deploy. Isinya hari ini satu:
 * finish URL Snap (`MidtransFinishUrl`).
 *
 * SUPER ADMIN SAJA, bukan izin yang bisa diberikan ke admin: ini tujuan
 * setiap pembeli sesudah membayar, setara dengan perubahan role. Pola
 * guard-nya sama dengan `PermissionOverrideService`.
 *
 * URL notifikasi (webhook) SENGAJA tidak ada di sini. Salah isi di sana
 * membuat setiap pembayaran berhasil tapi tidak pernah aktif, tanpa error
 * di mana pun; ia tetap di env (`MIDTRANS_NOTIFICATION_URL`).
 */
class PaymentSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);

        return $this->payload();
    }

    public function update(UpdatePaymentSettingsRequest $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);

        $ip = $request->ip();

        PlatformSettings::put(
            MidtransFinishUrl::SETTING_KEY,
            $request->validated('finish_url'),
            MidtransFinishUrl::defaultTemplate(),
            $request->user(),
            $ip ? hash('sha256', $ip) : null,
        );

        return $this->payload();
    }

    /**
     * Tiga angka dari satu sumber: override mentah (null = ikut default),
     * default kode, dan yang benar-benar dipakai. Klien tidak menyusun
     * yang ketiga sendiri.
     */
    private function payload(): JsonResponse
    {
        return response()->json([
            'data' => [
                'finish_url' => MidtransFinishUrl::override(),
                'default_finish_url' => MidtransFinishUrl::defaultTemplate(),
                'effective_finish_url' => MidtransFinishUrl::template(),
                'placeholders' => MidtransFinishUrl::PLACEHOLDERS,
                'allowed_hosts' => MidtransFinishUrl::allowedHosts(),
            ],
        ]);
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        if (! $request->user()?->hasPlatformRole('super_admin')) {
            abort(403, 'Hanya super admin yang dapat mengubah setelan pembayaran.');
        }
    }
}
