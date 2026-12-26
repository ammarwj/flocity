<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Advertiser;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/**
 * Admin iklan (Tahap 7). Pasangan pembanding di tiap gerbang: dua admin
 * ber-role identik dengan izin berbeda, entitas owner vs staf platform.
 */
class AdvertisementAdminTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    private const STAFF_MESSAGE = 'Hanya staf platform yang dapat mengakses area ini.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeR2();
    }

    private function store(User $actor, array $override = [])
    {
        return $this->actingAs($actor)->postJson('/api/admin/advertisements', $override + [
            'advertiser' => $this->advertiser()->ulid,
            'title' => 'Promo',
            'placement' => 'home',
            'starts_at' => now()->subHour()->toIso8601String(),
            'ends_at' => now()->addDays(7)->toIso8601String(),
            'target_url' => 'https://pengiklan.test/promo',
        ]);
    }

    // ---- gerbang ----

    /**
     * Pemilik entitas (`platform_role_id` NULL) vs staf platform ber-izin,
     * di SELURUH rute admin iklan. Yang di-assert PESAN middleware,
     * bukan status: Policy di belakangnya juga akan menjawab 403.
     */
    public function test_entity_owner_is_stopped_by_platform_staff_middleware_on_every_ad_route_while_staff_passes(): void
    {
        $owner = User::factory()->create(['platform_role_id' => null]);
        $staff = $this->platformUser(['ads.manage', 'ads.publish']);
        $ad = $this->ad(['status' => 'draft']);
        $advertiser = $ad->advertiser;

        $calls = [
            ['getJson', '/api/admin/advertisers'],
            ['postJson', '/api/admin/advertisers'],
            ['getJson', "/api/admin/advertisers/{$advertiser->ulid}"],
            ['putJson', "/api/admin/advertisers/{$advertiser->ulid}"],
            ['deleteJson', "/api/admin/advertisers/{$advertiser->ulid}"],
            ['getJson', '/api/admin/advertisements'],
            ['postJson', '/api/admin/advertisements'],
            ['getJson', "/api/admin/advertisements/{$ad->ulid}"],
            ['putJson', "/api/admin/advertisements/{$ad->ulid}"],
            ['deleteJson', "/api/admin/advertisements/{$ad->ulid}"],
            ['postJson', "/api/admin/advertisements/{$ad->ulid}/image"],
            ['postJson', "/api/admin/advertisements/{$ad->ulid}/publish"],
            ['postJson', "/api/admin/advertisements/{$ad->ulid}/pause"],
            ['postJson', "/api/admin/advertisements/{$ad->ulid}/reject"],
            ['getJson', "/api/admin/advertisements/{$ad->ulid}/stats"],
        ];

        foreach ($calls as [$method, $url]) {
            $response = $this->actingAs($owner)->{$method}($url);
            $response->assertStatus(403);
            $this->assertSame(self::STAFF_MESSAGE, $response->json('message'), "{$method} {$url}: bukan ditolak middleware staf");
        }

        // pembanding: staf platform tidak pernah mendapat pesan itu
        $this->actingAs($staff)->getJson('/api/admin/advertisements')->assertOk();
        $this->actingAs($staff)->getJson('/api/admin/advertisers')->assertOk();
    }

    public function test_anonymous_gets_401_on_admin_and_nothing_on_public_requires_a_token(): void
    {
        $this->getJson('/api/admin/advertisements')->assertUnauthorized();
        $this->postJson('/api/admin/advertisements')->assertUnauthorized();
        $this->getJson('/api/ads?placement=home')->assertOk();
    }

    public function test_staff_without_any_ads_permission_is_forbidden_by_policy_not_by_middleware(): void
    {
        $nobody = $this->platformUser(['entities.view']);
        $ad = $this->ad(['status' => 'draft']);

        foreach ([
            ['getJson', '/api/admin/advertisements'],
            ['getJson', "/api/admin/advertisements/{$ad->ulid}"],
            ['getJson', '/api/admin/advertisers'],
            ['postJson', "/api/admin/advertisements/{$ad->ulid}/publish"],
        ] as [$method, $url]) {
            $response = $this->actingAs($nobody)->{$method}($url);
            $response->assertStatus(403);
            $this->assertNotSame(self::STAFF_MESSAGE, $response->json('message'));
        }
    }

    /**
     * Dua admin, role IDENTIK, iklan SAMA: `manage` bisa update tapi 403 di
     * publish; `publish` kebalikannya.
     */
    public function test_manage_vs_publish_on_identical_role_and_same_ad(): void
    {
        // Role IDENTIK TANPA izin iklan; bedanya hanya izin per-anggota.
        $role = PlatformRole::factory()->create(['slug' => 'admin-iklan']);
        $manager = User::factory()->create(['platform_role_id' => $role->id]);
        $publisher = User::factory()->create(['platform_role_id' => $role->id]);
        $this->grant($manager, 'ads.manage', $manager);
        $this->grant($publisher, 'ads.publish', $manager);
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['title' => 'Baru'])->assertOk();
        $this->actingAs($manager)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertStatus(403);
        $this->assertSame('draft', $ad->fresh()->status);

        $this->actingAs($publisher)->putJson("/api/admin/advertisements/{$ad->ulid}", ['title' => 'Ganti'])->assertStatus(403);
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame('Baru', $ad->fresh()->title);
    }

    /**
     * Menjeda iklan yang sedang tayang adalah wewenang penerbit juga:
     * `manage`-only tidak bisa, `publish`-only bisa. Sabotase
     * `AdvertisementPolicy::pause()` -> `true` sebelumnya lolos tanpa
     * satu test merah.
     */
    public function test_pause_is_a_publish_power_manage_only_and_unprivileged_staff_cannot_pause_a_live_ad(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $publisher = $this->platformUser(['ads.publish']);
        $nobody = $this->platformUser(['entities.view']);
        $ad = $this->ad();

        $this->actingAs($manager)->postJson("/api/admin/advertisements/{$ad->ulid}/pause")->assertStatus(403);
        $this->actingAs($nobody)->postJson("/api/admin/advertisements/{$ad->ulid}/pause")->assertStatus(403);
        $this->assertSame('active', $ad->fresh()->status);

        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ad->ulid}/pause")->assertOk();
        $this->assertSame('paused', $ad->fresh()->status);
    }

    public function test_deny_override_beats_role_grant_for_publish(): void
    {
        $role = $this->platformUser(['ads.publish'])->platformRole;
        $granted = User::factory()->create(['platform_role_id' => $role->id]);
        $denied = User::factory()->create(['platform_role_id' => $role->id]);
        $this->grant($denied, 'ads.publish', $granted, 'deny');
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($granted)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertOk();
        $ad->forceFill(['status' => 'draft'])->save();
        $this->actingAs($denied)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertStatus(403);
    }

    /**
     * Seeder sungguhan: super admin bisa mengelola iklan; `admin` polos
     * (lantai) tidak — `ads.*` tidak masuk lantai role admin.
     */
    public function test_seeded_super_admin_can_manage_ads_but_seeded_plain_admin_cannot(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $super = User::factory()->create(['platform_role_id' => PlatformRole::where('slug', 'super_admin')->value('id')]);
        $admin = User::factory()->create(['platform_role_id' => PlatformRole::where('slug', 'admin')->value('id')]);

        $this->actingAs($super)->getJson('/api/admin/advertisements')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/advertisements')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/admin/advertisers')->assertStatus(403);
    }

    private function grant(User $user, string $slug, User $by, string $effect = 'grant'): void
    {
        DB::table('user_platform_permissions')->insert([
            'user_id' => $user->id,
            'permission_id' => Permission::firstOrCreate(['slug' => $slug], ['scope' => 'platform', 'description' => $slug])->id,
            'effect' => $effect,
            'granted_by' => $by->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- penulisan ----

    public function test_store_ignores_status_id_ulid_and_foreign_keys_smuggled_in_payload(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $other = $this->advertiser();

        $response = $this->store($manager, [
            'status' => 'active', 'id' => 999999, 'ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'advertiser_id' => $other->id, 'media_file_id' => $this->bannerFile()->id,
            'target_entity_id' => Entity::factory()->published()->create()->id,
        ])->assertCreated();

        $ad = Advertisement::where('ulid', $response->json('data.ulid'))->firstOrFail();
        $this->assertSame('draft', $ad->status);
        $this->assertNotSame(999999, $ad->id);
        $this->assertNotSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $ad->ulid);
        $this->assertNotSame($other->id, $ad->advertiser_id);
        $this->assertNull($ad->media_file_id);
        $this->assertNull($ad->target_entity_id);
    }

    public function test_update_cannot_change_status_even_for_manage_and_status_is_not_fillable(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['status' => 'active', 'title' => 'x'])->assertOk();
        $this->assertSame('draft', $ad->fresh()->status);
        $this->assertNotContains('status', (new Advertisement)->getFillable());
    }

    public function test_store_validation_names_the_field_and_enforces_lengths(): void
    {
        $manager = $this->platformUser(['ads.manage']);

        $this->store($manager, ['title' => str_repeat('a', 151)])->assertStatus(422)->assertJsonValidationErrors('title');
        $this->store($manager, ['placement' => 'sidebar'])->assertStatus(422)->assertJsonValidationErrors('placement');
        $this->store($manager, ['advertiser' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertStatus(422)->assertJsonValidationErrors('advertiser');
        $this->store($manager, ['starts_at' => now()->addDays(3)->toIso8601String(), 'ends_at' => now()->addDay()->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->store($manager, ['target_url' => 'https://pengiklan.test/'.str_repeat('a', 2100)])->assertStatus(422)->assertJsonValidationErrors('target_url');
    }

    public function test_advertiser_crud_limits_contact_shape_and_protects_those_with_ads(): void
    {
        $manager = $this->platformUser(['ads.manage']);

        $this->actingAs($manager)->postJson('/api/admin/advertisers', [
            'name' => 'PT Maju', 'contact' => ['name' => 'A', 'extra' => 'x'],
        ])->assertStatus(422);
        $this->actingAs($manager)->postJson('/api/admin/advertisers', ['name' => str_repeat('a', 151)])->assertStatus(422)->assertJsonValidationErrors('name');

        $created = $this->actingAs($manager)->postJson('/api/admin/advertisers', [
            'name' => 'PT Maju', 'contact' => ['name' => 'Ani', 'email' => 'ani@maju.test'],
        ])->assertCreated();
        $this->assertSame('ani@maju.test', $created->json('data.contact.email'));

        $ulid = $created->json('data.ulid');
        $this->actingAs($manager)->putJson("/api/admin/advertisers/{$ulid}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->actingAs($manager)->deleteJson("/api/admin/advertisers/{$ulid}")->assertNoContent();

        $withAd = $this->ad()->advertiser;
        $this->actingAs($manager)->deleteJson("/api/admin/advertisers/{$withAd->ulid}")->assertStatus(422);
        $this->assertNotNull(Advertiser::find($withAd->id));
    }

    public function test_deactivating_the_advertiser_pulls_its_live_ads_without_touching_their_status(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad();
        $this->getJson('/api/ads?placement=home')->assertJsonCount(1, 'data');

        $this->actingAs($manager)->putJson("/api/admin/advertisers/{$ad->advertiser->ulid}", ['is_active' => false])->assertOk();

        $this->getJson('/api/ads?placement=home')->assertJsonCount(0, 'data');
        $this->assertSame('active', $ad->fresh()->status);
    }

    // ---- terbit ----

    public function test_publish_requires_banner_target_and_future_end_and_pause_requires_active(): void
    {
        $publisher = $this->platformUser(['ads.publish']);
        $noBanner = $this->ad(['status' => 'draft', 'media_file_id' => null]);
        $past = $this->ad(['status' => 'draft', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);
        $ok = $this->ad(['status' => 'draft']);

        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$noBanner->ulid}/publish")->assertStatus(422)->assertJsonValidationErrors('media');
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$past->ulid}/publish")->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ok->ulid}/pause")->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ok->ulid}/publish")->assertOk()->assertJsonPath('data.is_live', true);
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ok->ulid}/publish")->assertStatus(422);
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ok->ulid}/pause")->assertOk()->assertJsonPath('data.is_live', false);
        $this->getJson('/api/ads?placement=home')->assertJsonCount(0, 'data');
    }

    public function test_publish_pause_and_return_to_draft_are_audited_with_the_actor(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $publisher = $this->platformUser(['ads.publish']);
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertOk();
        $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['title' => 'Judul lain'])->assertOk();
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->assertOk();
        $this->actingAs($publisher)->postJson("/api/admin/advertisements/{$ad->ulid}/pause")->assertOk();

        $logs = AuditLog::where('subject_type', 'advertisement')->where('subject_id', $ad->id)->orderBy('id')->get();
        $actions = $logs->pluck('action')->all();
        foreach (['advertisement.published', 'advertisement.returned_to_draft', 'advertisement.paused', 'advertisement.updated'] as $expected) {
            $this->assertContains($expected, $actions);
        }
        $this->assertNull($logs->firstWhere(fn ($l) => $l->actor_id === null), 'ada log iklan tanpa aktor');
        $this->assertSame($publisher->id, $logs->firstWhere('action', 'advertisement.published')->actor_id);
        $this->assertSame($manager->id, $logs->firstWhere('action', 'advertisement.returned_to_draft')->actor_id);
    }

    /**
     * `ads.manage` tidak boleh menukar tujuan iklan yang SUDAH disetujui
     * penerbit tanpa persetujuan baru — dibandingkan dengan perubahan
     * jadwal yang tidak mencabutnya.
     */
    public function test_manage_changing_content_of_a_live_ad_pulls_it_back_to_draft_but_changing_dates_does_not(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad();

        $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['ends_at' => now()->addDays(30)->toIso8601String()])->assertOk();
        $this->assertSame('active', $ad->fresh()->status);

        $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['target_url' => 'https://pengiklan.test/lain'])->assertOk();
        $this->assertSame('draft', $ad->fresh()->status);
        $this->getJson('/api/ads?placement=home')->assertJsonCount(0, 'data');
    }

    // ---- banner ----

    public function test_banner_is_converted_to_webp_stored_in_r2_and_replaced_banner_object_is_deleted(): void
    {
        config(['media.max_edge.ad' => 400]);
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad(['status' => 'draft', 'media_file_id' => null]);

        $first = $this->actingAs($manager)->post("/api/admin/advertisements/{$ad->ulid}/image", [
            'file' => UploadedFile::fake()->image('banner.png', 800, 300),
        ], ['Accept' => 'application/json'])->assertOk();

        $media = MediaFile::findOrFail($ad->fresh()->media_file_id);
        $this->assertSame('image/webp', $media->mime);
        $this->assertSame([400, 150], [$media->width, $media->height]);
        $this->assertStringEndsWith('.webp', $media->path);
        $this->assertStringStartsWith('ads/'.$ad->ulid.'/', $media->path);
        Storage::disk('r2')->assertExists($media->path);
        $this->assertStringStartsWith('RIFF', Storage::disk('r2')->get($media->path));
        $this->assertStringContainsString('WEBP', substr(Storage::disk('r2')->get($media->path), 0, 16));
        $this->assertNotNull($first->json('data.image.url'));

        $oldPath = $media->path;
        $this->actingAs($manager)->post("/api/admin/advertisements/{$ad->ulid}/image", [
            'file' => UploadedFile::fake()->image('baru.jpg', 640, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('r2')->assertMissing($oldPath);
        $this->assertNull(MediaFile::find($media->id));
        Storage::disk('r2')->assertExists(MediaFile::findOrFail($ad->fresh()->media_file_id)->path);
    }

    public function test_banner_upload_rejects_over_10mb_svg_and_fake_extension_but_accepts_a_real_image(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad(['status' => 'draft', 'media_file_id' => null]);
        $url = "/api/admin/advertisements/{$ad->ulid}/image";
        $h = ['Accept' => 'application/json'];

        $this->actingAs($manager)->post($url, ['file' => UploadedFile::fake()->create('besar.png', 11 * 1024, 'image/png')], $h)->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($manager)->post($url, ['file' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], $h)->assertStatus(422);
        $this->actingAs($manager)->post($url, ['file' => UploadedFile::fake()->createWithContent('x.png', '<?php system($_GET["c"]); ?>')], $h)->assertStatus(422);
        $this->assertNull($ad->fresh()->media_file_id);

        $this->actingAs($manager)->post($url, ['file' => UploadedFile::fake()->image('ok.png', 300, 100)], $h)->assertOk();
        $this->assertNotNull($ad->fresh()->media_file_id);
    }

    public function test_publisher_without_manage_cannot_upload_a_banner(): void
    {
        $publisher = $this->platformUser(['ads.publish']);
        $ad = $this->ad(['status' => 'draft', 'media_file_id' => null]);

        $this->actingAs($publisher)->post("/api/admin/advertisements/{$ad->ulid}/image", [
            'file' => UploadedFile::fake()->image('a.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(403);
        $this->assertNull($ad->fresh()->media_file_id);
    }

    public function test_replacing_the_banner_of_a_live_ad_pulls_it_back_to_draft(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad();

        $this->actingAs($manager)->post("/api/admin/advertisements/{$ad->ulid}/image", [
            'file' => UploadedFile::fake()->image('a.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('draft', $ad->fresh()->status);
    }

    /**
     * Temuan audit Tahap 2: objek R2 yang tertinggal bisa diunduh selamanya.
     * Dibandingkan: sebelum hapus ada, sesudah hapus tidak.
     */
    public function test_deleting_an_ad_removes_the_r2_object_the_media_row_and_the_public_listing(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad();
        $path = $ad->mediaFile->path;
        $mediaId = $ad->media_file_id;
        Storage::disk('r2')->assertExists($path);

        $this->actingAs($manager)->deleteJson("/api/admin/advertisements/{$ad->ulid}")->assertNoContent();

        Storage::disk('r2')->assertMissing($path);
        $this->assertNull(MediaFile::find($mediaId));
        $this->assertSoftDeleted('advertisements', ['id' => $ad->id]);
        $this->getJson('/api/ads?placement=home')->assertJsonCount(0, 'data');
        $this->get("/api/ads/{$ad->ulid}/click")->assertNotFound();
        $this->assertNotNull(AuditLog::where('action', 'advertisement.deleted')->where('actor_id', $manager->id)->first());
    }

    // ---- statistik admin ----

    public function test_stats_endpoint_returns_daily_rows_and_totals_for_manage_but_not_for_publish_only(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $publisher = $this->platformUser(['ads.publish']);
        $ad = $this->ad();

        $this->get("/api/ads/{$ad->ulid}/click")->assertStatus(302);
        $this->postJson("/api/ads/{$ad->ulid}/impression")->assertNoContent();
        $this->postJson("/api/ads/{$ad->ulid}/impression")->assertNoContent();

        $response = $this->actingAs($manager)->getJson("/api/admin/advertisements/{$ad->ulid}/stats")->assertOk();
        $this->assertSame(['impressions' => 2, 'clicks' => 1], $response->json('data.totals'));
        $this->assertCount(1, $response->json('data.days'));

        $this->actingAs($publisher)->getJson("/api/admin/advertisements/{$ad->ulid}/stats")->assertStatus(403);
        $this->actingAs($manager)->getJson("/api/admin/advertisements/{$ad->ulid}/stats?from=bukan-tanggal")->assertStatus(422);
    }

    /**
     * Sabotase `is_live` -> `status === 'active'` sebelumnya lolos: iklan
     * `active` yang jadwalnya sudah lewat HARUS `is_live=false` — admin
     * tidak boleh diberi jawaban "boleh tayang" yang beda dari publik.
     */
    public function test_admin_is_live_flag_follows_the_window_not_the_status_column(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $running = $this->ad();
        $expired = $this->ad(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);
        $future = $this->ad(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);

        $get = fn ($ad) => $this->actingAs($manager)->getJson("/api/admin/advertisements/{$ad->ulid}")->json('data');

        $this->assertTrue($get($running)['is_live']);
        $this->assertFalse($get($expired)['is_live']);
        $this->assertSame('ended', $get($expired)['schedule_phase']);
        $this->assertSame('active', $get($expired)['status']);
        $this->assertFalse($get($future)['is_live']);
        $this->assertSame('scheduled', $get($future)['schedule_phase']);
    }

    public function test_stats_range_is_clamped_to_366_days(): void
    {
        $manager = $this->platformUser(['ads.manage']);
        $ad = $this->ad();

        $data = $this->actingAs($manager)
            ->getJson("/api/admin/advertisements/{$ad->ulid}/stats?from=2000-01-01&to=2026-12-17")
            ->assertOk()->json('data');

        $days = (strtotime($data['to']) - strtotime($data['from'])) / 86400;
        $this->assertSame(366.0, (float) $days);
    }

    // ---- label di setiap representasi ----

    /**
     * API tidak punya bentuk "iklan tanpa label": SETIAP permukaan yang
     * mengirim iklan — publik dan admin, daftar/detail/tulis/terbit —
     * membawa `label` = "Sponsor".
     */
    public function test_every_response_that_carries_an_ad_carries_the_sponsor_label(): void
    {
        $manager = $this->platformUser(['ads.manage', 'ads.publish']);
        $ad = $this->ad(['status' => 'draft']);
        $created = $this->store($manager)->assertCreated();

        $bodies = [
            $created->json('data'),
            $this->actingAs($manager)->getJson('/api/admin/advertisements')->json('data.0'),
            $this->actingAs($manager)->getJson("/api/admin/advertisements/{$ad->ulid}")->json('data'),
            $this->actingAs($manager)->putJson("/api/admin/advertisements/{$ad->ulid}", ['title' => 'x'])->json('data'),
            $this->actingAs($manager)->postJson("/api/admin/advertisements/{$ad->ulid}/publish")->json('data'),
            $this->actingAs($manager)->postJson("/api/admin/advertisements/{$ad->ulid}/pause")->json('data'),
        ];

        $this->app['auth']->forgetGuards();
        $publicItem = $this->ad(['status' => 'active']);
        $bodies[] = $this->getJson('/api/ads?placement=home')->json('data.0');

        foreach ($bodies as $i => $body) {
            $this->assertSame('Sponsor', $body['label'] ?? null, "representasi #{$i} tanpa label");
        }
        $this->assertNotNull($publicItem);
    }

    public function test_entity_deleted_target_keeps_the_ad_from_going_live_but_does_not_break_deletion(): void
    {
        $entity = Entity::factory()->published()->create();
        $ad = $this->ad(['target_url' => null, 'target_entity_id' => $entity->id]);
        $this->getJson('/api/ads?placement=home')->assertJsonCount(1, 'data');

        DB::table('entities')->where('id', $entity->id)->delete();

        $this->assertNull($ad->fresh()->target_entity_id);
        $this->getJson('/api/ads?placement=home')->assertJsonCount(0, 'data');
    }
}
