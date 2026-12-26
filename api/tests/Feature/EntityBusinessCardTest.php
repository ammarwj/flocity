<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityBusinessCard;
use App\Models\EntityLink;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BusinessCardFields;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/** Kartu nama (`business_card`): paket, wewenang, isi awal, dan gambarnya. */
class EntityBusinessCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
    }

    private function entity(bool $feature = true): Entity
    {
        $row = Feature::firstOrCreate(['key' => 'business_card'], ['name' => 'Kartu', 'type' => 'boolean', 'unit' => null]);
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

    /** Bentuk multipart sungguhan: semua nilai berupa string. */
    private function form(array $changes = [], array $fieldChanges = []): array
    {
        $fields = [];
        foreach (BusinessCardFields::FIELDS as $key => $field) {
            $fields[$key] = ['show' => '1', 'x' => (string) $field['x'], 'y' => (string) $field['y'], 'size' => (string) $field['size']];
            if ($field['max_length'] !== null) {
                $fields[$key]['text'] = "Isi {$key}";
            }
            $fields[$key] = ($fieldChanges[$key] ?? []) + $fields[$key];
        }

        return $changes + ['design' => 'blok', 'text_color' => '#1B2A47', 'fields' => $fields];
    }

    private function save(User $user, Entity $entity, array $changes = [], array $fieldChanges = [])
    {
        return $this->as($user)->post("/api/entities/{$entity->ulid}/business-card", $this->form($changes, $fieldChanges), ['Accept' => 'application/json']);
    }

    public function test_saving_needs_the_plan_feature_and_nothing_is_uploaded_without_it(): void
    {
        $with = $this->entity();
        $without = $this->entity(false);
        $image = fn () => UploadedFile::fake()->image('kartu.png', 3000, 1800);

        $this->save($this->member($without), $without, ['design' => 'custom', 'image' => $image()])
            ->assertForbidden()->assertJsonPath('feature', 'business_card');
        $this->assertSame(0, EntityBusinessCard::count());
        $this->assertSame([], Storage::disk('r2')->allFiles());

        $this->save($this->member($with), $with, ['design' => 'custom', 'image' => $image()])
            ->assertOk()->assertJsonPath('data.design', 'custom')->assertJsonPath('meta.enabled', true);
        $files = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $files);
        $this->assertSame('RIFF', substr(Storage::disk('r2')->get($files[0]), 0, 4));
        $this->assertSame([2160, 1296], [MediaFile::sole()->width, MediaFile::sole()->height]);
    }

    public function test_the_seeded_plans_include_it_from_advance_up(): void
    {
        $this->seed([FeatureSeeder::class, PlanSeeder::class]);

        $slugs = DB::table('plan_features')
            ->join('features', 'features.id', '=', 'plan_features.feature_id')
            ->join('plans', 'plans.id', '=', 'plan_features.plan_id')
            ->where('features.key', 'business_card')->where('plan_features.enabled', true)
            ->orderBy('plans.sort_order')->pluck('plans.slug')->all();
        $this->assertSame(['advance', 'premium'], $slugs);
    }

    public function test_an_unsaved_card_is_filled_from_the_profile_and_a_saved_one_is_not_overwritten(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        EntityLink::create(['entity_id' => $entity->id, 'type' => 'phone', 'value' => '0380111', 'sort_order' => 0]);

        $card = $this->as($owner)->getJson("/api/entities/{$entity->ulid}/business-card")->assertOk()
            ->assertJsonPath('data.saved', false)->assertJsonPath('meta.fields.name.max_length', 40)->json('data');
        $this->assertSame([$owner->name, $entity->name, '0380111'], [
            $card['fields']['name']['text'], $card['fields']['business']['text'], $card['fields']['phone']['text'],
        ]);
        $this->assertStringEndsWith("/{$entity->slug}", $card['fields']['website']['text']);
        // Belum ada email di profil: kosong dan tersembunyi, bukan baris hampa di kartu.
        $this->assertSame([null, false], [$card['fields']['email']['text'], $card['fields']['email']['show']]);
        $this->assertSame(0, EntityBusinessCard::count());

        $this->save($owner, $entity, [], ['name' => ['text' => 'Maria'], 'role' => ['show' => '0', 'text' => '']])->assertOk();
        $entity->update(['name' => 'Nama Baru']);

        $response = $this->as($owner)->getJson("/api/entities/{$entity->ulid}/business-card");
        // `jsonb` tidak menjaga urutan kunci; tipenya tetap diperiksa ketat di bawah.
        $this->assertEquals(['text' => 'Maria', 'show' => true, 'x' => 60, 'y' => 200, 'size' => 50], $response->json('data.fields.name'));
        $response->assertJsonPath('data.saved', true)
            ->assertJsonPath('data.fields.name.show', true)->assertJsonPath('data.fields.name.x', 60)
            ->assertJsonPath('data.fields.role.show', false)->assertJsonPath('data.fields.role.text', null)
            ->assertJsonPath('data.fields.business.text', 'Isi business');
    }

    public function test_a_long_line_pushes_the_next_one_down_on_a_new_card(): void
    {
        $gap = function (string $email): int {
            $entity = $this->entity();
            $owner = $this->member($entity);
            EntityLink::create(['entity_id' => $entity->id, 'type' => 'email', 'value' => $email, 'sort_order' => 0]);
            $fields = $this->as($owner)->getJson("/api/entities/{$entity->ulid}/business-card")->assertOk()->json('data.fields');

            return $fields['website']['y'] - $fields['email']['y'];
        };

        $this->assertSame([35, 64], [$gap('a@b.id'), $gap(str_repeat('a', 50).'@b.id')]);
    }

    public function test_the_uploaded_design_is_required_kept_replaced_and_removed(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);

        $this->save($owner, $entity, ['design' => 'custom'])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->save($owner, $entity, ['design' => 'custom', 'image' => UploadedFile::fake()->image('a.png', 900, 550)])->assertOk();
        $first = Storage::disk('r2')->allFiles();

        // Pindah ke template tidak membuang gambarnya, jadi bisa kembali tanpa unggah ulang.
        $this->save($owner, $entity, ['design' => 'terang'])->assertOk();
        $this->save($owner, $entity, ['design' => 'custom'])->assertOk();
        $this->assertSame($first, Storage::disk('r2')->allFiles());

        $this->save($owner, $entity, ['design' => 'custom', 'image' => UploadedFile::fake()->image('b.png', 900, 550)])->assertOk();
        $second = Storage::disk('r2')->allFiles();
        $this->assertCount(1, $second);
        $this->assertNotSame($first, $second);

        $this->save($owner, $entity, ['design' => 'custom', 'remove_image' => '1'])->assertJsonValidationErrors('image');
        $this->assertSame($second, Storage::disk('r2')->allFiles());
        $this->save($owner, $entity, ['design' => 'terang', 'remove_image' => '1'])->assertOk()->assertJsonPath('data.image_url', null);
        $this->assertSame([[], 0], [Storage::disk('r2')->allFiles(), MediaFile::count()]);
    }

    public function test_downgrade_keeps_the_card_and_it_can_still_be_deleted(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);
        $this->save($owner, $entity, ['design' => 'custom', 'image' => UploadedFile::fake()->image('a.png', 900, 550)])->assertOk();
        DB::table('plan_features')->update(['enabled' => false]);

        $this->as($owner)->getJson("/api/entities/{$entity->ulid}/business-card")->assertOk()
            ->assertJsonPath('meta.enabled', false)->assertJsonPath('data.saved', true)->assertJsonPath('data.design', 'custom');
        $this->save($owner, $entity)->assertForbidden();
        $this->assertCount(1, Storage::disk('r2')->allFiles());

        $this->as($owner)->deleteJson("/api/entities/{$entity->ulid}/business-card")->assertOk()->assertJsonPath('data.saved', false);
        $this->assertSame([0, 0, []], [EntityBusinessCard::count(), MediaFile::count(), Storage::disk('r2')->allFiles()]);
    }

    public function test_only_permitted_members_of_that_entity_can_see_or_change_it(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $url = "/api/entities/{$entity->ulid}/business-card";
        $this->save($this->member($entity), $entity)->assertOk();

        foreach ([$this->member($entity, false), $this->member($other), User::factory()->create()] as $user) {
            $this->as($user)->getJson($url)->assertForbidden();
            $this->save($user, $entity, ['design' => 'terang'])->assertForbidden()->assertJsonMissingPath('feature');
            $this->as($user)->deleteJson($url)->assertForbidden();
        }
        $this->assertSame('blok', EntityBusinessCard::sole()->design);
    }

    public function test_bad_input_is_refused(): void
    {
        $entity = $this->entity();
        $owner = $this->member($entity);

        foreach ([
            ['design', ['design' => 'lain'], []],
            ['text_color', ['text_color' => 'red;x'], []],
            ['image', ['image' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')], []],
            ['image', ['image' => UploadedFile::fake()->image('a.png')->size(11000)], []],
            ['fields.name.text', [], ['name' => ['text' => str_repeat('a', 41)]]],
            ['fields.name.x', [], ['name' => ['x' => '901']]],
            ['fields.qr.size', [], ['qr' => ['size' => '149']]],
            ['fields.logo.text', [], ['logo' => ['text' => 'x']]],
            ['fields', ['fields' => ['asing' => []]], []],
        ] as [$error, $changes, $fieldChanges]) {
            $this->save($owner, $entity, $changes, $fieldChanges)->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->assertSame(0, EntityBusinessCard::count());
    }
}
