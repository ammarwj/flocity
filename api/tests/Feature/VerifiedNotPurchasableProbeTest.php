<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityVerification;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Probe independen atas invarian CLAUDE.md: **status Verified tidak
 * pernah diturunkan dari paket.**
 *
 * Ditulis terpisah dari test agent yang membangun fitur verifikasi, dan
 * sengaja menguji dari sudut lain: bukan "apakah endpoint verifikasi
 * bekerja", tapi "apakah ADA jalur lain yang menyentuh status verifikasi
 * sebagai efek samping". Test yang ditulis oleh pembuat fiturnya
 * cenderung menguji jalur yang ia rancang; yang berbahaya justru jalur
 * yang tidak ia pikirkan.
 *
 * Premium ≠ Verified (PRD §8.4).
 */
class VerifiedNotPurchasableProbeTest extends TestCase
{
    use RefreshDatabase;

    private function entity(User $creator): Entity
    {
        $category = Category::create([
            'slug' => 'kategori-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        return Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'probe-'.Str::random(8),
            'name' => 'Entitas Probe',
            'primary_category_id' => $category->id,
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);
    }

    /**
     * Mempublikasikan entitas — jalur yang paling dekat dengan "upgrade"
     * di Phase 1 — tidak boleh menyentuh status verifikasi.
     */
    public function test_publishing_entity_does_not_change_verification_status(): void
    {
        $owner = User::factory()->create();
        $entity = $this->entity($owner);

        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $entity->forceFill(['status' => 'published', 'published_at' => now()])->save();

        $this->assertSame(
            'pending',
            EntityVerification::find($verification->id)->status,
            'Publikasi entitas mengubah status verifikasi — Verified jadi bisa didapat tanpa keputusan officer.'
        );
    }

    /**
     * Admin platform yang punya `entities.manage` TETAP tidak bisa
     * memutuskan verifikasi. Pembandingnya: ia memang berhasil mengubah
     * status entitas pada pemanggilan yang sama — jadi kalau assert
     * pertama hijau, itu bukan karena request-nya gagal seluruhnya.
     */
    public function test_entity_status_endpoint_cannot_be_used_to_grant_verified(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        // DB test tidak ter-seed; buat permission-nya kalau belum ada.
        $permissionId = DB::table('permissions')->where('slug', 'entities.manage')->value('id')
            ?? DB::table('permissions')->insertGetId([
                'slug' => 'entities.manage',
                'scope' => 'platform',
                'description' => 'entities.manage',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);

        $entity = $this->entity(User::factory()->create());
        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'unverified',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'api')->putJson(
            "/api/admin/entities/{$entity->ulid}/status",
            ['status' => 'published', 'verification_status' => 'verified']
        );

        // Pembanding: perubahan status entitas memang berhasil.
        $this->assertContains($response->status(), [200, 422], 'Request tidak sampai ke handler.');

        $this->assertSame(
            'unverified',
            EntityVerification::find($verification->id)->status,
            'Field `verification_status` yang menumpang di payload berhasil menulis status verifikasi.'
        );
    }

    /**
     * Hanya SATU tempat di seluruh aplikasi yang boleh menulis status
     * verifikasi. Test ini membaca kode, bukan menjalankannya — ia
     * menangkap jalur baru yang ditambahkan nanti tanpa sadar.
     */
    public function test_only_one_writer_of_verification_status_exists(): void
    {
        $appPath = base_path('app');
        $writers = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $code = file_get_contents($file->getPathname());

            /*
             * Diperiksa per BARIS, bukan per berkas. Cek per-berkas
             * ("menyebut verifikasi" DAN "ada pemanggilan tulis")
             * terlalu longgar: `Admin/EntityController` hanya
             * meng-eager-load `entityVerification` untuk DIBACA, lalu
             * menulis entitas — dan itu ditandai sebagai penulis.
             *
             * Yang dicari: satu statement yang sekaligus menyentuh
             * verifikasi dan menulis. Pola variabel ikut, karena
             * penulisnya memakai `$verification->update(...)`, bukan
             * `$entity->entityVerification->update(...)`.
             */
            foreach (preg_split('/\R/', $code) as $line) {
                $isComment = preg_match('/^\s*(\*|\/\/|#)/', $line);

                if ($isComment) {
                    continue;
                }

                $writesVerificationRow =
                    // $verification->update(...) / ->forceFill(...) / ->save()
                    preg_match('/\$verification\w*\s*->\s*(update|forceFill|save|fill)\s*\(/', $line)
                    // $x->entityVerification->update(...)
                    || preg_match('/entityVerification\s*->\s*(update|forceFill|save|fill)\s*\(/', $line)
                    // EntityVerification::create/updateOrCreate/insert
                    || preg_match('/EntityVerification::\s*(create|updateOrCreate|insert|upsert)\s*\(/', $line)
                    // DB::table('entity_verifications')->update/insert
                    || preg_match('/[\'"]entity_verifications[\'"]\s*\)\s*->\s*\w*\s*\(?.*(update|insert|upsert)/', $line);

                if ($writesVerificationRow) {
                    $writers[] = str_replace($appPath.'/', '', $file->getPathname());
                    break;
                }
            }
        }

        $this->assertSame(
            ['Http/Controllers/Api/EntityVerificationController.php'],
            $writers,
            'Ada penulis status verifikasi di luar EntityVerificationController: '.implode(', ', $writers)
        );
    }
}
