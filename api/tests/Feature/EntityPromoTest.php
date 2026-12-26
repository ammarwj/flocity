<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityPromo;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Banner promo (`promo_features`): paket dan tanggal ditegakkan saat tampil. */
class EntityPromoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        Carbon::setTestNow('2026-12-26 05:00:00'); // 12.00 WIB
    }

    private function entity(bool $feature = true): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'promo_features'], ['name' => 'Promo', 'type' => 'boolean', 'unit' => null]);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid()]);
        $plan->features()->attach($row->id, ['value' => 0, 'enabled' => $feature]);
        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id, 'ends_at' => now()->addYear()]);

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

    private function form(array $changes = []): array
    {
        return $changes + ['title' => 'Diskon 20%', 'url' => 'tokosaya.com/promo', 'starts_on' => '2026-12-26', 'ends_on' => '2026-12-31'];
    }

    private function save(User $user, Entity $entity, array $changes = [])
    {
        return $this->as($user)->post("/api/entities/{$entity->ulid}/promo", $this->form($changes), ['Accept' => 'application/json']);
    }

    private function publicPromo(Entity $entity): ?array
    {
        return $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->json('data.promo');
    }

    public function test_saving_needs_the_plan_feature_and_nothing_is_uploaded_without_it(): void
    {
        $with = $this->entity();
        $without = $this->entity(false);

        $this->save($this->member($without), $without, ['image' => UploadedFile::fake()->image('a.png', 900, 300)])
            ->assertForbidden()->assertJsonPath('feature', 'promo_features');
        $this->assertSame(0, EntityPromo::count());
        $this->assertSame([], Storage::disk('r2')->allFiles());

        $this->save($this->member($with), $with, ['image' => UploadedFile::fake()->image('a.png', 2400, 800)])
            ->assertOk()->assertJsonPath('data.phase', 'running');

        $promo = $this->publicPromo($with);
        $this->assertSame(['Diskon 20%', 'https://tokosaya.com/promo', '2026-12-31'], [$promo['title'], $promo['url'], $promo['ends_on']]);
        $this->assertSame([1920, 640], [$promo['image']['width'], $promo['image']['height']]);
        $files = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $files);
        $this->assertSame('RIFF', substr(Storage::disk('r2')->get($files[0]), 0, 4));
    }

    public function test_it_shows_only_between_its_dates_in_wib_and_disappears_on_its_own(): void
    {
        $entity = $this->entity();
        $this->save($this->member($entity), $entity, ['starts_on' => '2026-12-28', 'ends_on' => '2026-12-29'])
            ->assertOk()->assertJsonPath('data.phase', 'scheduled');

        // Batas hari jam 00.00 WIB = 17.00 UTC hari sebelumnya.
        foreach ([
            '2026-12-27 16:59:59' => false,
            '2026-12-27 17:00:00' => true,
            '2026-12-29 16:59:59' => true,
            '2026-12-29 17:00:00' => false,
        ] as $moment => $visible) {
            Carbon::setTestNow($moment);
            $this->assertSame($visible, $this->publicPromo($entity) !== null, $moment);
        }

        $this->assertSame(1, EntityPromo::count());
    }

    public function test_downgrade_hides_it_but_keeps_the_row_and_the_image(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $this->save($owner, $entity, ['image' => UploadedFile::fake()->image('a.png', 900, 300)])->assertOk();
        DB::table('plan_features')->update(['enabled' => false]);

        $this->assertNull($this->publicPromo($entity));
        $this->as($owner)->getJson("/api/entities/{$entity->ulid}")
            ->assertJsonPath('data.promo.title', 'Diskon 20%')->assertJsonPath('data.can_set_promo', false);
        $this->assertCount(1, Storage::disk('r2')->allFiles());

        // Tetap bisa dihapus, dan gambarnya ikut.
        $this->as($owner)->deleteJson("/api/entities/{$entity->ulid}/promo")->assertNoContent();
        $this->assertSame([0, 0], [EntityPromo::count(), MediaFile::count()]);
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_the_image_is_kept_replaced_or_removed_as_asked(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $this->save($owner, $entity, ['image' => UploadedFile::fake()->image('a.png', 900, 300)])->assertOk();
        $first = Storage::disk('r2')->allFiles();

        $this->save($owner, $entity, ['title' => 'Baru', 'url' => ''])->assertOk()->assertJsonPath('data.url', null);
        $this->assertSame($first, Storage::disk('r2')->allFiles());

        $this->save($owner, $entity, ['image' => UploadedFile::fake()->image('b.png', 600, 600)])->assertOk();
        $second = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $second);
        $this->assertNotSame($first, $second);

        $this->save($owner, $entity, ['remove_image' => '1'])->assertOk()->assertJsonPath('data.image', null);
        $this->assertSame([], Storage::disk('r2')->allFiles());
        $this->assertSame([1, 0], [EntityPromo::count(), MediaFile::count()]);
    }

    public function test_only_permitted_members_of_that_entity_can_change_it(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $this->save($this->member($entity), $entity)->assertOk();

        foreach ([$this->member($entity, false), $this->member($other), User::factory()->create()] as $user) {
            $this->save($user, $entity, ['title' => 'Diubah'])->assertForbidden()->assertJsonMissingPath('feature');
            $this->as($user)->deleteJson("/api/entities/{$entity->ulid}/promo")->assertForbidden();
        }
        $this->assertSame('Diskon 20%', EntityPromo::sole()->title);

        // Akun lain boleh membuka entitas published, tetapi bukan isi tersimpannya.
        $this->as(User::factory()->create())->getJson("/api/entities/{$entity->ulid}")->assertOk()->assertJsonMissingPath('data.promo');
    }

    public function test_bad_input_is_refused(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);

        foreach ([
            'title' => ['title' => ''],
            'url' => ['url' => 'javascript:alert(1)'],
            'starts_on' => ['starts_on' => ''],
            'ends_on' => ['ends_on' => '2026-12-25', 'starts_on' => '2026-12-20'],
            'image' => ['image' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')],
        ] as $field => $changes) {
            $this->save($owner, $entity, $changes)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->save($owner, $entity, ['starts_on' => '2027-01-02', 'ends_on' => '2027-01-01'])->assertJsonValidationErrors('ends_on');
        $this->save($owner, $entity, ['image' => UploadedFile::fake()->image('a.png')->size(11000)])->assertJsonValidationErrors('image');
        $this->assertSame(0, EntityPromo::count());
    }
}
