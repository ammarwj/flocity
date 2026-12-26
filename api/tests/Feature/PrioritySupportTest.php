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
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Fitur paket `priority_support`: tautan WhatsApp tim di dashboard entitas. */
class PrioritySupportTest extends TestCase
{
    use RefreshDatabase;

    private function entity(bool $feature, User $owner): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'priority_support'], ['name' => 'Dukungan', 'type' => 'boolean', 'unit' => null]);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid()]);
        $plan->features()->attach($row->id, ['value' => 0, 'enabled' => $feature]);
        $entity = Entity::factory()->published()->create(['name' => 'Kopi & Teh']);
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $owner->id, 'accepted_at' => now(),
            'entity_role_id' => EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner'])->id,
        ]);

        return $entity;
    }

    private function url(User $user, Entity $entity): ?string
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->getJson("/api/entities/{$entity->ulid}")->assertOk()
            ->assertJsonStructure(['data' => ['priority_support_url']])
            ->json('data.priority_support_url');
    }

    public function test_the_link_follows_the_plan_of_each_entity_and_is_for_members_only(): void
    {
        config(['support.priority_whatsapp' => '+62 811-1111']);
        $owner = User::factory()->create();
        $with = $this->entity(true, $owner);
        $without = $this->entity(false, $owner);

        $url = (string) $this->url($owner, $with);
        $this->assertStringStartsWith('https://wa.me/628111111?text=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString("Kopi & Teh ({$with->slug})", $query['text']);

        // Akun yang sama, entitas dengan paket lain.
        $this->assertNull($this->url($owner, $without));
        // Akun lain yang membuka profil terbit yang sama.
        $this->assertNull($this->url(User::factory()->create(), $with));

        DB::table('plan_features')->update(['enabled' => false]);
        $this->assertNull($this->url($owner, $with));
    }

    public function test_without_a_number_there_is_no_link(): void
    {
        config(['support.priority_whatsapp' => '']);
        $owner = User::factory()->create();

        $this->assertNull($this->url($owner, $this->entity(true, $owner)));
    }
}
