<?php

namespace Tests\Feature;

use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/api-contract.md §6 "GET /api/entities/{slug}/public | P profil
 * publik; 404 kalau belum dipublikasikan" dan §2 "Di konteks publik,
 * entitas yang belum dipublikasikan harus 404, bukan 403: 403 memberi
 * tahu orang luar bahwa slug itu terpakai."
 */
class PublicProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_entity_is_reachable_anonymously_but_draft_with_same_shape_is_404_not_403(): void
    {
        $published = Entity::factory()->published()->create(['slug' => 'warung-terbit']);
        $draft = Entity::factory()->create(['slug' => 'warung-draf', 'status' => 'draft']);

        $this->getJson("/api/entities/{$published->slug}/public")
            ->assertOk()
            ->assertJsonPath('data.slug', $published->slug);

        // 404, BUKAN 403 - konteks publik tidak boleh membocorkan "slug ini terpakai".
        $this->getJson("/api/entities/{$draft->slug}/public")
            ->assertNotFound();
    }

    public function test_public_profile_response_never_leaks_internal_columns(): void
    {
        $entity = Entity::factory()->published()->create();

        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $data = $response->json('data');

        $this->assertArrayNotHasKey('created_by', $data);
        $this->assertArrayNotHasKey('deleted_at', $data);
        $this->assertArrayNotHasKey('primary_category_id', $data);
    }
}
