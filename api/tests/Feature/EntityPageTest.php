<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityPage;
use App\Models\EntityRole;
use App\Models\EntitySlug;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Sub halaman profil (`subpages`): paket ditegakkan saat simpan DAN saat tampil. */
class EntityPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        // Yang diuji aturan halamannya, bukan limiter unggahan.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function entity(bool $feature = true): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'subpages'], ['name' => 'Sub halaman', 'type' => 'boolean', 'unit' => null]);
        $plan = Plan::factory()->create(['slug' => 'uji-'.uniqid()]);
        $plan->features()->attach($row->id, ['value' => 0, 'enabled' => $feature]);
        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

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

    private function add(User $user, Entity $entity, string $title = 'Tentang kami', array $extra = [])
    {
        return $this->as($user)->post(
            "/api/entities/{$entity->ulid}/pages",
            $extra + ['title' => $title, 'body' => '<p>Berdiri sejak 1998.</p><p>Buka setiap hari.</p>'],
            ['Accept' => 'application/json'],
        );
    }

    /** @return list<string> */
    private function menu(Entity $entity): array
    {
        return array_column($this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->json('data.pages'), 'slug');
    }

    public function test_adding_a_page_needs_the_plan_feature_and_the_public_can_then_read_it(): void
    {
        $with = $this->entity();
        $without = $this->entity(false);

        $this->add($this->member($without), $without, extra: ['image' => UploadedFile::fake()->image('a.png')])
            ->assertForbidden()->assertJsonPath('feature', 'subpages');
        $this->assertSame([], Storage::disk('r2')->allFiles());

        $this->add($this->member($with), $with, extra: ['image' => UploadedFile::fake()->image('a.png', 2000, 1000)])
            ->assertCreated()->assertJsonPath('data.slug', 'tentang-kami');

        $this->assertSame(['tentang-kami'], $this->menu($with));
        $this->assertSame([], $this->menu($without));
        $this->getJson("/api/entities/{$with->slug}/public/pages/tentang-kami")->assertOk()
            ->assertJsonPath('data.body', '<p>Berdiri sejak 1998.</p><p>Buka setiap hari.</p>')
            ->assertJsonPath('data.image.width', 1600);
        // Menu tidak membawa isi halamannya.
        $this->assertSame(['slug', 'title'], array_keys($this->getJson("/api/entities/{$with->slug}/public")->json('data.pages.0')));
    }

    public function test_downgrade_hides_menu_page_and_directory_entry_but_keeps_the_rows(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $this->add($owner, $entity)->assertCreated();
        $id = $this->add($owner, $entity, 'Fasilitas')->json('data.id');
        $this->assertCount(2, $this->getJson('/api/directory')->json('data.0.pages'));

        DB::table('plan_features')->update(['enabled' => false]);

        $this->assertSame([], $this->menu($entity));
        $this->assertSame([], $this->getJson('/api/directory')->json('data.0.pages'));
        $this->getJson("/api/entities/{$entity->slug}/public/pages/fasilitas")->assertNotFound();
        $this->as($owner)->getJson("/api/entities/{$entity->ulid}/pages")->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.enabled', false);

        // Mengubah ditolak, menghapus tetap boleh.
        $this->as($owner)->postJson("/api/entities/{$entity->ulid}/pages/{$id}", ['title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->as($owner)->deleteJson("/api/entities/{$entity->ulid}/pages/{$id}")->assertNoContent();
        $this->assertSame(1, EntityPage::count());
    }

    public function test_the_number_of_pages_is_capped_by_config(): void
    {
        config(['pages.max_per_entity' => 2]);
        $entity = $this->entity();
        $owner = $this->member($entity);

        $this->add($owner, $entity, 'Satu')->assertCreated();
        $this->add($owner, $entity, 'Dua')->assertCreated();
        $this->add($owner, $entity, 'Tiga')->assertUnprocessable()->assertJsonValidationErrors('title')->assertJsonMissingPath('feature');
        $this->assertSame(['satu', 'dua'], $this->menu($entity));

        // Entitas lain punya jatahnya sendiri.
        $other = $this->entity();
        $this->add($this->member($other), $other, 'Tiga')->assertCreated();
    }

    public function test_the_address_is_unique_per_entity_and_survives_a_new_title(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $owner = $this->member($entity);

        $id = $this->add($owner, $entity)->json('data.id');
        $this->add($owner, $entity)->assertJsonPath('data.slug', 'tentang-kami-2');
        $this->add($this->member($other), $other)->assertJsonPath('data.slug', 'tentang-kami');

        $this->as($owner)->postJson("/api/entities/{$entity->ulid}/pages/{$id}", ['title' => 'Profil', 'body' => 'Baru', 'slug' => 'lain'])
            ->assertOk()->assertJsonPath('data.title', 'Profil')->assertJsonPath('data.slug', 'tentang-kami');

        EntitySlug::create(['entity_id' => $entity->id, 'slug' => 'nama-lama']);
        $this->getJson('/api/entities/nama-lama/public/pages/tentang-kami')->assertOk()->assertJsonPath('data.body', 'Baru');

        $entity->update(['status' => 'unpublished']);
        $this->getJson("/api/entities/{$entity->slug}/public/pages/tentang-kami")->assertNotFound();
    }

    public function test_the_image_follows_the_page(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $id = $this->add($owner, $entity, extra: ['image' => UploadedFile::fake()->image('a.png')])->json('data.id');
        $first = Storage::disk('r2')->allFiles();
        $url = "/api/entities/{$entity->ulid}/pages/{$id}";
        $form = ['title' => 'Tentang kami', 'body' => 'Isi'];

        $this->as($owner)->postJson($url, $form)->assertOk();
        $this->assertSame($first, Storage::disk('r2')->allFiles());

        $this->as($owner)->post($url, $form + ['image' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])->assertOk();
        $second = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $second);
        $this->assertNotSame($first, $second);

        $this->as($owner)->deleteJson($url)->assertNoContent();
        $this->assertSame([], Storage::disk('r2')->allFiles());
        $this->assertSame(0, MediaFile::count());
    }

    public function test_reorder_changes_the_menu_and_refuses_pages_of_another_entity(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $owner = $this->member($entity);
        $a = $this->add($owner, $entity, 'A')->json('data.id');
        $b = $this->add($owner, $entity, 'B')->json('data.id');
        $foreign = $this->add($this->member($other), $other, 'C')->json('data.id');
        $url = "/api/entities/{$entity->ulid}/pages/reorder";

        $this->as($owner)->putJson($url, ['items' => [$b, $a]])->assertNoContent();
        $this->assertSame(['b', 'a'], $this->menu($entity));

        foreach ([[$a, $foreign], [$a], [$a, $b, $foreign]] as $items) {
            $this->as($owner)->putJson($url, ['items' => $items])->assertUnprocessable();
        }
        $this->assertSame(['b', 'a'], $this->menu($entity));
    }

    public function test_only_permitted_members_of_that_entity_can_manage_pages(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $owner = $this->member($entity);
        $id = $this->add($owner, $entity)->json('data.id');
        $otherOwner = $this->member($other);
        $base = "/api/entities/{$entity->ulid}/pages";

        foreach ([$this->member($entity, false), $otherOwner, User::factory()->create()] as $user) {
            $this->as($user)->getJson($base)->assertForbidden();
            $this->add($user, $entity)->assertForbidden()->assertJsonMissingPath('feature');
            $this->as($user)->postJson("{$base}/{$id}", ['title' => 'x', 'body' => 'y'])->assertForbidden();
            $this->as($user)->putJson("{$base}/reorder", ['items' => [$id]])->assertForbidden();
            $this->as($user)->deleteJson("{$base}/{$id}")->assertForbidden();
        }
        // Lewat entitasnya sendiri, halaman orang lain tidak ketemu.
        $this->as($otherOwner)->postJson("/api/entities/{$other->ulid}/pages/{$id}", ['title' => 'x', 'body' => 'y'])->assertNotFound();
        $this->as($otherOwner)->deleteJson("/api/entities/{$other->ulid}/pages/{$id}")->assertNotFound();
        $this->assertSame('Tentang kami', EntityPage::sole()->title);
    }

    public function test_the_body_keeps_formatting_but_never_scripts(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $safe = '<h2>Fasilitas</h2><p><strong>Parkir</strong> <em>luas</em></p><ul><li><p>Musala</p></li></ul><p><a href="https://contoh.id">Situs</a></p>';

        $this->add($owner, $entity, 'Aman', ['body' => $safe])->assertCreated()->assertJsonPath('data.body', $safe);

        $body = $this->add($owner, $entity, 'Jahat', ['body' => '<p onclick="x()">Halo</p><script>alert(1)</script><a href="javascript:alert(1)">klik</a><img src=x onerror=alert(1)>'])
            ->assertCreated()->json('data.body');
        $this->assertStringContainsString('<p>Halo</p>', $body);
        $this->assertDoesNotMatchRegularExpression('/script|onclick|onerror|<img/i', $body);
        $this->assertSame($body, EntityPage::where('title', 'Jahat')->value('body'));

        // Mengubah lewat pintu yang sama.
        $id = EntityPage::where('title', 'Aman')->value('ulid');
        $this->as($owner)->postJson("/api/entities/{$entity->ulid}/pages/{$id}", ['title' => 'Aman', 'body' => '<p>Baru</p><script>1</script>'])
            ->assertOk()->assertJsonPath('data.body', '<p>Baru</p>');
    }

    public function test_plain_text_pages_become_html_once(): void
    {
        $entity = $this->entity();
        $this->add($this->member($entity), $entity)->assertCreated();
        DB::table('entity_pages')->update(['body' => "Jahit & bordir <cepat>\r\n\r\nSenin\nSelasa"]);
        $migration = require database_path('migrations/2025_01_01_000280_convert_entity_page_bodies_to_html.php');

        $migration->up();
        $migration->up();

        $this->assertSame('<p>Jahit &amp; bordir &lt;cepat&gt;</p><p>Senin<br />Selasa</p>', EntityPage::sole()->body);
    }

    public function test_bad_input_is_refused(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);

        $this->add($owner, $entity, '')->assertJsonValidationErrors('title');
        $this->add($owner, $entity, str_repeat('a', 61))->assertJsonValidationErrors('title');
        foreach (['', '<p></p>', '<p>&nbsp;</p><p> </p>', '<script>alert(1)</script>', str_repeat('a', 50001)] as $body) {
            $this->add($owner, $entity, extra: ['body' => $body])->assertJsonValidationErrors('body');
        }
        $this->add($owner, $entity, extra: ['image' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertJsonValidationErrors('image');
        $this->assertSame(0, EntityPage::count());
    }
}
