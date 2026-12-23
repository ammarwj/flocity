<?php

namespace Tests\Feature;

use App\Models\FooterLink;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tautan footer: `GET /api/footer-links` publik dan CRUD admin
 * `footer_links.manage`.
 *
 * Setiap test daftar memakai minimal DUA baris (CLAUDE.md Phase 4), dan
 * setiap gate diuji berpasangan: subjek yang ditolak vs subjek yang lolos
 * pada endpoint dan payload yang sama.
 */
class FooterLinkTest extends TestCase
{
    use RefreshDatabase;

    private function adminWith(?string $permission): User
    {
        $role = PlatformRole::factory()->create(['slug' => 'admin-'.uniqid()]);

        if ($permission !== null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'slug' => $permission,
                'scope' => 'platform',
                'description' => 'x',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'role_scope' => 'platform',
                'permission_id' => $permissionId,
                'created_at' => now(),
            ]);
        }

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    // --- Publik -----------------------------------------------------------

    public function test_anonymous_sees_published_links_in_order_and_drafts_do_not_leak(): void
    {
        FooterLink::factory()->create(['type' => 'email', 'value' => 'halo@flocity.id', 'sort_order' => 20]);
        FooterLink::factory()->create(['type' => 'instagram', 'value' => 'https://instagram.com/flocity', 'sort_order' => 10]);
        FooterLink::factory()->draft()->create(['type' => 'x', 'value' => 'https://x.com/belum-siap']);

        $rows = $this->getJson('/api/footer-links')->assertOk()->json('data');

        $this->assertSame(['instagram', 'email'], array_column($rows, 'type'));
        $this->assertNotContains('https://x.com/belum-siap', array_column($rows, 'value'));
    }

    public function test_public_shape_is_identical_on_every_row_and_for_token_holders(): void
    {
        FooterLink::factory()->create(['sort_order' => 1]);
        FooterLink::factory()->create(['type' => 'whatsapp', 'value' => '+62 812 0000 0000', 'sort_order' => 2]);

        $anonymous = $this->getJson('/api/footer-links')->assertOk()->json('data');
        $authenticated = $this->actingAs(User::factory()->create())->getJson('/api/footer-links')->assertOk()->json('data');

        $this->assertCount(2, $anonymous);
        foreach ($anonymous as $index => $row) {
            $this->assertSame(['ulid', 'type', 'value', 'label'], array_keys($row), "Baris {$index} berbeda bentuk.");
        }
        $this->assertSame($anonymous, $authenticated);
    }

    // --- Gate admin -------------------------------------------------------

    public function test_admin_without_permission_is_denied_but_admin_with_permission_can_create(): void
    {
        $payload = ['type' => 'instagram', 'value' => 'https://instagram.com/flocity'];

        $this->actingAs($this->adminWith(null))
            ->postJson('/api/admin/footer-links', $payload)
            ->assertForbidden()
            ->assertJsonPath('message', 'Tidak berhak mengelola tautan footer.');

        $response = $this->actingAs($this->adminWith('footer_links.manage'))
            ->postJson('/api/admin/footer-links', $payload)
            ->assertCreated();

        $response->assertJsonMissingPath('data.id');
        $this->assertSame(1, FooterLink::count());
    }

    /**
     * Pemilik entitas bukan staf platform: ditolak `EnsurePlatformStaff`
     * sebelum controller. Yang di-assert pesannya, karena controller juga
     * akan menjawab 403 kalau middleware itu dilepas.
     */
    public function test_entity_user_is_stopped_by_platform_staff_guard_not_by_controller(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/admin/footer-links')
            ->assertForbidden();

        $this->assertNotSame('Tidak berhak mengelola tautan footer.', $response->json('message'));
    }

    public function test_admin_list_includes_hidden_rows_with_order_and_publish_flag(): void
    {
        FooterLink::factory()->create(['sort_order' => 1]);
        FooterLink::factory()->draft()->create(['type' => 'email', 'value' => 'a@flocity.id', 'sort_order' => 2]);

        $rows = $this->actingAs($this->adminWith('footer_links.manage'))
            ->getJson('/api/admin/footer-links')
            ->assertOk()
            ->json('data');

        $this->assertSame([true, false], array_column($rows, 'is_published'));
        foreach ($rows as $row) {
            $this->assertSame(['ulid', 'type', 'value', 'label', 'sort_order', 'is_published'], array_keys($row));
        }
    }

    // --- Validasi per jenis ------------------------------------------------

    /**
     * Nilai yang tidak bisa jadi tautan aman ditolak server, dibandingkan
     * dengan nilai sah untuk jenis yang sama.
     */
    public function test_value_rules_follow_the_type(): void
    {
        $manager = $this->adminWith('footer_links.manage');

        $cases = [
            // [type, value ditolak, value diterima]
            ['instagram', 'javascript:alert(1)', 'https://instagram.com/flocity'],
            ['facebook', 'http://facebook.com/flocity', 'https://facebook.com/flocity'],
            ['whatsapp', 'hubungi kami', '+62 812-3456-7890'],
            ['phone', '12', '0380 123456'],
            ['email', 'bukan-email', 'halo@flocity.id'],
        ];

        foreach ($cases as [$type, $bad, $good]) {
            $this->actingAs($manager)
                ->postJson('/api/admin/footer-links', ['type' => $type, 'value' => $bad])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('value');

            $this->actingAs($manager)
                ->postJson('/api/admin/footer-links', ['type' => $type, 'value' => $good])
                ->assertCreated();
        }

        $this->assertSame(count($cases), FooterLink::count());
    }

    public function test_free_link_needs_a_label_and_unknown_type_is_rejected(): void
    {
        $manager = $this->adminWith('footer_links.manage');

        $this->actingAs($manager)
            ->postJson('/api/admin/footer-links', ['type' => 'link', 'value' => 'https://floevent.id'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('label');

        $this->actingAs($manager)
            ->postJson('/api/admin/footer-links', ['type' => 'link', 'value' => 'https://floevent.id', 'label' => 'Flo Event'])
            ->assertCreated()
            ->assertJsonPath('data.label', 'Flo Event');

        $this->actingAs($manager)
            ->postJson('/api/admin/footer-links', ['type' => 'myspace', 'value' => 'https://myspace.com/x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    /**
     * PUT mengganti utuh, jadi mengganti jenis ke akun sosial tanpa
     * mengganti nilainya ikut diperiksa.
     */
    public function test_update_cannot_switch_type_without_a_valid_value(): void
    {
        $manager = $this->adminWith('footer_links.manage');
        $link = FooterLink::factory()->create(['type' => 'address', 'value' => 'Jl. El Tari, Kupang']);

        $this->actingAs($manager)
            ->putJson("/api/admin/footer-links/{$link->ulid}", ['type' => 'instagram', 'value' => 'Jl. El Tari, Kupang'])
            ->assertUnprocessable();

        $this->assertSame('address', $link->fresh()->type);

        $this->actingAs($manager)
            ->putJson("/api/admin/footer-links/{$link->ulid}", [
                'type' => 'address',
                'value' => 'Jl. Frans Seda, Kupang',
                'sort_order' => 5,
                'is_published' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.value', 'Jl. Frans Seda, Kupang')
            ->assertJsonPath('data.is_published', false);
    }

    public function test_delete_needs_permission(): void
    {
        $first = FooterLink::factory()->create();
        $second = FooterLink::factory()->create();

        $this->actingAs($this->adminWith(null))
            ->deleteJson("/api/admin/footer-links/{$first->ulid}")
            ->assertForbidden();

        $this->actingAs($this->adminWith('footer_links.manage'))
            ->deleteJson("/api/admin/footer-links/{$first->ulid}")
            ->assertNoContent();

        $this->assertModelMissing($first);
        $this->assertModelExists($second);
    }
}
