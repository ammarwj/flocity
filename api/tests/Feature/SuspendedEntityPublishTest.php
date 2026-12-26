<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Penangguhan admin tidak bisa dibuka pemiliknya, langsung maupun lewat "batalkan publikasi". */
class SuspendedEntityPublishTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_cannot_lift_a_suspension_but_can_toggle_a_normal_profile(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, CategorySeeder::class, FeatureSeeder::class, PlanSeeder::class]);
        $owner = User::factory()->create();
        $this->actingAs($owner, 'api');

        [$suspended, $normal] = array_map(fn (string $name) => Entity::where('ulid', $this->postJson('/api/entities', [
            'name' => $name,
            'category' => Category::query()->firstOrFail()->slug,
            'agree_terms' => true,
        ])->assertCreated()->json('data.id'))->firstOrFail(), ['Warung Satu', 'Warung Dua']);
        $suspended->update(['status' => 'suspended']);

        foreach (['publish', 'unpublish', 'publish'] as $action) {
            $this->postJson("/api/entities/{$suspended->ulid}/{$action}")
                ->assertForbidden()->assertJsonPath('code', 'entity_suspended');
            $this->assertSame('suspended', $suspended->fresh()->status);
        }
        $this->getJson("/api/entities/{$suspended->ulid}")->assertOk()->assertJsonPath('data.can_publish', false);

        $this->postJson("/api/entities/{$normal->ulid}/publish")->assertOk()->assertJsonPath('data.can_publish', true);
        $this->assertNotNull($normal->fresh()->published_at);
        $this->postJson("/api/entities/{$normal->ulid}/unpublish")->assertOk();
        $this->assertSame('unpublished', $normal->fresh()->status);

        // Admin mencabut penangguhan: pemilik bisa mengatur publikasi lagi.
        $suspended->update(['status' => 'unpublished']);
        $this->postJson("/api/entities/{$suspended->ulid}/publish")->assertOk();
    }
}
