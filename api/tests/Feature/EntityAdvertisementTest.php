<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Advertiser;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/** Banner sponsor dari pemilik entitas: jatah paket, dan tidak tayang sebelum disetujui admin. */
class EntityAdvertisementTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeR2();
        // Yang diuji aturan bannernya, bukan limiter unggahan.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function entity(int $limit = 3): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'sponsor_banners'], ['name' => 'Banner sponsor', 'type' => 'limit', 'unit' => 'banner']);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid()]);
        $plan->features()->attach($row->id, ['value' => $limit, 'enabled' => true]);
        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

        return $entity;
    }

    private function limit(Entity $entity, int $limit): void
    {
        DB::table('plan_features')->where('plan_id', $entity->subscription->plan_id)->update(['value' => $limit]);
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

    private function fields(array $override = []): array
    {
        return $override + [
            'title' => 'Diskon jahit',
            'placement' => 'home',
            'starts_on' => DisplayTime::today()->toDateString(),
            'ends_on' => DisplayTime::today()->addDays(6)->toDateString(),
        ];
    }

    private function add(User $user, Entity $entity, array $override = [])
    {
        return $this->actingAs($user)->post(
            "/api/entities/{$entity->ulid}/advertisements",
            $this->fields($override + ['file' => UploadedFile::fake()->image('b.png', 1600, 500)]),
            ['Accept' => 'application/json'],
        );
    }

    private function change(User $user, Entity $entity, string $id, array $override = [])
    {
        return $this->actingAs($user)->post(
            "/api/entities/{$entity->ulid}/advertisements/{$id}", $this->fields($override), ['Accept' => 'application/json'],
        );
    }

    private function approve(string $id): void
    {
        $this->actingAs($this->platformUser(['ads.publish']))->postJson("/api/admin/advertisements/{$id}/publish")->assertOk();
    }

    private function state(User $user, Entity $entity, string $id): string
    {
        return collect($this->actingAs($user)->getJson("/api/entities/{$entity->ulid}/advertisements")->json('data'))->firstWhere('id', $id)['state'];
    }

    /** @return list<string> */
    private function live(Entity $entity): array
    {
        return Advertisement::live()->where('owner_entity_id', $entity->id)->orderBy('id')->pluck('ulid')->all();
    }

    public function test_a_banner_is_shown_only_after_an_admin_approves_it_and_leads_to_the_profile(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $response = $this->add($owner, $entity, ['status' => 'active', 'target_url' => 'https://lain.test', 'owner_entity_id' => null])
            ->assertCreated()->assertJsonPath('data.state', 'review')->assertJsonPath('data.label', 'Sponsor');
        $id = $response->json('data.id');

        $this->assertSame([], $this->getJson('/api/ads?placement=home')->json('data'));
        // Pemilik tidak punya jalan menyetujui bannernya sendiri.
        $this->actingAs($owner)->postJson("/api/admin/advertisements/{$id}/publish")->assertForbidden();

        $this->approve($id);
        $ad = $this->getJson('/api/ads?placement=home')->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame('Sponsor', $ad['label']);
        $this->assertSame($entity->slug, $ad['target']['entity']['slug']);
        $this->assertSame('live', $this->state($owner, $entity, $id));
    }

    public function test_the_quota_follows_the_plan_and_counts_only_banners_that_have_not_ended(): void
    {
        $one = $this->entity(1);
        $three = $this->entity(3);
        $none = $this->entity(0);
        $owner = $this->member($one);

        $first = $this->add($owner, $one)->assertCreated()->json('data.id');
        $this->add($owner, $one)->assertForbidden()->assertJsonPath('feature', 'sponsor_banners')->assertJsonPath('limit', 1);
        $big = $this->member($three);
        foreach (range(1, 3) as $n) {
            $this->add($big, $three)->assertCreated();
        }
        $this->add($big, $three)->assertForbidden();
        $this->add($this->member($none), $none)->assertForbidden()->assertJsonPath('limit', 0);

        // Mengubah banner sendiri tidak memakan jatah kedua.
        $this->change($owner, $one, $first, ['title' => 'Baru'])->assertOk();

        // Sesudah berakhir jatahnya kembali, dan memperpanjang yang lama memakainya lagi.
        $this->travel(8)->days();
        $this->add($owner, $one)->assertCreated();
        $this->change($owner, $one, $first)->assertForbidden()->assertJsonPath('feature', 'sponsor_banners');
        $this->actingAs($owner)->getJson("/api/entities/{$one->ulid}/advertisements")
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.used', 1)->assertJsonPath('meta.limit', 1);
    }

    public function test_downgrade_stops_the_extra_banners_without_deleting_them(): void
    {
        $entity = $this->entity(3);
        $owner = $this->member($entity);
        $ids = array_map(fn () => $this->add($owner, $entity)->json('data.id'), [1, 2, 3]);
        array_map($this->approve(...), $ids);
        $adminAd = $this->ad();
        $this->assertSame($ids, $this->live($entity));

        $this->limit($entity, 1);
        $this->assertSame([$ids[0]], $this->live($entity));
        $this->assertSame('over_plan', $this->state($owner, $entity, $ids[1]));

        $this->limit($entity, 0);
        $this->assertSame([], $this->live($entity));
        // Iklan admin tidak mengenal jatah paket.
        $this->assertTrue(Advertisement::live()->whereKey($adminAd->id)->exists());
        $this->assertSame(3, Advertisement::where('owner_entity_id', $entity->id)->count());

        $this->limit($entity, 3);
        $this->assertSame($ids, $this->live($entity));
        // Menghapus tetap boleh di paket apa pun.
        $this->limit($entity, 0);
        $this->actingAs($owner)->deleteJson("/api/entities/{$entity->ulid}/advertisements/{$ids[0]}")->assertNoContent();
        $this->assertSame(3, MediaFile::count());
    }

    public function test_changing_the_content_needs_a_new_approval_but_changing_the_dates_does_not(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $id = $this->add($owner, $entity)->json('data.id');
        $this->approve($id);

        $this->change($owner, $entity, $id, ['ends_on' => DisplayTime::today()->addDays(20)->toDateString()])
            ->assertOk()->assertJsonPath('data.state', 'live');

        foreach ([['title' => 'Lain'], ['title' => 'Lain', 'placement' => 'directory'],
            ['title' => 'Lain', 'placement' => 'directory', 'file' => UploadedFile::fake()->image('c.png')]] as $content) {
            $this->change($owner, $entity, $id, $content)->assertOk()->assertJsonPath('data.state', 'review');
            $this->assertSame([], $this->live($entity));
            $this->approve($id);
        }
        $this->assertCount(1, Storage::disk('r2')->allFiles());
    }

    public function test_an_admin_can_reject_with_a_reason_and_saving_again_resubmits_it(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $id = $this->add($owner, $entity)->json('data.id');
        $url = "/api/admin/advertisements/{$id}/reject";
        $admin = $this->platformUser(['ads.publish']);

        $this->actingAs($this->platformUser(['ads.manage']))->postJson($url, ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->postJson($url)->assertJsonValidationErrors('reason');
        $this->actingAs($admin)->getJson('/api/admin/advertisements?status=review')
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.awaiting_review', 1)->assertJsonPath('data.0.can_reject', true);
        $this->actingAs($admin)->postJson($url, ['reason' => 'Gambar buram'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->actingAs($admin)->postJson($url, ['reason' => 'lagi'])->assertUnprocessable();

        $this->actingAs($owner)->getJson("/api/entities/{$entity->ulid}/advertisements")
            ->assertJsonPath('data.0.state', 'rejected')->assertJsonPath('data.0.review_note', 'Gambar buram');
        $this->change($owner, $entity, $id)->assertJsonPath('data.state', 'review')->assertJsonPath('data.review_note', null);

        // Iklan buatan admin tidak masuk antrean dan tidak bisa ditolak.
        $own = $this->ad(['status' => 'draft']);
        $this->actingAs($admin)->getJson('/api/admin/advertisements?status=review')->assertJsonCount(1, 'data');
        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$own->ulid}/reject", ['reason' => 'x'])->assertUnprocessable();
    }

    public function test_the_last_day_is_still_shown_in_full(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $today = DisplayTime::today();
        $id = $this->add($owner, $entity, ['ends_on' => $today->toDateString()])
            ->assertJsonPath('data.starts_on', $today->toDateString())->assertJsonPath('data.ends_on', $today->toDateString())->json('data.id');
        $this->approve($id);

        $this->travelTo($today->setTime(23, 59));
        $this->assertSame([$id], $this->live($entity));
        $this->travelTo($today->addDay());
        $this->assertSame([], $this->live($entity));
    }

    public function test_deactivating_the_advertiser_or_the_profile_stops_every_banner(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $id = $this->add($owner, $entity)->json('data.id');
        $this->add($owner, $entity)->assertCreated();
        $this->assertSame(1, Advertiser::where('entity_id', $entity->id)->count());
        $this->approve($id);

        Advertiser::where('entity_id', $entity->id)->update(['is_active' => false]);
        $this->assertSame([], $this->live($entity));
        $this->assertSame('blocked', $this->state($owner, $entity, $id));

        Advertiser::where('entity_id', $entity->id)->update(['is_active' => true]);
        $entity->update(['status' => 'unpublished']);
        $this->assertSame('unpublished', $this->state($owner, $entity, $id));
    }

    public function test_only_permitted_members_of_that_entity_can_manage_its_banners(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $id = $this->add($this->member($entity), $entity)->json('data.id');
        $otherOwner = $this->member($other);
        $base = "/api/entities/{$entity->ulid}/advertisements";

        foreach ([$this->member($entity, false), $otherOwner, $this->platformUser(['ads.manage', 'ads.publish', 'entities.manage'])] as $user) {
            $this->actingAs($user)->getJson($base)->assertForbidden();
            $this->add($user, $entity)->assertForbidden()->assertJsonMissingPath('feature');
            $this->change($user, $entity, $id)->assertForbidden();
            $this->actingAs($user)->deleteJson("{$base}/{$id}")->assertForbidden();
        }
        // Lewat entitasnya sendiri, banner orang lain dan iklan admin tidak ketemu.
        foreach ([$id, $this->ad(['target_url' => null, 'target_entity_id' => $other->id])->ulid] as $foreign) {
            $this->change($otherOwner, $other, $foreign)->assertNotFound();
            $this->actingAs($otherOwner)->deleteJson("/api/entities/{$other->ulid}/advertisements/{$foreign}")->assertNotFound();
        }
        $this->assertSame(2, Advertisement::count());
    }

    public function test_bad_input_is_refused_and_leaves_nothing_behind(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);

        $this->add($owner, $entity, ['file' => null])->assertJsonValidationErrors('file');
        $this->add($owner, $entity, ['file' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertJsonValidationErrors('file');
        $this->add($owner, $entity, ['placement' => 'popup'])->assertJsonValidationErrors('placement');
        $this->add($owner, $entity, ['ends_on' => DisplayTime::today()->subDay()->toDateString()])->assertJsonValidationErrors('ends_on');
        $this->assertSame(0, Advertisement::count());
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }
}
