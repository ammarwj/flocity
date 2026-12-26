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

/** Deskripsi lengkap (`full_description`): paket ditegakkan saat simpan DAN saat tampil. */
class EntityFullDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private const BODY = '<p>Berdiri sejak <strong>1998</strong>.</p>';

    private function entity(bool $feature): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'full_description'], ['name' => 'Deskripsi lengkap', 'type' => 'boolean', 'unit' => null]);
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

        $this->as($this->member($with, true))->putJson("/api/entities/{$with->ulid}/description", ['body' => self::BODY])
            ->assertOk()->assertJsonPath('data.body', self::BODY);
        $this->as($this->member($without, true))->putJson("/api/entities/{$without->ulid}/description", ['body' => self::BODY])
            ->assertForbidden()->assertJsonPath('feature', 'full_description');

        $this->getJson("/api/entities/{$with->slug}/public")->assertJsonPath('data.full_description', self::BODY);
        $this->assertSame(0, EntityDetail::where('entity_id', $without->id)->count());
    }

    public function test_downgrade_hides_it_but_keeps_it_and_removing_leaves_other_details_alone(): void
    {
        $cta = ['url' => 'https://a.com', 'label' => 'Pesan'];
        $entity = $this->entity(false);
        EntityDetail::create(['entity_id' => $entity->id, 'description_long' => self::BODY, 'custom_cta' => $cta]);
        $owner = $this->member($entity, true);

        $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->assertJsonPath('data.full_description', null);
        $this->as($owner)->getJson("/api/entities/{$entity->ulid}")
            ->assertJsonPath('data.full_description', self::BODY)->assertJsonPath('data.can_set_full_description', false);

        $this->as($owner)->deleteJson("/api/entities/{$entity->ulid}/description")->assertNoContent();
        $detail = EntityDetail::where('entity_id', $entity->id)->sole();
        $this->assertNull($detail->description_long);
        $this->assertSame($cta, $detail->custom_cta);
    }

    public function test_only_members_who_may_edit_the_profile_can_change_it(): void
    {
        $entity = $this->entity(true);
        EntityDetail::create(['entity_id' => $entity->id, 'description_long' => self::BODY]);

        foreach ([$this->member($entity, false), $this->member($this->entity(true), true)] as $user) {
            $this->as($user)->putJson("/api/entities/{$entity->ulid}/description", ['body' => '<p>Curi</p>'])->assertForbidden();
            $this->as($user)->deleteJson("/api/entities/{$entity->ulid}/description")->assertForbidden();
        }
        $this->as(User::factory()->create())->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()->assertJsonMissingPath('data.full_description');

        $this->assertSame(self::BODY, EntityDetail::where('entity_id', $entity->id)->sole()->description_long);
    }

    public function test_dangerous_html_is_stripped_and_empty_or_oversized_bodies_are_refused(): void
    {
        $entity = $this->entity(true);
        $owner = $this->member($entity, true);
        $url = "/api/entities/{$entity->ulid}/description";

        $saved = $this->as($owner)->putJson($url, [
            'body' => '<p onclick="x()">Halo</p><script>alert(1)</script><a href="javascript:alert(1)">klik</a>',
        ])->assertOk()->json('data.body');
        foreach (['onclick', '<script', 'javascript:'] as $bad) {
            $this->assertStringNotContainsString($bad, $saved);
        }
        $this->assertStringContainsString('Halo', $saved);

        foreach (['', '<p></p>', '<p>&nbsp;</p>', '<p>'.str_repeat('a', 10000).'</p>', ['a']] as $body) {
            $this->as($owner)->putJson($url, ['body' => $body])->assertJsonValidationErrors('body');
        }
        $this->assertSame($saved, EntityDetail::where('entity_id', $entity->id)->sole()->description_long);
    }
}
