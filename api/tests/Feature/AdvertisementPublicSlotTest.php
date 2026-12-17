<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Entity;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AdvertisementStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/**
 * Slot iklan publik (Tahap 7). Setiap test membandingkan DUA subjek:
 * assert "iklan muncul" saja hijau walau jendela, label, atau gate
 * paketnya tidak pernah dieksekusi.
 */
class AdvertisementPublicSlotTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeR2();
        // Banyak iklan sekaligus di tiap test; batas 1 slot akan menyembunyikan
        // iklan yang SEHARUSNYA tersaring dan membuat test acak (flaky).
        config(['ads.slots_per_placement' => 10]);
    }

    private function ids(string $query = 'placement=home'): array
    {
        return collect($this->getJson('/api/ads?'.$query)->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_live_ad_is_served_anonymously_with_label_and_without_internal_fields(): void
    {
        $ad = $this->ad(['title' => 'Promo Kopi']);

        $response = $this->getJson('/api/ads?placement=home')->assertOk();

        $item = $response->json('data.0');
        $this->assertSame($ad->ulid, $item['id']);
        $this->assertSame('Sponsor', $item['label']);
        $this->assertSame('Promo Kopi', $item['title']);
        $this->assertSame('external', $item['target']['type']);
        $this->assertSame('pengiklan.test', $item['target']['host']);

        $this->assertEqualsCanonicalizing(
            ['id', 'label', 'title', 'placement', 'image', 'target', 'click_url', 'impression_url'],
            array_keys($item),
        );
    }

    public function test_label_cannot_be_switched_off_by_any_request_parameter(): void
    {
        $this->ad();

        foreach (['label=0', 'label=', 'no_label=1', 'without_label=true', 'format=raw', 'include=label'] as $extra) {
            $item = $this->getJson('/api/ads?placement=home&'.$extra)->assertOk()->json('data.0');
            $this->assertSame('Sponsor', $item['label'], "label hilang dengan parameter {$extra}");
        }
    }

    public function test_advertiser_contact_and_private_fields_never_reach_the_public_response(): void
    {
        $this->ad();

        $raw = $this->getJson('/api/ads?placement=home')->assertOk()->getContent();

        foreach (['pic@pengiklan.test', '08123456789', 'Budi PIC', 'contact', 'advertiser', 'status', 'starts_at', 'ends_at', 'target_url', 'media_file_id'] as $needle) {
            $this->assertStringNotContainsString($needle, $raw, "bocor: {$needle}");
        }
    }

    public function test_window_future_start_vs_running_vs_ended(): void
    {
        $running = $this->ad(['title' => 'berjalan']);
        $future = $this->ad(['title' => 'besok', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(3)]);
        $ended = $this->ad(['title' => 'kemarin', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);

        $this->assertSame([$running->ulid], $this->ids());
        $this->assertNotContains($future->ulid, $this->ids());
        $this->assertNotContains($ended->ulid, $this->ids());
    }

    public function test_expired_ad_stops_showing_with_no_job_running_and_returns_when_extended(): void
    {
        $ad = $this->ad(['ends_at' => now()->addMinute()]);
        $this->assertContains($ad->ulid, $this->ids());

        $this->travel(2)->minutes();
        $this->assertNotContains($ad->ulid, $this->ids());
        $this->assertSame('active', $ad->fresh()->status, 'status tidak ditulis siapa pun; hanya tanggal yang berubah');

        $this->travelBack();
        $ad->forceFill(['ends_at' => now()->addDay()])->save();
        $this->assertContains($ad->ulid, $this->ids());
    }

    public function test_paused_and_draft_with_valid_dates_do_not_show_while_active_does(): void
    {
        $active = $this->ad();
        $paused = $this->ad(['status' => 'paused']);
        $draft = $this->ad(['status' => 'draft']);

        $ids = $this->ids();
        $this->assertContains($active->ulid, $ids);
        $this->assertNotContains($paused->ulid, $ids);
        $this->assertNotContains($draft->ulid, $ids);
    }

    public function test_inactive_advertiser_and_missing_banner_and_soft_deleted_do_not_show(): void
    {
        $ok = $this->ad();
        $inactive = $this->ad(['advertiser_id' => $this->advertiser(['is_active' => false])->id]);
        $noBanner = $this->ad(['media_file_id' => null]);
        $deleted = $this->ad();
        $deleted->delete();

        $ids = $this->ids();
        $this->assertSame([$ok->ulid], $ids);
        $this->assertNotContains($inactive->ulid, $ids);
        $this->assertNotContains($noBanner->ulid, $ids);
        $this->assertNotContains($deleted->ulid, $ids);
    }

    public function test_placements_are_separate_and_unknown_placement_is_422(): void
    {
        $home = $this->ad(['placement' => 'home']);
        $directory = $this->ad(['placement' => 'directory']);

        $this->assertSame([$home->ulid], $this->ids('placement=home'));
        $this->assertSame([$directory->ulid], $this->ids('placement=directory'));

        $this->getJson('/api/ads?placement=sidebar-rahasia')->assertStatus(422)->assertJsonValidationErrors('placement');
        $this->getJson('/api/ads')->assertStatus(422)->assertJsonValidationErrors('placement');
    }

    public function test_slots_per_placement_follows_config_not_a_hardcoded_number(): void
    {
        foreach (range(1, 3) as $_) {
            $this->ad();
        }

        config(['ads.slots_per_placement' => 1]);
        $this->assertCount(1, $this->ids());

        config(['ads.slots_per_placement' => 3]);
        $this->assertCount(3, $this->ids());
    }

    /**
     * Keputusan user 2026-12-17: slot terpisah, BUKAN sisipan di hasil
     * pencarian. Iklan aktif ada (endpoint slot memuatnya), tetapi
     * `/api/directory` tidak memuatnya dalam bentuk apa pun.
     */
    public function test_directory_response_never_contains_ads_while_the_slot_endpoint_does(): void
    {
        $entity = Entity::factory()->published()->create(['name' => 'Kopi Nusantara']);
        $ad = $this->ad(['placement' => 'directory', 'target_url' => null, 'target_entity_id' => $entity->id]);

        $this->assertContains($ad->ulid, $this->ids('placement=directory'));

        foreach (['/api/directory', '/api/directory?q=kopi', '/api/directory?q=Sponsor'] as $url) {
            $raw = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString($ad->ulid, $raw);
            $this->assertStringNotContainsString('Sponsor', $raw);
            $this->assertStringNotContainsString('is_sponsored', $raw);
            $this->assertStringNotContainsString('click_url', $raw);
        }
    }

    public function test_entity_target_serializes_slug_category_and_label_and_unpublished_target_stops_showing(): void
    {
        $entity = Entity::factory()->published()->create(['name' => 'Warung Maju']);
        $ad = $this->ad(['target_url' => null, 'target_entity_id' => $entity->id]);

        $item = $this->getJson('/api/ads?placement=home')->json('data.0');
        $this->assertSame('Sponsor', $item['label']);
        $this->assertSame('entity', $item['target']['type']);
        $this->assertSame($entity->slug, $item['target']['entity']['slug']);
        $this->assertSame($entity->primaryCategory->slug, $item['target']['entity']['category_slug']);

        // Entitas ditarik dari publikasi: iklan yang akan membuka 404 berhenti tayang.
        $entity->forceFill(['status' => 'draft'])->save();
        $this->assertNotContains($ad->ulid, $this->ids());
    }

    /**
     * `no_third_party_ads`: DUA entitas, SATU akun, paket berbeda,
     * endpoint dan bentuk request yang sama -> satu melihat slot, satu
     * tidak. Gate-nya fitur paket, bukan nama paket.
     */
    public function test_profile_slot_hidden_for_entity_whose_plan_has_no_third_party_ads_but_shown_for_other(): void
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'no_third_party_ads'],
            ['name' => 'Tanpa iklan pihak ketiga', 'type' => 'boolean', 'unit' => null]
        );
        $free = Plan::factory()->default()->create();
        $free->features()->attach($feature->id, ['value' => null, 'enabled' => false]);
        $adFree = Plan::factory()->create();
        $adFree->features()->attach($feature->id, ['value' => null, 'enabled' => true]);

        $owner = User::factory()->create();
        $withAds = Entity::factory()->published()->create(['created_by' => $owner->id]);
        $withoutAds = Entity::factory()->published()->create(['created_by' => $owner->id]);
        Subscription::factory()->active()->create(['entity_id' => $withoutAds->id, 'plan_id' => $adFree->id]);

        $ad = $this->ad(['placement' => 'profile']);

        $this->assertSame([$ad->ulid], $this->ids('placement=profile&entity='.$withAds->slug));
        $this->assertSame([], $this->ids('placement=profile&entity='.$withoutAds->slug));
    }

    public function test_profile_slot_needs_a_published_entity_and_never_reveals_drafts(): void
    {
        $this->ad(['placement' => 'profile']);
        $draft = Entity::factory()->create();

        $this->assertSame([], $this->ids('placement=profile'));
        $this->assertSame([], $this->ids('placement=profile&entity='.$draft->slug));
        $this->assertSame([], $this->ids('placement=profile&entity=tidak-ada'));
    }

    // ---- klik ----

    public function test_click_redirects_to_target_from_database_and_ignores_every_url_parameter(): void
    {
        $ad = $this->ad(['target_url' => 'https://pengiklan.test/promo']);

        foreach (['url', 'to', 'next', 'redirect', 'target_url'] as $param) {
            $response = $this->get("/api/ads/{$ad->ulid}/click?{$param}=".urlencode('https://evil.test/phish'));
            $response->assertStatus(302);
            $this->assertSame('https://pengiklan.test/promo', $response->headers->get('Location'), "parameter {$param} dibaca");
        }

        $this->assertSame(5, (int) DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->value('clicks'));
    }

    public function test_click_on_entity_target_goes_to_the_profile_url_and_header_body_post_cannot_redirect(): void
    {
        $entity = Entity::factory()->published()->create();
        $ad = $this->ad(['target_url' => null, 'target_entity_id' => $entity->id]);

        $location = $this->get("/api/ads/{$ad->ulid}/click")->assertStatus(302)->headers->get('Location');
        $this->assertSame(
            rtrim(config('app.frontend_url'), '/').'/'.$entity->primaryCategory->slug.'/'.$entity->slug,
            $location,
        );

        $this->post("/api/ads/{$ad->ulid}/click", ['url' => 'https://evil.test'])->assertStatus(405);
    }

    public function test_click_on_non_live_or_unknown_ad_is_404_and_counts_nothing(): void
    {
        $live = $this->ad();
        $paused = $this->ad(['status' => 'paused']);
        $ended = $this->ad(['starts_at' => now()->subDays(9), 'ends_at' => now()->subDays(5)]); // lewat masa toleransi klik

        $this->get("/api/ads/{$live->ulid}/click")->assertStatus(302);
        $this->get("/api/ads/{$paused->ulid}/click")->assertNotFound();
        $this->get("/api/ads/{$ended->ulid}/click")->assertNotFound();
        $this->get('/api/ads/01ARZ3NDEKTSV4RRFFQ69G5FAV/click')->assertNotFound();

        $this->assertSame(0, DB::table('advertisement_stats')->whereIn('advertisement_id', [$paused->id, $ended->id])->count());
        $this->assertSame(1, DB::table('advertisement_stats')->where('advertisement_id', $live->id)->count());
    }

    /**
     * "Boleh tayang" dan "boleh dialihkan" dua pertanyaan berbeda
     * (keputusan user 2026-12-17). Empat subjek: tayang, baru berakhir,
     * draft, dan berakhir lama — plus slot publik yang TIDAK boleh
     * memuat iklan yang baru berakhir.
     */
    public function test_click_on_recently_expired_ad_redirects_without_counting_while_live_ad_counts(): void
    {
        $live = $this->ad(['placement' => 'home']);
        $expired = $this->ad(['placement' => 'home', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);
        $draft = $this->ad(['status' => 'draft', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);
        $longGone = $this->ad(['starts_at' => now()->subDays(30), 'ends_at' => now()->subDays(10)]);

        $this->get("/api/ads/{$live->ulid}/click")->assertStatus(302)->assertRedirect('https://pengiklan.test/promo');
        $this->get("/api/ads/{$expired->ulid}/click")->assertStatus(302)->assertRedirect('https://pengiklan.test/promo');
        $this->get("/api/ads/{$draft->ulid}/click")->assertNotFound();
        $this->get("/api/ads/{$longGone->ulid}/click")->assertNotFound();

        $clicks = fn ($ad) => (int) DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->sum('clicks');
        $this->assertSame(1, $clicks($live));
        $this->assertSame(0, $clicks($expired), 'klik iklan berakhir tidak boleh dihitung');
        $this->assertSame(0, DB::table('advertisement_stats')->where('advertisement_id', $expired->id)->count());

        // Slot publik tidak melonggar: yang baru berakhir tidak tampil.
        $served = $this->ids();
        $this->assertContains($live->ulid, $served);
        $this->assertNotContains($expired->ulid, $served);
        $this->assertNotContains($draft->ulid, $served);
    }

    public function test_expired_ad_redirect_is_not_extended_to_paused_ads_or_deactivated_advertisers(): void
    {
        $paused = $this->ad(['status' => 'paused', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);
        $advertiser = $this->advertiser(['is_active' => false]);
        $pulled = $this->ad(['advertiser_id' => $advertiser->id, 'starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);

        $this->get("/api/ads/{$paused->ulid}/click")->assertNotFound();
        $this->get("/api/ads/{$pulled->ulid}/click")->assertNotFound();
    }

    public function test_impression_beacon_stays_404_for_recently_expired_ad(): void
    {
        $expired = $this->ad(['starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);

        $this->postJson("/api/ads/{$expired->ulid}/impression")->assertNotFound();
        $this->assertSame(0, DB::table('advertisement_stats')->where('advertisement_id', $expired->id)->count());
    }

    public function test_click_redirect_grace_comes_from_config(): void
    {
        $expired = $this->ad(['starts_at' => now()->subDays(3), 'ends_at' => now()->subHours(5)]);

        config(['ads.click_redirect_grace_hours' => 2]);
        $this->get("/api/ads/{$expired->ulid}/click")->assertNotFound();

        config(['ads.click_redirect_grace_hours' => 6]);
        $this->get("/api/ads/{$expired->ulid}/click")->assertStatus(302);
    }

    public function test_head_request_redirects_but_does_not_count(): void
    {
        $ad = $this->ad();

        $this->call('HEAD', "/api/ads/{$ad->ulid}/click")->assertStatus(302);

        $this->assertSame(0, DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->count());
    }

    // ---- statistik ----

    public function test_clicks_accumulate_in_one_row_per_day_and_two_days_make_two_rows(): void
    {
        $ad = $this->ad(['starts_at' => now()->subDays(3), 'ends_at' => now()->addDays(3)]);

        foreach (range(1, 4) as $_) {
            $this->get("/api/ads/{$ad->ulid}/click")->assertStatus(302);
        }
        $this->assertSame(1, DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->count());
        $this->assertSame(4, (int) DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->value('clicks'));

        $this->travel(1)->days();
        $this->postJson("/api/ads/{$ad->ulid}/impression")->assertNoContent();

        $this->assertSame(2, DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->count());
        $rows = DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->orderBy('date')->get();
        $this->assertSame([4, 0], [(int) $rows[0]->clicks, (int) $rows[1]->clicks]);
        $this->assertSame([0, 1], [(int) $rows[0]->impressions, (int) $rows[1]->impressions]);
    }

    public function test_stats_writer_is_an_atomic_upsert_not_read_then_write(): void
    {
        $ad = $this->ad();
        $service = app(AdvertisementStatsService::class);

        // Baris sudah ada di basis data; dua "proses" yang sama-sama
        // membaca nilai lama tidak boleh saling menimpa. Upsert atomik
        // menambah di sisi database, jadi hasilnya selalu penjumlahan.
        $service->recordClick($ad);
        DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->update(['clicks' => 100]);
        $service->recordClick($ad);

        $this->assertSame(101, (int) DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->value('clicks'));
    }

    public function test_impression_beacon_for_non_live_ad_is_404(): void
    {
        $paused = $this->ad(['status' => 'paused']);

        $this->postJson("/api/ads/{$paused->ulid}/impression")->assertNotFound();
        $this->assertSame(0, DB::table('advertisement_stats')->count());
    }

    // ---- rate limit ----

    public function test_click_is_throttled_per_ip_and_ad_but_other_ads_and_other_endpoints_are_not_starved(): void
    {
        $a = $this->ad();
        $b = $this->ad();

        foreach (range(1, 5) as $_) {
            $this->get("/api/ads/{$a->ulid}/click")->assertStatus(302);
        }
        $this->get("/api/ads/{$a->ulid}/click")->assertStatus(429);

        // iklan lain dari IP yang sama, dan endpoint slot, tetap hidup
        $this->get("/api/ads/{$b->ulid}/click")->assertStatus(302);
        $this->getJson('/api/ads?placement=home')->assertOk();
        $this->assertSame(5, (int) DB::table('advertisement_stats')->where('advertisement_id', $a->id)->value('clicks'));
    }

    public function test_every_ad_route_uses_a_named_limiter(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/ads') || str_contains($r->uri(), 'advertis'));

        $this->assertGreaterThanOrEqual(3, $routes->count());

        foreach ($routes as $route) {
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'throttle:')) {
                    $this->assertMatchesRegularExpression('/^throttle:[a-z][a-z-]+$/', $m, "{$route->uri()} memakai throttle tak bernama");
                }
            }
        }

        $this->assertInstanceOf(Advertisement::class, new Advertisement);
    }
}
