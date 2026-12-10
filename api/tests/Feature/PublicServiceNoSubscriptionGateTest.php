<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Audit independen Phase 3 (bukan laporan `backend`) — docs/phase3-progress.md
 * §0.3: `public_services` tidak punya sumbu entitas sama sekali, dan
 * `FeatureResolver` TIDAK PERNAH dipanggil di jalur ini. Pembanding yang
 * backend belum tulis: anonim vs akun BERLANGGANAN AKTIF vs akun
 * langganan EXPIRED vs akun TANPA ENTITAS SAMA SEKALI — keempatnya wajib
 * melihat badan response yang identik. "Assert 200 untuk anonim" saja
 * tidak membuktikan tidak ada gate paket yang kebetulan selalu lolos.
 */
class PublicServiceNoSubscriptionGateTest extends TestCase
{
    use RefreshDatabase;

    private function entityUserWithSubscription(string $subscriptionState): User
    {
        $user = User::factory()->create(['platform_role_id' => null]);
        $entity = Entity::factory()->create();

        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        Subscription::factory()->{$subscriptionState}()->create(['entity_id' => $entity->id]);

        return $user;
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
    }

    public function test_anonymous_active_expired_and_no_entity_accounts_see_the_identical_response(): void
    {
        $category = PublicServiceCategory::create(['slug' => 'kat-'.uniqid(), 'name' => 'Kat', 'sort_order' => 0]);
        $service = PublicService::create([
            'category_id' => $category->id,
            'name' => 'Layanan Gate Probe',
            'slug' => 'layanan-gate-probe-'.uniqid(),
            'phone' => '0800000000',
            'source' => 'Dinas Terkait',
        ]);
        $service->forceFill(['last_verified_at' => now(), 'is_published' => true])->save();

        $activeOwner = $this->entityUserWithSubscription('active');
        $expiredOwner = $this->entityUserWithSubscription('expired');
        $noEntityUser = User::factory()->create(['platform_role_id' => null]);

        $anonymous = $this->getJson('/api/public-services')->assertOk();
        $active = $this->withHeaders($this->bearer($activeOwner))->getJson('/api/public-services')->assertOk();
        $expired = $this->withHeaders($this->bearer($expiredOwner))->getJson('/api/public-services')->assertOk();
        $noEntity = $this->withHeaders($this->bearer($noEntityUser))->getJson('/api/public-services')->assertOk();

        $this->assertSame($anonymous->json('data'), $active->json('data'));
        $this->assertSame($anonymous->json('data'), $expired->json('data'));
        $this->assertSame($anonymous->json('data'), $noEntity->json('data'));

        // Nol 402 di jalur ini, apa pun status langganan akun pemanggil.
        $this->assertNotEquals(402, $active->getStatusCode());
        $this->assertNotEquals(402, $expired->getStatusCode());

        // Diulang untuk `show` satu layanan.
        $anonymousShow = $this->getJson('/api/public-services/'.$service->slug)->assertOk();
        $expiredShow = $this->withHeaders($this->bearer($expiredOwner))
            ->getJson('/api/public-services/'.$service->slug)
            ->assertOk();

        $this->assertSame($anonymousShow->json(), $expiredShow->json());
    }
}
