<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET/PUT /api/entities/{ulid}/location dan /links (docs/api-
 * contract.md §6). Kontrak §1: peta DITUNDA — wilayah berjenjang +
 * alamat teks saja, TIDAK ADA input lat/long.
 */
class EntityLocationLinkTest extends TestCase
{
    use RefreshDatabase;

    private function ownerFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $permission = Permission::firstOrCreate(['slug' => 'entity.profile.manage'], ['scope' => 'entity', 'description' => 'x']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
        ]);

        $user = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $user->id,
            'entity_role_id' => $role->id, 'accepted_at' => now(),
        ]);

        return $user;
    }

    private function regionChain(): array
    {
        $province = Province::create(['code' => 'P1', 'name' => 'Provinsi Satu']);
        $regency = Regency::create(['code' => 'R1', 'name' => 'Kabupaten Satu', 'province_id' => $province->id]);
        $district = District::create(['code' => 'D1', 'name' => 'Kecamatan Satu', 'regency_id' => $regency->id]);
        $village = Village::create(['code' => 'V1', 'name' => 'Desa Satu', 'district_id' => $district->id]);

        return [$province, $regency, $district, $village];
    }

    public function test_owner_can_set_hierarchical_location_without_any_map_fields(): void
    {
        [$province, $regency, $district, $village] = $this->regionChain();
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $response = $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}/location", [
            'address' => 'Jl. Merdeka No. 1',
            'province_code' => $province->code,
            'regency_code' => $regency->code,
            'district_code' => $district->code,
            'village_code' => $village->code,
        ])->assertOk();

        $response->assertJsonPath('data.village.code', $village->code);
        // Kontrak §1: peta ditunda - lat/long tetap null walau lokasi lengkap diisi.
        $this->assertNull($response->json('data.latitude'));
        $this->assertNull($response->json('data.longitude'));
    }

    public function test_inconsistent_region_hierarchy_is_rejected_with_422(): void
    {
        [$provinceA, $regencyA, $districtA] = $this->regionChain();
        $provinceB = Province::create(['code' => 'P2', 'name' => 'Provinsi Dua']);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        // regency milik provinceA, dikirim dengan province_code B -> mustahil secara geografis.
        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}/location", [
            'province_code' => $provinceB->code,
            'regency_code' => $regencyA->code,
        ])->assertStatus(422)->assertJsonValidationErrors(['regency_code']);
    }

    public function test_account_cannot_read_or_write_location_of_entity_it_does_not_belong_to(): void
    {
        $entityOfB = Entity::factory()->create();
        $this->ownerFor($entityOfB);
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->getJson("/api/entities/{$entityOfB->ulid}/location")->assertForbidden();
        $this->actingAs($outsider)->putJson("/api/entities/{$entityOfB->ulid}/location", ['address' => 'hack'])->assertForbidden();
    }

    public function test_owner_can_replace_links_and_invalid_type_is_rejected(): void
    {
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}/links", [
            'links' => [
                ['type' => 'whatsapp', 'value' => '08123456789'],
                ['type' => 'instagram', 'value' => '@tokokita'],
            ],
        ])->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($owner)->putJson("/api/entities/{$entity->ulid}/links", [
            'links' => [['type' => 'bukan-jenis-valid', 'value' => 'x']],
        ])->assertStatus(422)->assertJsonValidationErrors(['links.0.type']);
    }
}
