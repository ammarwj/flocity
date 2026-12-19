<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\Feature;
use App\Models\MediaFile;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Logo & cover di profil publik (field baru 2026-12-20). Cover adalah
 * fitur paket `custom_cover`, jadi ia ditegakkan saat TAMPIL — bukan
 * hanya saat unggah: "downgrade menyembunyikan, tidak menghapus"
 * (CLAUDE.md "Paket & batas fitur"). Setiap test membandingkan dua
 * entitas, bukan meng-assert satu.
 */
class PublicProfileCoverLogoTest extends TestCase
{
    use RefreshDatabase;

    private function entityWithCover(bool $customCover): Entity
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'custom_cover'],
            ['name' => 'custom_cover', 'type' => 'boolean', 'unit' => null],
        );
        $plan = Plan::factory()->create(['slug' => 'probe-'.uniqid()]);
        $plan->features()->attach($feature->id, ['value' => 0, 'enabled' => $customCover]);

        $entity = Entity::factory()->published()->create();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

        $this->media($entity, 'cover', 1600, 600);
        $this->media($entity, 'logo', 400, 400);

        return $entity;
    }

    private function media(Entity $entity, string $collection, int $width, int $height): EntityMedia
    {
        return EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => MediaFile::create([
                'disk' => 'r2',
                'path' => 'entities/'.$entity->ulid.'/'.$collection.'/'.uniqid().'.webp',
                'mime' => 'image/webp',
                'size_bytes' => 2048,
                'width' => $width,
                'height' => $height,
                'checksum' => uniqid(),
            ])->id,
            'collection' => $collection,
            'sort_order' => 0,
        ]);
    }

    public function test_cover_shows_only_when_plan_has_custom_cover_but_the_row_survives_either_way(): void
    {
        $withFeature = $this->entityWithCover(true);
        $withoutFeature = $this->entityWithCover(false);

        $this->getJson("/api/entities/{$withFeature->slug}/public")
            ->assertOk()
            ->assertJsonPath('data.cover.width', 1600)
            ->assertJsonPath('data.cover.height', 600);

        $this->getJson("/api/entities/{$withoutFeature->slug}/public")
            ->assertOk()
            ->assertJsonPath('data.cover', null);

        // Disembunyikan, bukan dihapus: baris cover kedua entitas tetap ada.
        $this->assertSame(1, EntityMedia::where('entity_id', $withFeature->id)->where('collection', 'cover')->count());
        $this->assertSame(1, EntityMedia::where('entity_id', $withoutFeature->id)->where('collection', 'cover')->count());
    }

    public function test_logo_is_public_regardless_of_plan(): void
    {
        $withFeature = $this->entityWithCover(true);
        $withoutFeature = $this->entityWithCover(false);

        foreach ([$withFeature, $withoutFeature] as $entity) {
            $this->getJson("/api/entities/{$entity->slug}/public")
                ->assertOk()
                ->assertJsonPath('data.logo.width', 400);
        }

        $bare = Entity::factory()->published()->create();
        $this->getJson("/api/entities/{$bare->slug}/public")
            ->assertOk()
            ->assertJsonPath('data.logo', null)
            ->assertJsonPath('data.cover', null);
    }

    public function test_newest_cover_wins_and_internal_media_ids_do_not_leak(): void
    {
        $entity = $this->entityWithCover(true);
        $this->media($entity, 'cover', 1200, 500);

        $cover = $this->getJson("/api/entities/{$entity->slug}/public")
            ->assertOk()
            ->assertJsonPath('data.cover.width', 1200)
            ->json('data.cover');

        $this->assertSame(['url', 'width', 'height'], array_keys($cover));
    }
}
