<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\Subscription;
use App\Models\User;
use App\Services\DailyAnalyticsAggregator;
use App\Support\ProfileEventPartitions;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test pembanding Phase 4 Tahap 6 — analitik (docs/phase4-progress.md
 * "Tahap 6", §0.0c, §0.6). Tiap invarian diuji dengan DUA subjek yang
 * beda tepat satu variabel; nilai yang "hidup di satu tempat"
 * (retensi, jendela partisi, garam) diuji dengan MENGUBAH config lalu
 * menuntut perilakunya ikut berubah.
 */
class EntityAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Partisi bulan berjalan + ke depan harus ada walau DB test
        // di-migrate bulan lalu.
        ProfileEventPartitions::ensureWindow();
        Cache::flush();
        RateLimiter::clear('analytics-ingest');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers -------------------------------------------------------

    private function permission(string $slug, string $scope = 'entity'): Permission
    {
        return Permission::firstOrCreate(['slug' => $slug], ['scope' => $scope, 'description' => $slug]);
    }

    private function feature(string $key, string $type): Feature
    {
        return Feature::firstOrCreate(['key' => $key], ['name' => $key, 'type' => $type, 'unit' => null]);
    }

    private function givePlan(Entity $entity, bool $basic, bool $advanced, int $historyDays): void
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::random(8)]);
        $plan->features()->attach($this->feature('basic_analytics', 'boolean')->id, ['value' => 0, 'enabled' => $basic]);
        $plan->features()->attach($this->feature('advanced_analytics', 'boolean')->id, ['value' => 0, 'enabled' => $advanced]);
        $plan->features()->attach($this->feature('analytics_history_days', 'limit')->id, ['value' => $historyDays, 'enabled' => true]);

        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);
    }

    private function ownerRole(): EntityRole
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.analytics.view')->id, 'created_at' => now(),
        ]);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity',
            'permission_id' => $this->permission('entity.qrcode.view')->id, 'created_at' => now(),
        ]);

        return $role;
    }

    private function operatorRole(): EntityRole
    {
        return EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);
    }

    private function entity(string $status = 'published'): Entity
    {
        return Entity::factory()->create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function member(Entity $entity, EntityRole $role, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id, 'user_id' => $user->id,
            'entity_role_id' => $role->id, 'accepted_at' => now(),
        ]);

        return $user;
    }

    /**
     * @return array{0: User, 1: Entity}
     */
    private function ownerWithEntity(bool $basic = true, bool $advanced = true, int $historyDays = 90): array
    {
        $entity = $this->entity();
        $this->givePlan($entity, $basic, $advanced, $historyDays);

        return [$this->member($entity, $this->ownerRole()), $entity];
    }

    private function override(User $user, Entity $entity, string $slug, string $effect): void
    {
        $member = EntityMember::where('entity_id', $entity->id)->where('user_id', $user->id)->firstOrFail();
        DB::table('entity_member_permissions')->insert([
            'entity_member_id' => $member->id,
            'permission_id' => $this->permission($slug)->id,
            'effect' => $effect, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function event(Entity $entity, string $type, string|Carbon $at, ?string $hash = null): void
    {
        DB::table('profile_events')->insert([
            'entity_id' => $entity->id, 'type' => $type, 'occurred_at' => $at, 'visitor_hash' => $hash,
        ]);
    }

    private function ingest(Entity|string $entity, array $payload, array $headers = [])
    {
        $slug = $entity instanceof Entity ? $entity->slug : $entity;

        return $this->postJson("/api/entities/{$slug}/events", $payload, $headers);
    }

    private function stats(User $user, Entity $entity, string $query = '')
    {
        // `actingAs` per panggilan: guard menyimpan pengguna pertama antar-
        // request dalam satu test, sehingga perbandingan antar-subjek
        // tanpa ini diam-diam memakai subjek yang sama.
        return $this->actingAs($user, 'api')
            ->getJson("/api/entities/{$entity->ulid}/analytics{$query}");
    }

    // ---- ingest --------------------------------------------------------

    public function test_ingest_records_a_view_with_visitor_hash_and_no_raw_ip_or_agent(): void
    {
        $entity = $this->entity();

        $this->ingest($entity, ['type' => 'view'], ['User-Agent' => 'UA-Rahasia-123'])->assertNoContent();

        $row = DB::table('profile_events')->where('entity_id', $entity->id)->first();
        $this->assertSame('view', $row->type);
        $this->assertNotNull($row->visitor_hash);
        $this->assertSame(64, strlen($row->visitor_hash));

        $dump = json_encode($row);
        $this->assertStringNotContainsString('127.0.0.1', $dump);
        $this->assertStringNotContainsString('UA-Rahasia-123', $dump);
        // Bukan hash polos IP (bisa diuji-balik di ruang IPv4 yang kecil).
        $this->assertNotSame(hash('sha256', '127.0.0.1'), $row->visitor_hash);
    }

    public function test_ingest_rejects_types_outside_the_closed_list_including_server_only_types(): void
    {
        $entity = $this->entity();

        foreach (['qr_download', 'form', 'bogus', '', ['view']] as $bad) {
            $this->ingest($entity, ['type' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('type');
        }

        $this->assertSame(0, DB::table('profile_events')->count());

        // Pembanding: jenis sah.
        foreach (['view', 'whatsapp', 'phone', 'location', 'catalog', 'article'] as $ok) {
            $this->ingest($entity, ['type' => $ok])->assertNoContent();
        }
        $this->assertSame(6, DB::table('profile_events')->count());
    }

    public function test_ingest_ignores_client_supplied_entity_id_and_other_columns(): void
    {
        $target = $this->entity();
        $other = $this->entity();

        $this->ingest($target, [
            'type' => 'view', 'entity_id' => $other->id, 'visitor_hash' => 'dipalsukan',
            'occurred_at' => '2001-01-01 00:00:00',
        ])->assertNoContent();

        $row = DB::table('profile_events')->first();
        $this->assertSame($target->id, (int) $row->entity_id);
        $this->assertNotSame('dipalsukan', $row->visitor_hash);
        $this->assertGreaterThan('2020-01-01', $row->occurred_at);
        $this->assertSame(0, DB::table('profile_events')->where('entity_id', $other->id)->count());
    }

    public function test_ingest_for_draft_or_unknown_entity_is_404_and_writes_nothing_versus_published_201(): void
    {
        $draft = $this->entity('draft');
        $published = $this->entity('published');

        $this->ingest($draft, ['type' => 'view'])->assertNotFound();
        $this->ingest('tidak-ada-slug-ini', ['type' => 'view'])->assertNotFound();
        $this->assertSame(0, DB::table('profile_events')->count());

        $this->ingest($published, ['type' => 'view'])->assertNoContent();
        $this->assertSame(1, DB::table('profile_events')->count());
    }

    public function test_ingest_strips_query_string_and_fragment_from_referrer(): void
    {
        $entity = $this->entity();

        $this->ingest($entity, ['type' => 'view', 'referrer' => 'https://Contoh.com/halaman?email=a@b.c&token=xyz#bagian'])
            ->assertNoContent();
        $this->ingest($entity, ['type' => 'view', 'referrer' => 'javascript:alert(1)'])->assertNoContent();

        $rows = DB::table('profile_events')->orderBy('id')->pluck('referrer');
        $this->assertSame('https://contoh.com/halaman', $rows[0]);
        $this->assertNull($rows[1]);
    }

    public function test_ingest_oversized_referrer_is_422_not_500(): void
    {
        $this->ingest($this->entity(), ['type' => 'view', 'referrer' => str_repeat('a', 5000)])
            ->assertStatus(422);
    }

    public function test_ingest_is_throttled_by_the_named_limiter_with_zero_500s(): void
    {
        $entity = $this->entity();
        $statuses = [];

        for ($i = 0; $i < 70; $i++) {
            $statuses[] = $this->ingest($entity, ['type' => 'view'])->getStatusCode();
        }

        $this->assertSame(60, count(array_keys($statuses, 204, true)));
        $this->assertSame(10, count(array_keys($statuses, 429, true)));
        $this->assertNotContains(500, $statuses);
    }

    // ---- visitor_hash --------------------------------------------------

    public function test_visitor_hash_distinguishes_visitors_and_matches_the_same_visitor(): void
    {
        $entity = $this->entity();

        $this->ingest($entity, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-A']);
        $this->ingest($entity, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-A']);
        $this->ingest($entity, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-B']);

        $hashes = DB::table('profile_events')->orderBy('id')->pluck('visitor_hash')->all();

        $this->assertSame($hashes[0], $hashes[1], 'Pengunjung yang sama harus menghasilkan hash yang sama dalam sehari.');
        $this->assertNotSame($hashes[0], $hashes[2], 'Dua pengunjung dari IP yang sama tapi agen berbeda harus berbeda.');
    }

    public function test_visitor_hash_is_different_on_the_next_day_and_on_another_entity(): void
    {
        $a = $this->entity();
        $b = $this->entity();

        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->ingest($a, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-A']);
        $this->ingest($b, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-A']);

        Carbon::setTestNow('2026-12-18 10:00:00');
        ProfileEventPartitions::ensureWindow();
        $this->ingest($a, ['type' => 'view'], ['X-Client-User-Agent' => 'Agen-A']);

        $dayOneA = DB::table('profile_events')->where('entity_id', $a->id)->orderBy('id')->pluck('visitor_hash');
        $dayOneB = DB::table('profile_events')->where('entity_id', $b->id)->value('visitor_hash');

        $this->assertNotSame($dayOneA[0], $dayOneA[1], 'Hash hari berikutnya tidak boleh bisa dikaitkan ke hari sebelumnya.');
        $this->assertNotSame($dayOneA[0], $dayOneB, 'Pengunjung yang sama tidak boleh bisa dikaitkan antar-entitas.');
    }

    public function test_user_agent_header_is_what_separates_visitors_not_the_servers_own_agent(): void
    {
        $entity = $this->entity();

        // Dua pengunjung berbeda, SAMA-SAMA diteruskan lewat fetch server
        // Next (User-Agent sama), dibedakan hanya lewat header yang web teruskan.
        $this->ingest($entity, ['type' => 'view'], ['User-Agent' => 'node', 'X-Client-User-Agent' => 'Pengunjung-1']);
        $this->ingest($entity, ['type' => 'view'], ['User-Agent' => 'node', 'X-Client-User-Agent' => 'Pengunjung-2']);
        // Tanpa header: jatuh ke User-Agent koneksi.
        $this->ingest($entity, ['type' => 'view'], ['User-Agent' => 'node']);
        $this->ingest($entity, ['type' => 'view'], ['User-Agent' => 'node']);

        $h = DB::table('profile_events')->orderBy('id')->pluck('visitor_hash')->all();
        $this->assertNotSame($h[0], $h[1]);
        $this->assertSame($h[2], $h[3]);
    }

    // ---- partisi -------------------------------------------------------

    public function test_events_dated_next_month_and_two_months_ahead_are_stored(): void
    {
        $entity = $this->entity();

        $this->artisan('analytics:ensure-partitions')->assertExitCode(0);

        foreach ([1, 2] as $months) {
            $at = Carbon::now('UTC')->addMonthsNoOverflow($months)->startOfMonth()->addDays(3);
            $this->event($entity, 'view', $at);
        }

        $this->assertSame(2, DB::table('profile_events')->where('entity_id', $entity->id)->count());
    }

    public function test_ensure_partitions_is_idempotent(): void
    {
        $before = count(ProfileEventPartitions::all());

        $this->artisan('analytics:ensure-partitions')->assertExitCode(0);
        $this->artisan('analytics:ensure-partitions')->assertExitCode(0);

        $this->assertSame($before, count(ProfileEventPartitions::all()));
    }

    public function test_partition_window_follows_config_not_a_hardcoded_number(): void
    {
        $default = count(ProfileEventPartitions::all());

        config(['analytics.partitions_ahead' => $default + 3]);
        $this->artisan('analytics:ensure-partitions')->assertExitCode(0);

        $this->assertGreaterThanOrEqual($default + 3, count(ProfileEventPartitions::all()));
    }

    public function test_event_beyond_the_partition_window_fails_loudly_instead_of_vanishing(): void
    {
        $entity = $this->entity();
        $far = Carbon::now('UTC')->addYears(5);

        $this->expectException(QueryException::class);
        $this->event($entity, 'view', $far);
    }

    // ---- agregasi ------------------------------------------------------

    public function test_aggregation_counts_three_views_from_two_visitors_as_views_3_unique_2(): void
    {
        $entity = $this->entity();
        $other = $this->entity();
        $day = Carbon::now(DailyAnalyticsAggregator::timezone())->format('Y-m-d');

        $this->event($entity, 'view', now(), 'hash-a');
        $this->event($entity, 'view', now(), 'hash-a');
        $this->event($entity, 'view', now(), 'hash-b');
        $this->event($entity, 'whatsapp', now(), 'hash-a');
        $this->event($entity, 'phone', now(), 'hash-b');
        $this->event($entity, 'qr_download', now());
        $this->event($entity, 'form', now());
        $this->event($other, 'view', now(), 'hash-z');

        $this->artisan('analytics:aggregate-daily', ['--date' => $day])->assertExitCode(0);

        $row = DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', $day)->first();
        $this->assertSame(3, (int) $row->views);
        $this->assertSame(2, (int) $row->unique_visitors);
        $this->assertSame(1, (int) $row->whatsapp_clicks);
        $this->assertSame(1, (int) $row->phone_clicks);
        $this->assertSame(1, (int) $row->qr_downloads);
        $this->assertSame(1, (int) $row->form_submits);

        $otherRow = DB::table('daily_analytics')->where('entity_id', $other->id)->where('date', $day)->first();
        $this->assertSame(1, (int) $otherRow->views, 'Agregat entitas lain tidak boleh tercampur.');
    }

    public function test_aggregation_is_idempotent_and_follows_new_events(): void
    {
        $entity = $this->entity();
        $day = Carbon::now(DailyAnalyticsAggregator::timezone())->format('Y-m-d');
        $this->event($entity, 'view', now(), 'h1');

        $this->artisan('analytics:aggregate-daily', ['--date' => $day])->assertExitCode(0);
        $this->artisan('analytics:aggregate-daily', ['--date' => $day])->assertExitCode(0);

        $this->assertSame(1, DB::table('daily_analytics')->where('entity_id', $entity->id)->count());
        $this->assertSame(1, (int) DB::table('daily_analytics')->where('entity_id', $entity->id)->value('views'));

        $this->event($entity, 'view', now(), 'h2');
        $this->artisan('analytics:aggregate-daily', ['--date' => $day])->assertExitCode(0);

        $row = DB::table('daily_analytics')->where('entity_id', $entity->id)->first();
        $this->assertSame(2, (int) $row->views, 'Angka mengikuti kejadian, tidak menambah lipat.');
        $this->assertSame(2, (int) $row->unique_visitors);
    }

    public function test_aggregate_command_rejects_a_malformed_date(): void
    {
        $this->artisan('analytics:aggregate-daily', ['--date' => 'kemarin'])->assertExitCode(2);
    }

    public function test_aggregation_day_boundary_follows_analytics_timezone_config(): void
    {
        $entity = $this->entity();
        // 20:00 UTC 17 Des = 03:00 18 Des di Jakarta.
        $this->event($entity, 'view', '2026-12-17 20:00:00+00', 'h');

        config(['analytics.timezone' => 'UTC']);
        $this->artisan('analytics:aggregate-daily', ['--date' => '2026-12-17'])->assertExitCode(0);
        $this->assertSame(1, DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', '2026-12-17')->count());

        DB::table('daily_analytics')->delete();

        config(['analytics.timezone' => 'Asia/Jakarta']);
        $this->artisan('analytics:aggregate-daily', ['--date' => '2026-12-17'])->assertExitCode(0);
        $this->assertSame(0, DB::table('daily_analytics')->where('entity_id', $entity->id)->count());
        $this->artisan('analytics:aggregate-daily', ['--date' => '2026-12-18'])->assertExitCode(0);
        $this->assertSame(1, DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', '2026-12-18')->count());
    }

    // ---- retensi -------------------------------------------------------

    /** 2026-12-05: 100 hari lalu = 27 Agu (partisi Agu), 80 hari = 16 Sep (partisi Sep). */
    private function retentionScenario(): array
    {
        Carbon::setTestNow('2026-12-05 12:00:00');
        $entity = $this->entity();

        ProfileEventPartitions::ensureMonth(Carbon::parse('2026-08-01', 'UTC'));
        ProfileEventPartitions::ensureMonth(Carbon::parse('2026-09-01', 'UTC'));
        ProfileEventPartitions::ensureWindow();

        $old = now()->subDays(100);
        $recent = now()->subDays(80);
        $this->event($entity, 'view', $old, 'h-old');
        $this->event($entity, 'view', $recent, 'h-recent');

        foreach ([$old, $recent] as $d) {
            $this->artisan('analytics:aggregate-daily', ['--date' => $d->format('Y-m-d')])->assertExitCode(0);
        }

        return [$entity, $old, $recent];
    }

    public function test_retention_drops_the_100_day_event_keeps_the_80_day_event_and_keeps_both_aggregates(): void
    {
        [$entity, $old, $recent] = $this->retentionScenario();

        $aggBefore = DB::table('daily_analytics')->where('entity_id', $entity->id)->orderBy('date')->get(['date', 'views', 'unique_visitors'])->toArray();
        $this->assertCount(2, $aggBefore);

        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);

        $this->assertSame(0, DB::table('profile_events')->where('entity_id', $entity->id)->where('visitor_hash', 'h-old')->count(), '100 hari harus hilang.');
        $this->assertSame(1, DB::table('profile_events')->where('entity_id', $entity->id)->where('visitor_hash', 'h-recent')->count(), '80 hari harus tetap ada.');

        $aggAfter = DB::table('daily_analytics')->where('entity_id', $entity->id)->orderBy('date')->get(['date', 'views', 'unique_visitors'])->toArray();
        $this->assertEquals($aggBefore, $aggAfter, 'daily_analytics kedua tanggal harus utuh.');

        // Idempotent.
        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);
        $this->assertSame(1, DB::table('profile_events')->where('entity_id', $entity->id)->count());
        $this->assertEquals($aggBefore, DB::table('daily_analytics')->where('entity_id', $entity->id)->orderBy('date')->get(['date', 'views', 'unique_visitors'])->toArray());
    }

    public function test_partition_partly_inside_the_window_is_not_touched_even_for_events_older_than_90_days(): void
    {
        [$entity] = $this->retentionScenario();

        // 2 Sep = 94 hari lalu, di partisi September yang sebagian
        // rentangnya masih dalam jendela 90 hari: TIDAK boleh disentuh.
        $this->event($entity, 'view', '2026-09-02 08:00:00+00', 'h-94');

        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);

        $this->assertSame(1, DB::table('profile_events')->where('visitor_hash', 'h-94')->count());
        $names = array_column(ProfileEventPartitions::all(), 'name');
        $this->assertContains('profile_events_y2026m09', $names);
        $this->assertNotContains('profile_events_y2026m08', $names);
    }

    public function test_retention_follows_config_not_a_hardcoded_90(): void
    {
        [$entity] = $this->retentionScenario();

        // Retensi lebih pendek (30 hari): partisi September ikut gugur.
        config(['analytics.retention_days' => 30]);
        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);
        $this->assertSame(0, DB::table('profile_events')->where('entity_id', $entity->id)->count());
        $this->assertSame(2, DB::table('daily_analytics')->where('entity_id', $entity->id)->count());
    }

    public function test_longer_retention_config_keeps_the_august_partition(): void
    {
        [$entity] = $this->retentionScenario();

        config(['analytics.retention_days' => 200]);
        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);

        $this->assertSame(2, DB::table('profile_events')->where('entity_id', $entity->id)->count());
    }

    public function test_drop_aggregates_unaggregated_days_before_dropping_so_history_is_not_lost_twice(): void
    {
        Carbon::setTestNow('2026-12-05 12:00:00');
        $entity = $this->entity();
        ProfileEventPartitions::ensureMonth(Carbon::parse('2026-08-01', 'UTC'));
        ProfileEventPartitions::ensureWindow();

        // Tidak pernah diagregasi (scheduler agregasi mati berbulan-bulan).
        $this->event($entity, 'view', '2026-08-27 09:00:00+00', 'a');
        $this->event($entity, 'whatsapp', '2026-08-27 09:30:00+00', 'a');
        $this->assertSame(0, DB::table('daily_analytics')->count());

        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);

        $row = DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', '2026-08-27')->first();
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->views);
        $this->assertSame(1, (int) $row->whatsapp_clicks);
        $this->assertSame(0, DB::table('profile_events')->where('entity_id', $entity->id)->count());
    }

    public function test_drop_creates_the_forward_partitions_first_even_when_run_alone(): void
    {
        Carbon::setTestNow('2027-05-10 12:00:00');

        $this->assertNotContains('profile_events_y2027m06', array_column(ProfileEventPartitions::all(), 'name'));

        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);

        $names = array_column(ProfileEventPartitions::all(), 'name');
        $this->assertContains('profile_events_y2027m05', $names);
        $this->assertContains('profile_events_y2027m06', $names);
        $this->assertContains('profile_events_y2027m07', $names);
    }

    public function test_reaggregating_a_day_whose_events_were_partly_dropped_does_not_overwrite_the_kept_aggregate(): void
    {
        Carbon::setTestNow('2026-12-05 12:00:00');
        config(['analytics.timezone' => 'Asia/Jakarta']);
        $entity = $this->entity();
        ProfileEventPartitions::ensureMonth(Carbon::parse('2026-08-01', 'UTC'));
        ProfileEventPartitions::ensureMonth(Carbon::parse('2026-09-01', 'UTC'));
        ProfileEventPartitions::ensureWindow();

        // 1 Sep di Jakarta mencakup 31 Agu 17:00Z (partisi Agu) .. 1 Sep (partisi Sep).
        $this->event($entity, 'view', '2026-08-31 20:00:00+00', 'x');
        $this->event($entity, 'view', '2026-09-01 02:00:00+00', 'y');

        $this->artisan('analytics:aggregate-daily', ['--date' => '2026-09-01'])->assertExitCode(0);
        $this->assertSame(2, (int) DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', '2026-09-01')->value('views'));

        $this->artisan('analytics:drop-old-partitions')->assertExitCode(0);
        $this->assertNotContains('profile_events_y2026m08', array_column(ProfileEventPartitions::all(), 'name'));

        // Hanya separuh kejadian hari itu yang tersisa; menghitung ulang
        // akan menimpa 2 dengan 1.
        $this->artisan('analytics:aggregate-daily', ['--date' => '2026-09-01'])->assertExitCode(0);
        $this->assertSame(2, (int) DB::table('daily_analytics')->where('entity_id', $entity->id)->where('date', '2026-09-01')->value('views'));
    }

    // ---- QR ------------------------------------------------------------

    public function test_qr_download_is_recorded_server_side_with_null_visitor_hash_and_view_is_not(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();

        $this->actingAs($owner, 'api')
            ->get("/api/entities/{$entity->ulid}/qr?download=1")->assertOk();

        $this->ingest($entity, ['type' => 'view'])->assertNoContent();

        $qr = DB::table('profile_events')->where('type', 'qr_download')->get();
        $view = DB::table('profile_events')->where('type', 'view')->get();

        $this->assertCount(1, $qr);
        $this->assertNull($qr[0]->visitor_hash, 'qr_download tidak membawa pengenal siapa pun.');
        $this->assertNotNull($view[0]->visitor_hash, 'Pembanding: kunjungan profil membawa hash pengunjung.');

        $this->artisan('analytics:aggregate-daily')->assertExitCode(0);
        $data = $this->stats($owner, $entity)->assertOk()->json('data');
        $item = collect($data['breakdown']['items'])->firstWhere('key', 'qr_download');
        $this->assertSame(1, $item['total']);
        $this->assertSame('QR diunduh', $item['label']);
    }

    public function test_qr_preview_without_download_flag_is_not_counted_and_foreign_qr_download_is_not_either(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        [, $foreign] = $this->ownerWithEntity();

        $this->actingAs($owner, 'api')->get("/api/entities/{$entity->ulid}/qr")->assertOk();
        $this->assertSame(0, DB::table('profile_events')->count(), 'Pratinjau bukan unduhan.');

        $this->actingAs($owner, 'api')->get("/api/entities/{$foreign->ulid}/qr?download=1")->assertForbidden();
        $this->assertSame(0, DB::table('profile_events')->count(), 'Unduhan yang ditolak tidak tercatat.');
    }

    // ---- dashboard: wewenang & isolasi ---------------------------------

    public function test_analytics_endpoint_compares_owner_operator_nonmember_super_admin_and_foreign_owner(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        [$foreignOwner] = $this->ownerWithEntity();

        $operator = $this->member($entity, $this->operatorRole());
        $outsider = User::factory()->create();

        $superRole = PlatformRole::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $superRole->id, 'role_scope' => 'platform',
            'permission_id' => $this->permission('entities.manage', 'platform')->id, 'created_at' => now(),
        ]);
        $superAdmin = User::factory()->create(['platform_role_id' => $superRole->id]);

        $this->stats($owner, $entity)->assertOk();
        $this->stats($operator, $entity)->assertForbidden();
        $this->stats($outsider, $entity)->assertForbidden();
        $this->stats($superAdmin, $entity)->assertForbidden();
        $this->stats($foreignOwner, $entity)->assertForbidden();

        // Plain 403 izin: tanpa `feature`.
        $this->assertArrayNotHasKey('feature', $this->stats($operator, $entity)->json());
    }

    public function test_operator_with_grant_sees_stats_and_owner_with_deny_does_not(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $operator = $this->member($entity, $this->operatorRole());

        $this->stats($operator, $entity)->assertForbidden();
        $this->override($operator, $entity, 'entity.analytics.view', 'grant');
        $this->stats($operator, $entity)->assertOk();

        $this->stats($owner, $entity)->assertOk();
        $this->override($owner, $entity, 'entity.analytics.view', 'deny');
        $this->stats($owner, $entity)->assertForbidden();
    }

    public function test_anonymous_request_to_analytics_is_401(): void
    {
        $entity = $this->entity();

        $this->getJson("/api/entities/{$entity->ulid}/analytics")->assertUnauthorized();
    }

    // ---- dashboard: gate paket -----------------------------------------

    public function test_history_window_is_gated_by_plan_limit_inside_200_outside_403_with_feature(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(historyDays: 30);
        $today = Carbon::now(DailyAnalyticsAggregator::timezone());

        $inside = $this->stats($owner, $entity, '?from='.$today->copy()->subDays(29)->format('Y-m-d').'&to='.$today->format('Y-m-d'));
        $outside = $this->stats($owner, $entity, '?from='.$today->copy()->subDays(30)->format('Y-m-d').'&to='.$today->format('Y-m-d'));

        $inside->assertOk();
        $this->assertSame(30, $inside->json('data.period.days'));
        $outside->assertForbidden();
        $this->assertSame('analytics_history_days', $outside->json('feature'));
        $this->assertSame(30, $outside->json('limit'));
    }

    public function test_two_entities_in_one_account_with_different_plans_see_different_windows(): void
    {
        $short = $this->entity();
        $long = $this->entity();
        $this->givePlan($short, true, false, 30);
        $this->givePlan($long, true, true, 365);

        $user = User::factory()->create();
        $this->member($short, $this->ownerRole(), $user);
        $this->member($long, $this->ownerRole(), $user);

        $from = Carbon::now(DailyAnalyticsAggregator::timezone())->subDays(100)->format('Y-m-d');

        $this->stats($user, $short, "?from={$from}")->assertForbidden();
        $this->stats($user, $long, "?from={$from}")->assertOk();
    }

    public function test_history_window_follows_the_plan_value_not_a_constant(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(historyDays: 30);
        $from = Carbon::now(DailyAnalyticsAggregator::timezone())->subDays(60)->format('Y-m-d');

        $this->stats($owner, $entity, "?from={$from}")->assertForbidden();

        DB::table('plan_features')
            ->where('plan_id', $entity->fresh()->subscription->plan_id)
            ->where('feature_id', Feature::where('key', 'analytics_history_days')->value('id'))
            ->update(['value' => 90]);

        $this->stats($owner, $entity, "?from={$from}")->assertOk();
    }

    public function test_plan_without_basic_analytics_is_403_with_feature_and_with_it_200(): void
    {
        [$ownerWithout, $without] = $this->ownerWithEntity(basic: false, advanced: false);
        [$ownerWith, $with] = $this->ownerWithEntity(basic: true, advanced: false);

        $denied = $this->stats($ownerWithout, $without);
        $this->stats($ownerWith, $with)->assertOk();

        $denied->assertForbidden();
        $this->assertSame('basic_analytics', $denied->json('feature'));
    }

    public function test_breakdown_is_absent_from_the_response_without_advanced_analytics_and_present_with_it(): void
    {
        [$basicOwner, $basic] = $this->ownerWithEntity(advanced: false);
        [$advOwner, $advanced] = $this->ownerWithEntity(advanced: true);

        foreach ([$basic, $advanced] as $e) {
            $this->event($e, 'view', now(), 'h');
            $this->event($e, 'whatsapp', now(), 'h');
        }
        $this->artisan('analytics:aggregate-daily')->assertExitCode(0);

        $b = $this->stats($basicOwner, $basic)->assertOk()->json('data');
        $a = $this->stats($advOwner, $advanced)->assertOk()->json('data');

        $this->assertArrayNotHasKey('breakdown', $b);
        $this->assertArrayNotHasKey('whatsapp', $b['series'][0]);
        $this->assertFalse($b['capabilities']['has_breakdown']);
        $this->assertSame(1, $b['summary']['views'], 'Angka dasar tetap tampil.');
        $this->assertStringNotContainsString('whatsapp', json_encode($b));

        $this->assertTrue($a['capabilities']['has_breakdown']);
        $this->assertSame(1, collect($a['breakdown']['items'])->firstWhere('key', 'whatsapp')['total']);
    }

    public function test_response_never_contains_visitor_hash_referrer_or_ip(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $this->ingest($entity, ['type' => 'view', 'referrer' => 'https://rahasia.example/jalur'], ['X-Client-User-Agent' => 'UA-Uji']);
        $hash = DB::table('profile_events')->value('visitor_hash');
        $this->artisan('analytics:aggregate-daily')->assertExitCode(0);

        $body = $this->stats($owner, $entity)->assertOk()->getContent();

        $this->assertStringNotContainsString($hash, $body);
        $this->assertStringNotContainsString('visitor_hash', $body);
        $this->assertStringNotContainsString('rahasia.example', $body);
        $this->assertStringNotContainsString('referrer', $body);
        $this->assertStringNotContainsString('127.0.0.1', $body);
    }

    public function test_series_is_zero_filled_and_reads_daily_analytics_not_raw_events(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $today = Carbon::now(DailyAnalyticsAggregator::timezone())->format('Y-m-d');

        // Kejadian ada, tapi belum diagregasi: dashboard TIDAK membacanya.
        $this->event($entity, 'view', now(), 'h');

        $before = $this->stats($owner, $entity, "?from={$today}&to={$today}")->assertOk()->json('data');
        $this->assertSame(0, $before['summary']['views']);
        $this->assertCount(1, $before['series']);

        $this->artisan('analytics:aggregate-daily')->assertExitCode(0);

        $after = $this->stats($owner, $entity, "?from={$today}&to={$today}")->assertOk()->json('data');
        $this->assertSame(1, $after['summary']['views']);
        $this->assertSame(1, $after['summary']['unique_visitors_daily_total']);
    }

    public function test_period_validation_returns_422_with_field_names(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        $tomorrow = Carbon::now(DailyAnalyticsAggregator::timezone())->addDay()->format('Y-m-d');

        $this->stats($owner, $entity, '?from=kemarin')->assertStatus(422)->assertJsonValidationErrors('from');
        $this->stats($owner, $entity, "?to={$tomorrow}")->assertStatus(422)->assertJsonValidationErrors('to');
        $this->stats($owner, $entity, '?from=2026-12-10&to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to');
    }

    public function test_analytics_read_is_throttled_by_the_named_limiter(): void
    {
        [$owner, $entity] = $this->ownerWithEntity();
        RateLimiter::clear('analytics-read');
        $codes = [];

        for ($i = 0; $i < 65; $i++) {
            $codes[] = $this->stats($owner, $entity)->getStatusCode();
        }

        $this->assertSame(60, count(array_keys($codes, 200, true)));
        $this->assertSame(5, count(array_keys($codes, 429, true)));
    }

    // ---- flag turunan --------------------------------------------------

    public function test_entity_resource_publishes_analytics_flags_per_permission_and_plan(): void
    {
        [$owner, $entity] = $this->ownerWithEntity(basic: true, advanced: false, historyDays: 30);
        $operator = $this->member($entity, $this->operatorRole());

        $asOwner = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}")->json('data');
        $asOperator = $this->actingAs($operator, 'api')->getJson("/api/entities/{$entity->ulid}")->json('data');

        $this->assertTrue($asOwner['can_view_analytics']);
        $this->assertFalse($asOwner['can_view_analytics_breakdown']);
        $this->assertSame(30, $asOwner['analytics_history_days']);
        $this->assertFalse($asOperator['can_view_analytics']);
    }

    // ---- scheduler & rute ----------------------------------------------

    public function test_scheduler_has_three_analytics_entries_in_the_required_order(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'analytics:'))
            ->mapWithKeys(fn ($e) => [
                preg_match('/analytics:[a-z-]+/', $e->command, $m) ? $m[0] : '?' => $e->expression,
            ]);

        $this->assertSame(
            ['analytics:ensure-partitions', 'analytics:aggregate-daily', 'analytics:drop-old-partitions'],
            $events->keys()->all(),
        );

        $minutes = $events->map(fn ($expr) => (int) explode(' ', $expr)[0] + 60 * (int) explode(' ', $expr)[1])->values()->all();
        $this->assertTrue($minutes[0] < $minutes[1] && $minutes[1] < $minutes[2], 'ensure < aggregate < drop.');
    }

    public function test_no_route_reads_profile_events_and_analytics_routes_use_named_throttles(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());

        $eventRoutes = $routes->filter(fn ($r) => str_contains($r->uri(), 'events'));
        $this->assertCount(1, $eventRoutes);
        $this->assertSame(['POST'], array_values(array_diff($eventRoutes->first()->methods(), ['HEAD'])));
        $this->assertContains('throttle:analytics-ingest', $eventRoutes->first()->gatherMiddleware());

        $analytics = $routes->filter(fn ($r) => str_ends_with($r->uri(), '/analytics'));
        $this->assertCount(1, $analytics);
        $this->assertContains('throttle:analytics-read', $analytics->first()->gatherMiddleware());

        foreach (Artisan::all() as $name => $_) {
            // Pemicu pustaka: tidak ada command pembaca kejadian mentah.
            $this->assertStringNotContainsString('analytics:export', $name);
        }
    }
}
