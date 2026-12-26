<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityDetail;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Tombol khusus (`custom_cta`): paket ditegakkan saat simpan DAN saat tampil. */
class EntityCustomCtaTest extends TestCase
{
    use RefreshDatabase;

    // Urutan kunci mengikuti cara jsonb menyimpannya.
    private const CTA = ['url' => 'https://tokosaya.com/pesan', 'label' => 'Pesan sekarang'];

    private function entity(bool $feature): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'custom_cta'], ['name' => 'CTA khusus', 'type' => 'boolean', 'unit' => null]);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid()]);
        $plan->features()->attach($row->id, ['value' => 0, 'enabled' => $feature]);
        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

        return $entity;
    }

    private function member(Entity $entity, bool $allowed): User
    {
        $role = EntityRole::firstOrCreate(['slug' => $allowed ? 'owner' : 'operator'], ['name' => 'x']);
        $permission = Permission::firstOrCreate(['slug' => 'entity.profile.manage'], ['scope' => 'entity', 'description' => 'Profil']);
        if ($allowed) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
            ]);
        }
        $user = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $user->id, 'entity_role_id' => $role->id, 'accepted_at' => now(),
        ]);

        return $user;
    }

    private function as(User $user): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    public function test_saving_needs_the_plan_feature(): void
    {
        $with = $this->entity(true);
        $without = $this->entity(false);

        $this->as($this->member($with, true))->putJson("/api/entities/{$with->ulid}/cta", self::CTA)->assertOk();
        $this->as($this->member($without, true))->putJson("/api/entities/{$without->ulid}/cta", self::CTA)
            ->assertForbidden()->assertJsonPath('feature', 'custom_cta');

        $this->getJson("/api/entities/{$with->slug}/public")->assertJsonPath('data.cta', self::CTA);
        $this->assertSame(0, EntityDetail::where('entity_id', $without->id)->count());
    }

    public function test_downgrade_hides_the_button_but_keeps_it_and_the_owner_can_still_remove_it(): void
    {
        $entity = $this->entity(false);
        EntityDetail::create(['entity_id' => $entity->id, 'custom_cta' => self::CTA, 'description_long' => 'tetap']);
        $owner = $this->member($entity, true);

        $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->assertJsonPath('data.cta', null);
        $this->as($owner)->getJson("/api/entities/{$entity->ulid}")
            ->assertJsonPath('data.custom_cta', self::CTA)->assertJsonPath('data.can_set_custom_cta', false);

        $this->as($owner)->deleteJson("/api/entities/{$entity->ulid}/cta")->assertNoContent();
        $detail = EntityDetail::where('entity_id', $entity->id)->sole();
        $this->assertNull($detail->custom_cta);
        $this->assertSame('tetap', $detail->description_long);
    }

    public function test_only_members_who_may_edit_the_profile_can_change_it(): void
    {
        $entity = $this->entity(true);
        EntityDetail::create(['entity_id' => $entity->id, 'custom_cta' => self::CTA]);

        foreach ([$this->member($entity, false), $this->member($this->entity(true), true)] as $user) {
            $this->as($user)->putJson("/api/entities/{$entity->ulid}/cta", ['label' => 'Curi', 'url' => 'https://x.com'])->assertForbidden();
            $this->as($user)->deleteJson("/api/entities/{$entity->ulid}/cta")->assertForbidden();
        }
        // Orang luar juga tidak melihat isi tersimpan lewat endpoint dashboard.
        $this->as(User::factory()->create())->getJson("/api/entities/{$entity->ulid}")->assertOk()->assertJsonMissingPath('data.custom_cta');

        $this->assertSame(self::CTA, EntityDetail::where('entity_id', $entity->id)->sole()->custom_cta);
    }

    public function test_only_web_links_are_accepted_and_a_bare_domain_gets_https(): void
    {
        $entity = $this->entity(true);
        $owner = $this->member($entity, true);

        foreach (['javascript:alert(1)', 'data:text/html,x', 'file:///etc/passwd', 'bukan tautan', ''] as $url) {
            $this->as($owner)->putJson("/api/entities/{$entity->ulid}/cta", ['label' => 'Buka', 'url' => $url])
                ->assertUnprocessable()->assertJsonValidationErrors('url');
        }
        $this->as($owner)->putJson("/api/entities/{$entity->ulid}/cta", ['label' => str_repeat('a', 31), 'url' => 'https://a.com'])
            ->assertJsonValidationErrors('label');

        $this->as($owner)->putJson("/api/entities/{$entity->ulid}/cta", ['label' => 'Buka', 'url' => ' tokosaya.com/pesan '])
            ->assertOk()->assertJsonPath('data.url', 'https://tokosaya.com/pesan');
    }
}
