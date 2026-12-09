<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Undangan yang belum diterima bukan keanggotaan.
 *
 * `PermissionResolver::entityMember()` sudah menyatakan aturan ini sejak
 * awal, tetapi dua jalur TIDAK lewat resolver itu —
 * `User::entityMembershipFor()` (dipakai `EntityPolicy::view()` dan
 * `EntityMediaPolicy::viewAny()`) dan `Entity::scopeAccessibleBy()`
 * (dipakai `GET /api/entities`). Keduanya hanya memeriksa "ada barisnya",
 * dan baris undangan tertunda memang ada.
 *
 * Akibatnya terbukti lewat HTTP 2026-12-09: orang yang baru diundang —
 * belum mengklik apa pun, bahkan yang sudah menolak — membaca nama,
 * deskripsi, dan status entitas DRAFT milik orang lain, plus QR Code-nya.
 * Siapa pun yang tahu email seseorang bisa mengundangnya; arah
 * sebaliknya, orang yang menolak undangan tetap melihat isinya.
 *
 * Test ini **membandingkan** anggota pending dengan anggota yang sudah
 * menerima pada entitas dan endpoint yang sama. Menguji yang pending saja
 * akan hijau walau seluruh keanggotaan ikut tertolak — bug yang berbeda,
 * dan jauh lebih berisik.
 */
class PendingInvitationAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Entity, 1: User, 2: User}
     */
    private function draftWithPendingAndAcceptedMember(): array
    {
        $operatorRole = EntityRole::factory()->create(['slug' => 'operator']);

        $entity = Entity::factory()->create([
            'status' => 'draft',
            'short_description' => 'rahasia internal belum publik',
        ]);

        $pending = User::factory()->create(['platform_role_id' => null]);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $pending->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => null,
        ]);

        $accepted = User::factory()->create(['platform_role_id' => null]);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $accepted->id,
            'entity_role_id' => $operatorRole->id,
            'accepted_at' => now(),
        ]);

        return [$entity, $pending, $accepted];
    }

    public function test_pending_invitee_cannot_read_draft_but_accepted_member_can(): void
    {
        [$entity, $pending, $accepted] = $this->draftWithPendingAndAcceptedMember();

        $this->actingAs($pending)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertForbidden();

        $this->actingAs($accepted)
            ->getJson("/api/entities/{$entity->ulid}")
            ->assertOk()
            ->assertJsonPath('data.short_description', 'rahasia internal belum publik');
    }

    public function test_draft_is_absent_from_pending_invitee_listing_but_present_for_accepted_member(): void
    {
        [$entity, $pending, $accepted] = $this->draftWithPendingAndAcceptedMember();

        $this->actingAs($pending)
            ->getJson('/api/entities')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($accepted)
            ->getJson('/api/entities')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $entity->ulid);
    }

    /**
     * QR Code mengarah ke URL profil yang stabil, jadi membocorkannya
     * sebelum publikasi membocorkan slug yang belum diumumkan.
     */
    public function test_pending_invitee_cannot_download_qr_but_accepted_member_can(): void
    {
        [$entity, $pending, $accepted] = $this->draftWithPendingAndAcceptedMember();

        $this->actingAs($pending)
            ->get("/api/entities/{$entity->ulid}/qr")
            ->assertForbidden();

        $this->actingAs($accepted)
            ->get("/api/entities/{$entity->ulid}/qr")
            ->assertOk();
    }
}
