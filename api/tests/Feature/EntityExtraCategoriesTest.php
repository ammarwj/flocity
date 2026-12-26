<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\ExtraCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Kategori tambahan (`multi_category`): batas menghitung total termasuk kategori utama. */
class EntityExtraCategoriesTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Category> */
    private array $categories = [];

    protected function setUp(): void
    {
        parent::setUp();

        // `sort_order` berlawanan dengan urutan id: urutan tampil tidak boleh kebetulan benar.
        foreach (['utama' => 0, 'c' => 3, 'b' => 2, 'a' => 1] as $slug => $order) {
            $this->categories[$slug] = Category::factory()->create(['slug' => $slug, 'name' => $slug, 'sort_order' => $order]);
        }
    }

    private function plan(int $limit, bool $default = false): Plan
    {
        $row = Feature::firstOrCreate(['key' => 'multi_category'], ['name' => 'Kategori', 'type' => 'limit', 'unit' => 'kategori']);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid(), 'is_default' => $default]);
        $plan->features()->attach($row->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    /** @param  list<string>  $extra */
    private function entity(?int $limit, array $extra = [], array $subscription = []): Entity
    {
        $entity = Entity::factory()->published()->create(['primary_category_id' => $this->categories['utama']->id]);
        if ($limit !== null) {
            Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $this->plan($limit)->id] + $subscription);
        }
        $entity->categories()->attach(array_map(fn ($slug) => $this->categories[$slug]->id, $extra));

        return $entity;
    }

    private function member(Entity $entity, bool $allowed = true): User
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

    /** @return list<string> */
    private function idsIn(string $category): array
    {
        return array_column($this->getJson("/api/directory?per_page=100&category={$category}")->assertOk()->json('data'), 'id');
    }

    /** @return list<string> */
    private function stored(Entity $entity): array
    {
        return $entity->categories()->orderBy('sort_order')->pluck('slug')->all();
    }

    public function test_the_plan_limit_counts_the_primary_category(): void
    {
        $three = $this->entity(3);
        $none = $this->entity(0);
        $owner = $this->member($three);

        $this->as($owner)->putJson("/api/entities/{$three->ulid}", ['extra_categories' => ['a', 'b', 'c']])
            ->assertForbidden()->assertJsonPath('feature', 'multi_category')->assertJsonPath('limit', 3);
        $this->assertSame([], $this->stored($three));

        $this->as($owner)->putJson("/api/entities/{$three->ulid}", ['extra_categories' => ['a', 'b']])->assertOk();
        $this->assertSame(['a', 'b'], $this->stored($three));

        $this->as($this->member($none))->putJson("/api/entities/{$none->ulid}", ['extra_categories' => ['a']])->assertForbidden();
        $this->assertSame([], $this->stored($none));
    }

    public function test_a_rejected_choice_does_not_save_the_rest_of_the_form(): void
    {
        $entity = $this->entity(1);

        $this->as($this->member($entity))->putJson("/api/entities/{$entity->ulid}", [
            'name' => 'Nama Baru', 'extra_categories' => ['a'],
        ])->assertForbidden();

        $this->assertSame($entity->name, $entity->fresh()->name);
    }

    public function test_the_directory_filter_and_profile_show_extra_categories_only_within_the_plan(): void
    {
        $covered = $this->entity(3, ['a', 'b']);
        $downgraded = $this->entity(2, ['a', 'b']);
        $free = $this->entity(0, ['a', 'b']);

        $this->assertEqualsCanonicalizing([$covered->ulid, $downgraded->ulid], $this->idsIn('a'));
        $this->assertSame([$covered->ulid], $this->idsIn('b'));
        $this->assertCount(3, $this->idsIn('utama'));
        $this->getJson('/api/directory?category=a&per_page=1')->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');

        $this->getJson("/api/entities/{$covered->slug}/public")->assertJsonPath('data.extra_categories.*.slug', ['a', 'b'])
            ->assertJsonPath('data.category.slug', 'utama');
        $this->getJson("/api/entities/{$downgraded->slug}/public")->assertJsonPath('data.extra_categories.*.slug', ['a']);
        $this->getJson("/api/entities/{$free->slug}/public")->assertJsonPath('data.extra_categories', []);

        // Disembunyikan, bukan dihapus.
        $this->assertSame(['a', 'b'], $this->stored($free));
    }

    /** Aturan paket efektif ditulis dua kali (PHP dan SQL): keduanya harus selalu sepakat. */
    public function test_the_filter_agrees_with_the_resolver_for_every_subscription_state(): void
    {
        config(['subscription.grace_days' => 5]);
        $this->plan(2, default: true);
        $this->categories['c']->update(['is_active' => false]);

        $entities = [
            'tanpa langganan' => [$this->entity(null, ['a', 'b']), 1],
            'aktif' => [$this->entity(3, ['a', 'b', 'c']), 2],
            'masa tenggang' => [$this->entity(3, ['a', 'b'], ['ends_at' => now()->subDays(4)]), 2],
            'lewat tenggang' => [$this->entity(3, ['a', 'b'], ['ends_at' => now()->subDays(6)]), 1],
            'berlangganan paket tanpa fitur' => [$this->entity(0, ['a', 'b']), 0],
            'utama tercatat ganda' => [$this->entity(3, ['utama', 'a', 'b']), 2],
        ];

        $found = array_map(fn ($slug) => $this->idsIn($slug), ['a' => 'a', 'b' => 'b', 'c' => 'c']);

        foreach ($entities as $case => [$entity, $expected]) {
            $visible = ExtraCategories::visible($entity->fresh())->pluck('slug')->all();
            $this->assertCount($expected, $visible, $case);
            foreach ($found as $slug => $ids) {
                $this->assertSame(in_array($slug, $visible, true), in_array($entity->ulid, $ids, true), "{$case}: {$slug}");
            }
        }
    }

    public function test_a_downgraded_owner_can_still_save_the_form_and_remove_but_not_add(): void
    {
        $entity = $this->entity(2, ['a', 'b']);
        $owner = $this->member($entity);

        $this->as($owner)->getJson("/api/entities/{$entity->ulid}")
            ->assertJsonPath('data.extra_categories.*.is_public', [true, false])
            ->assertJsonPath('data.extra_categories_limit', 1);
        $this->as($owner)->putJson("/api/entities/{$entity->ulid}", ['extra_categories' => ['a', 'b']])->assertOk();
        $this->as($owner)->putJson("/api/entities/{$entity->ulid}", ['extra_categories' => ['a', 'c']])->assertForbidden();
        $this->assertSame(['a', 'b'], $this->stored($entity));
        $this->as($owner)->putJson("/api/entities/{$entity->ulid}", ['extra_categories' => []])->assertOk();
        $this->assertSame([], $this->stored($entity));
    }

    public function test_a_category_the_admin_switched_off_survives_the_next_save(): void
    {
        $entity = $this->entity(3, ['a', 'c']);
        $this->categories['c']->update(['is_active' => false]);

        $this->as($this->member($entity))->putJson("/api/entities/{$entity->ulid}", ['extra_categories' => ['b']])->assertOk();

        $this->assertSame(['b', 'c'], $this->stored($entity));
    }

    public function test_a_new_primary_category_leaves_the_extra_list(): void
    {
        $entity = $this->entity(3, ['a', 'b']);
        $owner = $this->member($entity);

        $this->as($owner)->putJson("/api/entities/{$entity->ulid}", ['category' => 'a'])->assertOk();
        $this->assertSame(['b'], $this->stored($entity));

        $this->as($owner)->putJson("/api/entities/{$entity->ulid}", ['category' => 'b', 'extra_categories' => ['b', 'c']])->assertOk();
        $this->assertSame(['c'], $this->stored($entity));
    }

    public function test_only_permitted_members_can_change_them_and_unknown_or_inactive_slugs_are_refused(): void
    {
        $entity = $this->entity(3);
        $other = $this->entity(3);
        $this->categories['c']->update(['is_active' => false]);
        $url = "/api/entities/{$entity->ulid}";

        $this->as($this->member($entity, false))->putJson($url, ['extra_categories' => ['a']])->assertForbidden()->assertJsonMissingPath('feature');
        $this->as($this->member($other))->putJson($url, ['extra_categories' => ['a']])->assertForbidden()->assertJsonMissingPath('feature');

        $owner = $this->member($entity);
        $this->as($owner)->putJson($url, ['extra_categories' => ['c']])->assertUnprocessable();
        $this->as($owner)->putJson($url, ['extra_categories' => ['tidak-ada']])->assertUnprocessable();
        $this->as($owner)->putJson($url, ['extra_categories' => 'a'])->assertUnprocessable();
        $this->assertSame([], $this->stored($entity));
        $this->as($owner)->putJson($url, ['extra_categories' => ['a']])->assertOk();
    }

    public function test_hidden_categories_are_not_shown_to_outsiders(): void
    {
        $entity = $this->entity(1, ['a']);

        $this->as($this->member($entity))->getJson("/api/entities/{$entity->ulid}")->assertJsonPath('data.extra_categories.0.slug', 'a');
        $this->as(User::factory()->create())->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()->assertJsonMissingPath('data.extra_categories')->assertJsonPath('data.extra_categories_limit', 0);
    }
}
