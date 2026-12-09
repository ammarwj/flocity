<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan: route publik tanpa token vs route protected tanpa token.
 * CLAUDE.md "Stack" — guard JWT hanya dipasang di grup yang butuh auth,
 * bukan di middleware `api` global. Test ini membuktikan `/directory`
 * (publik) tetap 200 TANPA token sementara `/entities/{slug}`
 * (dashboard, proteksi EntityPolicy lewat `auth:api`) menolak dengan
 * 401 pada request yang sama tanpa header Authorization.
 */
class PublicRouteNoGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_directory_is_reachable_without_token_but_protected_route_is_not(): void
    {
        $this->getJson('/api/directory')->assertOk();

        $this->getJson('/api/entities/some-slug')->assertUnauthorized();
    }

    /**
     * `GET /api/plans` — halaman harga publik (Phase 2 Tahap 8
     * prasyarat, docs/api-contract.md §6). Sengaja tanpa token: orang
     * membaca paket sebelum mendaftar. Terdaftar sengaja di sini supaya
     * audit keamanan berikutnya membacanya sebagai publik yang
     * disengaja, bukan kebocoran.
     */
    public function test_public_plans_list_is_reachable_without_token(): void
    {
        $this->getJson('/api/plans')->assertOk();
    }

    /**
     * Webhook Midtrans (Phase 2 Tahap 4) terdaftar SENGAJA sebagai rute
     * publik di sini — Midtrans tidak punya token kita, dan yang
     * mengotentikasinya adalah `signature_key` di dalam payload, bukan
     * `auth:api`. Tanpa test ini, audit keamanan berikutnya akan
     * membaca rute publik yang menerima uang sebagai kebocoran.
     *
     * Status yang di-assert adalah **422** — payload tidak dikenali
     * (tanpa `order_id`/`transaction_status`). Yang penting: BUKAN 401.
     * 401 di sini berarti guard global terpasang dan Midtrans tidak akan
     * pernah bisa memberi tahu kita bahwa pelanggan sudah membayar.
     *
     * Pembandingnya ada di baris sebelumnya: `/api/entities/{slug}`
     * TANPA token membalas 401 pada request yang sama-sama tanpa header
     * `Authorization`.
     */
    public function test_midtrans_webhook_is_reachable_without_token(): void
    {
        $response = $this->postJson('/api/webhooks/midtrans', ['halo' => 'dunia']);

        $response->assertStatus(422);

        $this->assertNotSame(
            401,
            $response->status(),
            'Rute webhook terkunci auth — Midtrans tidak akan pernah bisa mengabarkan pembayaran.'
        );
    }
}
