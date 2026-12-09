<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit keamanan Phase 2 Tahap 1-3 (2026-12-09). Temuan: `EntityResource`
 * membocorkan kolom KOMERSIAL (paket efektif, tanggal berakhir langganan,
 * batas & pemakaian galeri) ke SIAPA PUN yang login, karena
 * `EntityPolicy::view()` meloloskan setiap akun untuk entitas `published`.
 * ULID-nya sendiri dipanen anonim dari `/api/directory`.
 *
 * Nol test menyentuh kombinasi itu sebelum audit ini: test dashboard yang
 * ada selalu memakai anggota entitas sebagai pemanggil, jadi cabang
 * non-anggota tidak pernah dijalankan.
 *
 * Berkas ini SENGAJA di `tests/Feature/`, bukan `tests/Feature/Admin/`
 * (agent `qa` sedang menulis di sana) dan bernama `*SecurityProbeTest`.
 */
class PlanLeakSecurityProbeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pasangan pembanding: non-anggota vs anggota pada entitas YANG SAMA,
     * endpoint yang sama. Satu assert saja akan hijau walau gerbangnya
     * tidak pernah dieksekusi.
     */
    public function test_non_member_cannot_read_commercial_fields_of_published_entity(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);

        Plan::factory()->default()->create(['slug' => 'gratis-uji']);
        $paidPlan = Plan::factory()->create(['slug' => 'berbayar-uji', 'price_monthly' => 100000]);
        $galleryFeature = Feature::factory()->limit()->create(['key' => 'gallery_max_photos']);
        $paidPlan->features()->attach($galleryFeature->id, ['value' => 100, 'enabled' => true]);

        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $entity = Entity::factory()->create(['status' => 'published', 'published_at' => now()]);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $paidPlan->id,
        ]);

        // ULID-nya bukan rahasia: pengunjung ANONIM memanennya dari direktori.
        $this->getJson('/api/directory')
            ->assertOk()
            ->assertJsonPath('data.0.id', $entity->ulid);

        // SERANGAN — akun lain yang login, bukan anggota entitas ini.
        // Policy memang membalas 200 (entitas published), tapi kolom
        // komersialnya WAJIB kosong.
        $this->actingAs($outsider)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.plan', null)
            ->assertJsonPath('data.subscription_active', false)
            ->assertJsonPath('data.subscription_ends_at', null)
            ->assertJsonPath('data.gallery_limit', 0)
            ->assertJsonPath('data.can_edit', false);

        // PEMBANDING — anggota sungguhan melihat seluruhnya di endpoint
        // yang sama. Tanpa sisi ini, "sembunyikan semuanya dari semua
        // orang" juga akan hijau.
        $this->actingAs($owner)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'berbayar-uji')
            ->assertJsonPath('data.subscription_active', true)
            ->assertJsonPath('data.gallery_limit', 100);
    }

    /**
     * Daftar entitas (`GET /api/entities`) bersumber dari
     * `accessibleEntities()`, jadi tidak boleh memuat entitas orang lain
     * sama sekali — kolom komersial maupun bukan.
     */
    public function test_entity_index_never_lists_another_accounts_entity(): void
    {
        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        Plan::factory()->default()->create(['slug' => 'gratis-uji']);

        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $entity = Entity::factory()->create(['status' => 'published', 'published_at' => now()]);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => $ownerRole->id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($outsider)
            ->getJson('/api/entities')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($owner)
            ->getJson('/api/entities')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
