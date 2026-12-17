<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Entity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/**
 * Open redirect: `target_url` divalidasi SAAT TULIS, karena endpoint klik
 * mengalihkan ke apa pun yang tersimpan. Enam bentuk yang harus ditolak,
 * dibandingkan dengan satu bentuk sah yang harus lolos (pembanding: tanpa
 * itu validator yang menolak SEMUA hijau).
 */
class AdvertisementTargetUrlTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeR2();
    }

    private function payload(array $override): array
    {
        return $override + [
            'advertiser' => $this->advertiser()->ulid,
            'title' => 'Iklan',
            'placement' => 'home',
            'starts_at' => now()->addDay()->toIso8601String(),
            'ends_at' => now()->addDays(5)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function hostileUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(document.domain)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD4='],
            'file' => ['file:///etc/passwd'],
            'protocol relative' => ['//evil.test/phish'],
            'path only' => ['/etc/passwd'],
            'no scheme' => ['evil.test/phish'],
            'flocity apex' => ['https://flocity.id/admin'],
            'flocity subdomain' => ['https://api.flocity.id/api/auth/logout'],
            'flocity uppercase and trailing dot' => ['https://FLOCITY.ID./x'],
            'userinfo trick' => ['https://flocity.id@evil.test/'],
            'userinfo plain' => ['https://user:pass@evil.test/'],
            'backslash' => ['https://evil.test\\@pengiklan.test/'],
            'whitespace' => ['https://evil.test/ x'],
            'newline' => ["https://evil.test/\nLocation: x"],
            'percent encoded host' => ['https://fl%6fcity.id/'],
            'bare ip' => ['http://127.0.0.1/admin'],
            'localhost' => ['http://localhost/admin'],
            'ftp' => ['ftp://pengiklan.test/'],
        ];
    }

    #[DataProvider('hostileUrls')]
    public function test_hostile_target_url_is_rejected_at_write_time(string $url): void
    {
        $admin = $this->platformUser(['ads.manage']);

        $this->actingAs($admin)
            ->postJson('/api/admin/advertisements', $this->payload(['target_url' => $url]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('target_url');

        $this->assertSame(0, Advertisement::count());
    }

    public function test_a_legitimate_external_url_passes_where_the_hostile_ones_fail(): void
    {
        $admin = $this->platformUser(['ads.manage']);

        $this->actingAs($admin)
            ->postJson('/api/admin/advertisements', $this->payload(['target_url' => 'https://www.tokokopi.co.id/promo?utm=a&b=c#x']))
            ->assertCreated();

        // domain yang MENGANDUNG flocity.id tapi bukan miliknya tidak ikut diblokir
        $this->actingAs($admin)
            ->postJson('/api/admin/advertisements', $this->payload(['target_url' => 'https://notflocity.id/']))
            ->assertCreated();
    }

    public function test_hostile_url_cannot_be_introduced_through_update_either(): void
    {
        $admin = $this->platformUser(['ads.manage']);
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($admin)
            ->putJson("/api/admin/advertisements/{$ad->ulid}", ['target_url' => 'javascript:alert(1)'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('target_url');

        $this->assertSame('https://pengiklan.test/promo', $ad->fresh()->target_url);
    }

    public function test_both_targets_or_none_is_422_and_unpublished_entity_target_is_rejected(): void
    {
        $admin = $this->platformUser(['ads.manage']);
        $published = Entity::factory()->published()->create();
        $draft = Entity::factory()->create();

        $this->actingAs($admin)->postJson('/api/admin/advertisements', $this->payload([
            'target_url' => 'https://pengiklan.test/', 'target_entity' => $published->ulid,
        ]))->assertStatus(422);

        $this->actingAs($admin)->postJson('/api/admin/advertisements', $this->payload([]))->assertStatus(422);

        $this->actingAs($admin)->postJson('/api/admin/advertisements', $this->payload(['target_entity' => $draft->ulid]))
            ->assertStatus(422)->assertJsonValidationErrors('target_entity');

        $this->actingAs($admin)->postJson('/api/admin/advertisements', $this->payload(['target_entity' => $published->ulid]))
            ->assertCreated();
    }

    public function test_changing_target_kind_clears_the_other_one(): void
    {
        $admin = $this->platformUser(['ads.manage']);
        $entity = Entity::factory()->published()->create();
        $ad = $this->ad(['status' => 'draft']);

        $this->actingAs($admin)->putJson("/api/admin/advertisements/{$ad->ulid}", ['target_entity' => $entity->ulid])->assertOk();
        $fresh = $ad->fresh();
        $this->assertNull($fresh->target_url);
        $this->assertSame($entity->id, $fresh->target_entity_id);

        $this->actingAs($admin)->putJson("/api/admin/advertisements/{$ad->ulid}", ['target_url' => 'https://pengiklan.test/baru'])->assertOk();
        $fresh = $ad->fresh();
        $this->assertNull($fresh->target_entity_id);
        $this->assertSame('https://pengiklan.test/baru', $fresh->target_url);
    }

    public function test_database_refuses_two_targets_even_if_the_application_is_bypassed(): void
    {
        $entity = Entity::factory()->published()->create();
        $ad = $this->ad(['status' => 'draft']);

        $this->expectException(QueryException::class);
        DB::table('advertisements')->where('id', $ad->id)->update(['target_entity_id' => $entity->id]);
    }
}
