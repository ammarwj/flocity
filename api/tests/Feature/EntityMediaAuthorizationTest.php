<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * CLAUDE.md "setiap akses ke data entitas tersaring keanggotaan" dan
 * "Authorization lewat Policy" — khusus untuk galeri (`entity.gallery
 * .manage`). Setiap test di sini adalah PEMBANDING (dua pemanggil,
 * satu aksi, hasil wajib beda), bukan assert tunggal.
 */
class EntityMediaAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function grantPermissionToRole(EntityRole $role, string $slug): void
    {
        $permission = Permission::firstOrCreate(
            ['slug' => $slug],
            ['scope' => 'entity', 'description' => $slug]
        );

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);
    }

    private function memberOf(Entity $entity, EntityRole $role): User
    {
        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function mediaFor(Entity $entity): EntityMedia
    {
        return EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => MediaFile::create([
                'disk' => 'r2',
                'path' => 'entities/'.$entity->ulid.'/gallery/'.uniqid().'.webp',
                'mime' => 'image/webp',
                'size_bytes' => 2048,
                'checksum' => uniqid(),
            ])->id,
            'collection' => 'gallery',
            'sort_order' => 0,
        ]);
    }

    private function token(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    /**
     * Owner (izin dari role) vs operator TANPA izin, pada media yang
     * SAMA. Satu 200/204, satu 403 — hasil beda untuk aksi identik.
     */
    public function test_member_with_gallery_permission_can_delete_but_member_without_it_cannot(): void
    {
        Storage::fake('r2');

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);
        $this->grantPermissionToRole($ownerRole, 'entity.gallery.manage');
        // operatorRole sengaja TIDAK diberi izin.

        $entity = Entity::factory()->create();
        $owner = $this->memberOf($entity, $ownerRole);
        $operator = $this->memberOf($entity, $operatorRole);

        $mediaForOwnerCall = $this->mediaFor($entity);
        $mediaForOperatorCall = $this->mediaFor($entity);

        Storage::disk('r2')->put($mediaForOwnerCall->mediaFile->path, 'x');
        Storage::disk('r2')->put($mediaForOperatorCall->mediaFile->path, 'x');

        $ownerResponse = $this->withHeader('Authorization', 'Bearer '.$this->token($owner))
            ->deleteJson("/api/entities/{$entity->ulid}/media/{$mediaForOwnerCall->mediaFile->ulid}");

        // jwt-auth mem-bind `tymon.jwt` sebagai `scoped()` — token yang
        // sudah diparse DI-CACHE di instance itu untuk sisa "siklus
        // request". Test HTTP di Laravel tidak mem-boot ulang container
        // antar panggilan dalam satu method, jadi tanpa dua baris ini
        // panggilan KEDUA diam-diam memakai identitas panggilan PERTAMA
        // walau header Authorization-nya sudah token lain (dibuktikan
        // lewat debug manual sebelum baris ini ditambahkan).
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        $operatorResponse = $this->withHeader('Authorization', 'Bearer '.$this->token($operator))
            ->deleteJson("/api/entities/{$entity->ulid}/media/{$mediaForOperatorCall->mediaFile->ulid}");

        $ownerResponse->assertNoContent();
        $operatorResponse->assertForbidden();

        // Baris owner terhapus, baris operator (ditolak) tetap ada —
        // efek nyata di database mengikuti hasil HTTP-nya.
        $this->assertDatabaseMissing('entity_media', ['id' => $mediaForOwnerCall->id]);
        $this->assertDatabaseHas('entity_media', ['id' => $mediaForOperatorCall->id]);
    }

    /**
     * Akun A (bukan anggota entitas B sama sekali) mengirim ulid
     * entitas B ke endpoint upload -> 403, isolasi antarentitas.
     */
    public function test_account_cannot_upload_media_to_another_accounts_entity(): void
    {
        Storage::fake('r2');

        $ownerRole = EntityRole::factory()->create(['slug' => 'owner']);
        $this->grantPermissionToRole($ownerRole, 'entity.gallery.manage');

        $entityOfB = Entity::factory()->create();
        $this->memberOf($entityOfB, $ownerRole);

        $userA = User::factory()->create(); // bukan anggota entitas B.

        $im = imagecreatetruecolor(10, 10);
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 10, 10));
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        $tmp = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($tmp, $bytes);
        $file = new UploadedFile($tmp, 'foto.png', 'image/png', null, true);

        $this->withHeader('Authorization', 'Bearer '.$this->token($userA))
            ->postJson("/api/entities/{$entityOfB->ulid}/media", ['file' => $file])
            ->assertForbidden();

        $this->assertSame(0, MediaFile::count());
    }
}
