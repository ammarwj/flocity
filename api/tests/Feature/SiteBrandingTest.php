<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MediaFile;
use App\Models\PlatformRole;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Logo & favicon situs (`SiteBrandingService`), super admin saja.
 *
 * Tiap penolakan diuji dengan MEMBANDINGKAN keadaan sesudahnya (setelan,
 * objek R2): assert 403/422 saja lolos di build yang menulis dulu baru
 * menolak.
 */
class SiteBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');
    }

    private function platformUser(string $slug): User
    {
        $role = PlatformRole::firstOrCreate(['slug' => $slug], ['name' => $slug]);

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function as(User $user): static
    {
        // Guard JWT menyimpan user request pertama selama satu test.
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));
    }

    private function upload(User $user, string $asset, UploadedFile $file): TestResponse
    {
        return $this->as($user)->post("/api/admin/settings/branding/{$asset}", ['file' => $file], ['Accept' => 'application/json']);
    }

    public function test_default_branding_is_null_for_anonymous_visitors(): void
    {
        $this->getJson('/api/site-branding')
            ->assertOk()
            ->assertExactJson(['data' => ['logo' => null, 'favicon' => null]]);
    }

    public function test_only_super_admin_can_upload_and_a_refused_upload_writes_nothing(): void
    {
        $super = $this->platformUser('super_admin');
        $admin = $this->platformUser('admin');
        $citizen = User::factory()->create();

        $this->upload($admin, 'logo', UploadedFile::fake()->image('logo.png', 400, 100))
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya super admin yang dapat mengubah logo dan favicon.');
        $this->upload($citizen, 'logo', UploadedFile::fake()->image('logo.png', 400, 100))->assertForbidden();

        $this->assertSame(0, PlatformSetting::count());
        $this->assertSame([], Storage::disk('r2')->allFiles());

        $this->upload($super, 'logo', UploadedFile::fake()->image('logo.png', 400, 100))->assertOk();

        $this->assertSame(1, PlatformSetting::where('key', 'site_logo')->count());
        $this->assertCount(1, Storage::disk('r2')->allFiles());

        // Admin juga tidak bisa membaca atau menghapus.
        $this->as($admin)->getJson('/api/admin/settings/branding')->assertForbidden();
        $this->as($admin)->deleteJson('/api/admin/settings/branding/logo')->assertForbidden();
        $this->assertSame(1, PlatformSetting::where('key', 'site_logo')->count());
        $this->assertCount(1, Storage::disk('r2')->allFiles());
    }

    public function test_logo_is_stored_as_webp_in_r2_and_shown_publicly_while_favicon_stays_default(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'logo', UploadedFile::fake()->image('logo.png', 2400, 600))
            ->assertOk()
            ->assertJsonPath('data.favicon', null);

        $media = MediaFile::where('ulid', PlatformSetting::where('key', 'site_logo')->value('value'))->firstOrFail();
        $bytes = Storage::disk('r2')->get($media->path);

        $this->assertStringStartsWith('RIFF', $bytes);
        $this->assertStringContainsString('WEBP', substr($bytes, 0, 16));
        $this->assertSame('image/webp', $media->mime);
        // Diperkecil ke kotak 1200x240, rasio 4:1 tetap.
        $this->assertSame([960, 240], [$media->width, $media->height]);

        $this->getJson('/api/site-branding')
            ->assertOk()
            ->assertJsonPath('data.logo.url', Storage::disk('r2')->url($media->path))
            ->assertJsonPath('data.logo.width', 960)
            ->assertJsonPath('data.logo.height', 240)
            ->assertJsonPath('data.favicon', null)
            ->assertJsonMissingPath('data.logo.path');
    }

    public function test_replacing_deletes_the_old_object_and_row_and_removing_returns_to_default(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'favicon', UploadedFile::fake()->image('a.png', 256, 256))->assertOk();
        $first = MediaFile::sole();

        $this->upload($super, 'favicon', UploadedFile::fake()->image('b.png', 1024, 1024))->assertOk();
        $second = MediaFile::sole();

        $this->assertNotSame($first->ulid, $second->ulid);
        Storage::disk('r2')->assertMissing($first->path);
        Storage::disk('r2')->assertExists($second->path);
        $this->assertSame([512, 512], [$second->width, $second->height]);

        $this->as($super)->deleteJson('/api/admin/settings/branding/favicon')
            ->assertOk()
            ->assertJsonPath('data.favicon', null);

        Storage::disk('r2')->assertMissing($second->path);
        $this->assertSame(0, MediaFile::count());
        $this->assertSame(0, PlatformSetting::count());
        $this->getJson('/api/site-branding')->assertJsonPath('data.favicon', null);
    }

    public function test_logo_and_favicon_are_independent(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'logo', UploadedFile::fake()->image('logo.png', 400, 100))->assertOk();
        $this->upload($super, 'favicon', UploadedFile::fake()->image('fav.png', 64, 64))->assertOk();

        $this->as($super)->deleteJson('/api/admin/settings/branding/favicon')->assertOk();

        $this->getJson('/api/site-branding')
            ->assertJsonPath('data.favicon', null)
            ->assertJsonPath('data.logo.width', 400);
        $this->assertCount(1, Storage::disk('r2')->allFiles());
    }

    public function test_rejects_svg_fake_extension_oversize_and_non_square_favicon_without_touching_the_current_one(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'favicon', UploadedFile::fake()->image('ok.png', 64, 64))->assertOk();
        $current = PlatformSetting::where('key', 'site_favicon')->value('value');

        $this->upload($super, 'favicon', UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload($super, 'favicon', UploadedFile::fake()->createWithContent('x.png', '<?php system($_GET["c"]); ?>'))
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload($super, 'favicon', UploadedFile::fake()->create('besar.png', 11 * 1024, 'image/png'))
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload($super, 'favicon', UploadedFile::fake()->image('lebar.png', 200, 100))
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'Favicon harus persegi (lebar sama dengan tinggi), minimal 48 x 48 piksel.');

        // Rasio yang sama ditolak untuk favicon tapi diterima untuk logo.
        $this->upload($super, 'logo', UploadedFile::fake()->image('lebar.png', 200, 100))->assertOk();

        $this->assertSame($current, PlatformSetting::where('key', 'site_favicon')->value('value'));
        $this->assertSame(2, MediaFile::count());
        $this->assertCount(2, Storage::disk('r2')->allFiles());
    }

    public function test_unknown_asset_is_not_a_route(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'banner', UploadedFile::fake()->image('x.png', 64, 64))->assertNotFound();
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_every_change_is_audited_with_its_actor(): void
    {
        $super = $this->platformUser('super_admin');

        $this->upload($super, 'logo', UploadedFile::fake()->image('logo.png', 400, 100))->assertOk();
        $this->as($super)->deleteJson('/api/admin/settings/branding/logo')->assertOk();

        $logs = AuditLog::where('action', 'platform_setting.updated')->orderBy('id')->get();

        $this->assertCount(2, $logs);
        $this->assertTrue($logs->every(fn (AuditLog $log) => $log->actor_id === $super->id));
        $this->assertSame([true, false], $logs->map(fn (AuditLog $log) => $log->changes['override'])->all());
    }
}
