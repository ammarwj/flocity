<?php

namespace Tests\Concerns;

use App\Models\Advertisement;
use App\Models\Advertiser;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fixture iklan Tahap 7. Memanggil `fakeR2()` di setUp supaya
 * `Storage::disk('r2')->url()` tidak menyentuh bucket nyata.
 */
trait BuildsAdFixtures
{
    protected function fakeR2(): void
    {
        Storage::fake('r2');
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    protected function platformUser(array $permissionSlugs, ?PlatformRole $role = null): User
    {
        $role ??= PlatformRole::factory()->create(['slug' => 'admin-'.uniqid()]);

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['scope' => 'platform', 'description' => $slug]
            );

            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'role_scope' => 'platform',
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    protected function advertiser(array $overrides = []): Advertiser
    {
        return Advertiser::create($overrides + [
            'name' => 'Pengiklan '.uniqid(),
            'contact' => ['name' => 'Budi PIC', 'phone' => '08123456789', 'email' => 'pic@pengiklan.test'],
            'is_active' => true,
        ]);
    }

    protected function bannerFile(): MediaFile
    {
        $path = 'ads/fixture/'.uniqid().'.webp';
        Storage::disk('r2')->put($path, 'x');

        return MediaFile::create([
            'disk' => 'r2', 'path' => $path, 'mime' => 'image/webp',
            'size_bytes' => 1, 'width' => 640, 'height' => 200, 'checksum' => 'c',
        ]);
    }

    /**
     * Iklan yang SEDANG TAYANG kecuali ditimpa. Status ditulis lewat
     * `forceFill` — di test, bukan di kode produksi.
     *
     * @param  array<string, mixed>  $overrides  atribut (termasuk `status`, `advertiser_id`)
     */
    protected function ad(array $overrides = []): Advertisement
    {
        $status = $overrides['status'] ?? 'active';
        unset($overrides['status']);

        $ad = new Advertisement([
            'title' => $overrides['title'] ?? 'Iklan '.uniqid(),
            'placement' => $overrides['placement'] ?? 'home',
            'starts_at' => $overrides['starts_at'] ?? now()->subDay(),
            'ends_at' => $overrides['ends_at'] ?? now()->addDay(),
            'target_url' => array_key_exists('target_url', $overrides) ? $overrides['target_url'] : 'https://pengiklan.test/promo',
        ]);
        $ad->advertiser_id = $overrides['advertiser_id'] ?? $this->advertiser()->id;
        $ad->target_entity_id = $overrides['target_entity_id'] ?? null;
        $ad->media_file_id = array_key_exists('media_file_id', $overrides) ? $overrides['media_file_id'] : $this->bannerFile()->id;
        $ad->save();
        $ad->forceFill(['status' => $status])->save();

        return $ad->refresh();
    }
}
