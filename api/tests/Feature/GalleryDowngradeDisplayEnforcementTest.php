<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\FeatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tugas qa 2026-12-09 — invarian CLAUDE.md "downgrade menyembunyikan,
 * tidak menghapus": batas ditegakkan saat TAMBAH dan saat TAMPIL.
 * Pasangan wajib: jumlah baris di database vs jumlah yang tampil di
 * profil publik, sesudah downgrade.
 *
 * TEMUAN, dicatat di sini bukan ditambal: profil publik
 * (`EntityPublicResource` + `DirectoryController::show()`) TIDAK
 * mengekspos galeri SAMA SEKALI saat ini — `grep` atas kedua berkas
 * tidak menemukan referensi `entityMedia`/`gallery`. Penegakan "saat
 * tampil" didokumentasikan sebagai pekerjaan Tahap 5
 * (docs/phase2-progress.md baris 383: "api/app/Http/Resources
 * /EntityPublicResource.php + .../DirectoryController.php — penegakan
 * batas SAAT TAMPIL"), bukan Tahap 2 yang sedang diuji di sini — jadi
 * ini bukan bug regresi, tapi memang belum ada jalur untuk diuji.
 * Test di bawah membuktikan separuh invarian yang SUDAH berlaku
 * (data tidak dihapus) dan mendokumentasikan separuh yang belum ada
 * (tidak ada "jumlah tampil" untuk dibandingkan, karena tidak ada
 * field itu sama sekali di response publik).
 */
class GalleryDowngradeDisplayEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function galleryFeature(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
    }

    /**
     * Entitas dengan 10 baris `entity_media` (paket besar), lalu
     * langganannya kedaluwarsa jauh melewati grace -> paket efektif
     * turun ke default (limit kecil). PEMBANDING: 10 baris di
     * database (tidak terhapus) vs field yang tampil di profil
     * publik.
     */
    public function test_rows_survive_downgrade_but_public_profile_has_no_gallery_field_to_compare_against(): void
    {
        $defaultPlan = Plan::factory()->default()->create();
        $defaultPlan->features()->attach($this->galleryFeature()->id, ['value' => 3, 'enabled' => true]);

        $bigPlan = Plan::factory()->create();
        $bigPlan->features()->attach($this->galleryFeature()->id, ['value' => 30, 'enabled' => true]);

        $entity = Entity::factory()->create(['status' => 'published', 'published_at' => now()]);

        Subscription::factory()->expired(10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $bigPlan->id,
        ]);

        for ($i = 0; $i < 10; $i++) {
            EntityMedia::create([
                'entity_id' => $entity->id,
                'media_file_id' => MediaFile::create([
                    'disk' => 'r2',
                    'path' => 'entities/'.$entity->ulid.'/gallery/'.uniqid().'.webp',
                    'mime' => 'image/webp',
                    'size_bytes' => 2048,
                    'checksum' => uniqid(),
                ])->id,
                'collection' => 'gallery',
                'sort_order' => $i,
            ]);
        }

        // Paket efektif entitas ini SUDAH turun ke default (limit 3) —
        // langganannya kedaluwarsa jauh melewati grace.
        $this->assertSame(3, FeatureResolver::limit($entity, 'gallery_max_photos'));

        // PEMBANDING sisi pertama: 10 baris tetap ada di database,
        // tidak terhapus oleh downgrade (ini bagian invarian yang
        // SUDAH benar — tidak ada jalur DELETE akibat downgrade).
        $this->assertSame(10, \DB::table('entity_media')->where('entity_id', $entity->id)->count());

        // PEMBANDING sisi kedua, yang TIDAK BISA dibuktikan hari ini:
        // profil publik tidak punya field galeri sama sekali untuk
        // dihitung. Ini bukan "0 foto tampil karena batas ditegakkan"
        // — ini "tidak ada jalur tampil sama sekali".
        $publicResponse = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $this->assertArrayNotHasKey(
            'gallery',
            $publicResponse->json(),
            'TEMUAN: profil publik belum punya field galeri sama sekali (dijadwalkan Tahap 5, docs/phase2-progress.md baris 383) — penegakan batas "saat tampil" tidak bisa diuji karena jalur tampilnya belum ada.'
        );
    }
}
