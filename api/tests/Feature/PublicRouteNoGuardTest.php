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
}
