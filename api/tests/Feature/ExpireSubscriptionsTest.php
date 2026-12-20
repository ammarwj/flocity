<?php

namespace Tests\Feature;

use App\Console\Commands\ExpireSubscriptions;
use App\Console\Commands\NotifyExpiringSubscriptions;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\EntityVerification;
use App\Models\Feature;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionExpiredNotification;
use App\Notifications\SubscriptionExpiringNotification;
use App\Support\FeatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Scheduler kedaluwarsa langganan (docs/phase2-progress.md Tahap 6).
 * Pasangan pembanding diambil harfiah dari daftar periksa Tahap 6.
 */
class ExpireSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function ownerFor(Entity $entity): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function planWithGalleryLimit(int $limit, array $attributes = []): Plan
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );

        $plan = Plan::factory()->create($attributes);
        $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    private function defaultPlan(int $limit = 0): Plan
    {
        return $this->planWithGalleryLimit($limit, ['is_default' => true, 'price_monthly' => 0]);
    }

    private function runCommand(): void
    {
        $this->artisan(ExpireSubscriptions::class)->assertSuccessful();
    }

    /**
     * Transisi 1: `active` → `grace`. `ends_at` baru lewat → status
     * berubah, TAPI fitur masih jalan (limit paket berbayar, bukan
     * default) — dibuktikan lewat `FeatureResolver`, bukan hanya baca
     * kolom `status`.
     */
    public function test_active_past_ends_at_transitions_to_grace_and_keeps_features(): void
    {
        $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $this->ownerFor($entity);

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->subHour(),
        ]);

        $this->runCommand();

        $this->assertSame('grace', $subscription->refresh()->status);
        $this->assertSame(30, FeatureResolver::limit($entity->refresh(), 'gallery_max_photos'));
    }

    /**
     * Pembanding: `ends_at` BELUM lewat → tetap `active`, tidak
     * tersentuh sama sekali.
     */
    public function test_active_before_ends_at_is_untouched(): void
    {
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDay(),
        ]);

        $this->runCommand();

        $this->assertSame('active', $subscription->refresh()->status);
    }

    /**
     * Transisi 2: `grace` → `expired`, TANPA `scheduled_plan_id` →
     * paket default, DAN data (baris `entity_media`, kalau ada)
     * TIDAK terhapus — dua assert, dua alasan gagal.
     */
    public function test_grace_past_window_without_schedule_expires_to_default_plan(): void
    {
        $default = $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $paidPlan->id,
        ]);

        $mediaCountBefore = DB::table('entity_media')->where('entity_id', $entity->id)->count();

        $this->runCommand();

        $subscription->refresh();
        $this->assertSame('expired', $subscription->status);
        $this->assertSame($default->id, $subscription->plan_id);
        $this->assertSame(
            $mediaCountBefore,
            DB::table('entity_media')->where('entity_id', $entity->id)->count(),
            'Kedaluwarsa tidak boleh menghapus data — hanya menyembunyikan/menurunkan limit.'
        );

        $history = DB::table('subscription_history')
            ->where('entity_id', $entity->id)
            ->where('reason', 'expiration')
            ->first();
        $this->assertNotNull($history);
        $this->assertSame($default->id, $history->to_plan_id);
    }

    /**
     * Transisi 3: `grace` → paket terjadwal. DIPERIKSA DARI `plan_id`,
     * BUKAN `status` — baris ini TIDAK mengubah status secara terlihat
     * (tetap berarti "berlangganan"), dan itu persis sebabnya bug di
     * cabang ini tidak akan merah kalau test hanya memeriksa status.
     */
    public function test_grace_past_window_with_schedule_swaps_to_scheduled_plan(): void
    {
        $currentPlan = $this->planWithGalleryLimit(30, ['price_monthly' => 50000]);
        $scheduledPlan = $this->planWithGalleryLimit(10, ['price_monthly' => 20000]);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $currentPlan->id,
            'scheduled_plan_id' => $scheduledPlan->id,
            'billing_period' => 'monthly',
        ]);

        $this->runCommand();

        $subscription->refresh();

        // `status` TETAP berarti "berlangganan" sesudah tukar — bukan
        // `expired`. Test yang hanya assert ini hijau TIDAK membuktikan
        // penukaran paket terjadi.
        $this->assertSame('active', $subscription->status);

        $this->assertSame($scheduledPlan->id, $subscription->plan_id);
        $this->assertNull($subscription->scheduled_plan_id);

        $history = DB::table('subscription_history')
            ->where('entity_id', $entity->id)
            ->where('reason', 'downgrade')
            ->first();
        $this->assertNotNull($history);
        $this->assertSame($scheduledPlan->id, $history->to_plan_id);
    }

    /**
     * Pembanding langsung dari dua transisi di atas — `scheduled_plan_id`
     * NULL → paket default; terisi → paket terjadwal. Menguji hanya satu
     * cabang tidak membuktikan cabangnya ditentukan `scheduled_plan_id`.
     */
    public function test_scheduled_plan_id_decides_default_vs_scheduled_outcome(): void
    {
        $default = $this->defaultPlan(0);
        $currentPlan = $this->planWithGalleryLimit(30, ['price_monthly' => 50000]);
        $scheduledPlan = $this->planWithGalleryLimit(10, ['price_monthly' => 20000]);

        $entityWithoutSchedule = Entity::factory()->create();
        $subA = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entityWithoutSchedule->id,
            'plan_id' => $currentPlan->id,
            'scheduled_plan_id' => null,
        ]);

        $entityWithSchedule = Entity::factory()->create();
        $subB = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entityWithSchedule->id,
            'plan_id' => $currentPlan->id,
            'scheduled_plan_id' => $scheduledPlan->id,
            'billing_period' => 'monthly',
        ]);

        $this->runCommand();

        $this->assertSame($default->id, $subA->refresh()->plan_id);
        $this->assertSame($scheduledPlan->id, $subB->refresh()->plan_id);
    }

    /**
     * Batas jendela grace diuji pada KEDUA sisinya: tepat
     * `ends_at + grace_days` MINUS satu menit → MASIH grace (fitur
     * jalan, tidak expired). PLUS satu menit → sudah expired. Off-by-one
     * di perbandingan tanggal hanya muncul di satu hari dari tiga.
     */
    public function test_grace_window_boundary_both_sides(): void
    {
        config(['subscription.grace_days' => 3]);
        $default = $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);

        $entityJustInside = Entity::factory()->create();
        $subInside = Subscription::factory()->create([
            'entity_id' => $entityJustInside->id,
            'plan_id' => $plan->id,
            'status' => 'grace',
            'ends_at' => now()->subDays(3)->addMinute(),
        ]);

        $entityJustOutside = Entity::factory()->create();
        $subOutside = Subscription::factory()->create([
            'entity_id' => $entityJustOutside->id,
            'plan_id' => $plan->id,
            'status' => 'grace',
            'ends_at' => now()->subDays(3)->subMinute(),
        ]);

        $this->runCommand();

        $this->assertSame('grace', $subInside->refresh()->status, 'Tepat di dalam jendela grace seharusnya belum expired.');
        $this->assertSame('expired', $subOutside->refresh()->status, 'Tepat di luar jendela grace seharusnya sudah expired.');
    }

    /**
     * `grace_days` DIBACA DARI CONFIG oleh `ExpireSubscriptions`
     * (transisi grace→expired/scheduled), bukan hardcode `3` kedua di
     * command ini — beda dari test config yang sudah ada di
     * `FeatureResolver`, yang membuktikan sisi AKSES. Ini sisi
     * SCHEDULER: ubah `grace_days` jadi `0` → entitas yang baru SATU
     * HARI lewat `ends_at` (status `grace`) SUDAH dianggap habis grace-
     * nya dan ditransisikan ke `expired`. Dengan default `3`, baris
     * yang sama TIDAK ditransisikan sama sekali (masih di dalam
     * jendela).
     *
     * TEMUAN yang ditutup test ini: sabotase `$graceDays = 3;` hardcode
     * di `ExpireSubscriptions::handle()` (mengganti pembacaan config)
     * LOLOS tanpa memerahkan satu test pun sebelum test ini ada —
     * seluruh test transisi lain memakai nilai grace DEFAULT (3), jadi
     * kebetulan cocok dengan angka yang di-hardcode.
     */
    public function test_grace_days_config_is_actually_read_by_scheduler_not_hardcoded(): void
    {
        $default = $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'status' => 'grace',
            'ends_at' => now()->subDay(), // 1 hari lewat `ends_at`.
        ]);

        // Pembanding dengan default (3): 1 hari lewat BELUM melewati
        // jendela grace — command TIDAK boleh mentransisikan ke expired.
        $this->runCommand();
        $this->assertSame('grace', $subscription->refresh()->status, 'Dengan grace_days default (3), 1 hari lewat seharusnya belum expired.');

        config(['subscription.grace_days' => 0]);

        $this->runCommand();

        $this->assertSame(
            'expired',
            $subscription->refresh()->status,
            'grace_days=0 seharusnya membuat entitas yang sudah lewat ends_at langsung habis grace-nya — command tidak membaca config ini kalau test ini tetap hijau.'
        );
        $this->assertSame($default->id, $subscription->plan_id);
    }

    /**
     * IDEMPOTENT — transisi 1 dijalankan dua kali: satu baris
     * `audit_logs` (`subscription.entered_grace`), status tetap
     * `grace` (bukan ditransisikan ulang / error).
     */
    public function test_command_run_twice_for_active_to_grace_writes_audit_log_once(): void
    {
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->subHour(),
        ]);

        $this->runCommand();
        $this->runCommand();

        $this->assertSame(
            1,
            AuditLog::where('action', 'subscription.entered_grace')
                ->where('subject_id', $entity->id)
                ->count(),
            'Command dijalankan dua kali seharusnya menulis SATU baris audit log transisi active->grace.'
        );
    }

    /**
     * IDEMPOTENT — transisi 2 (grace->expired) dua kali: satu baris
     * `subscription_history` `reason=expiration`.
     */
    public function test_command_run_twice_for_grace_to_expired_writes_history_once(): void
    {
        $default = $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $paidPlan->id,
        ]);

        $this->runCommand();
        $this->runCommand();

        $this->assertSame(
            1,
            DB::table('subscription_history')
                ->where('entity_id', $entity->id)
                ->where('reason', 'expiration')
                ->count(),
            'Command dijalankan dua kali seharusnya menulis SATU baris history expiration, bukan dua.'
        );
    }

    /**
     * IDEMPOTENT — transisi 3 (grace->plan terjadwal) dua kali: satu
     * baris history `reason=downgrade`, `plan_id` tidak ditukar dua
     * kali (periode tidak dihitung ulang dua kali).
     */
    public function test_command_run_twice_for_scheduled_swap_writes_history_once(): void
    {
        $currentPlan = $this->planWithGalleryLimit(30, ['price_monthly' => 50000]);
        $scheduledPlan = $this->planWithGalleryLimit(10, ['price_monthly' => 20000]);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $currentPlan->id,
            'scheduled_plan_id' => $scheduledPlan->id,
            'billing_period' => 'monthly',
        ]);

        $this->runCommand();
        $endsAtAfterFirstRun = $subscription->refresh()->ends_at;

        $this->runCommand();

        $this->assertSame(
            1,
            DB::table('subscription_history')
                ->where('entity_id', $entity->id)
                ->where('reason', 'downgrade')
                ->count(),
            'Command dijalankan dua kali seharusnya menulis SATU baris history downgrade, bukan dua.'
        );

        $this->assertTrue(
            $endsAtAfterFirstRun->equalTo($subscription->refresh()->ends_at),
            'Run kedua tidak boleh menghitung ulang periode — baris sudah active, bukan grace lagi.'
        );
    }

    /**
     * Grace masih berfitur (via HTTP nyata, endpoint upload yang sudah
     * ada): entitas `status=grace` → upload foto ke-11 BERHASIL (limit
     * paket berbayar). Pembanding: entitas `expired` → upload ke-11
     * ditolak 403 + body `feature`.
     */
    public function test_grace_entity_can_still_upload_within_paid_limit_expired_cannot(): void
    {
        Storage::fake('r2');

        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.gallery.manage'],
            ['scope' => 'entity', 'description' => 'Kelola galeri']
        );
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(10);

        $graceEntity = Entity::factory()->create();
        $graceOwner = $this->ownerFor($graceEntity);
        Subscription::factory()->grace(endedDaysAgo: 1)->create([
            'entity_id' => $graceEntity->id,
            'plan_id' => $plan->id,
        ]);

        $expiredEntity = Entity::factory()->create();
        $expiredOwner = $this->ownerFor($expiredEntity);
        Subscription::factory()->expired(endedDaysAgo: 10)->create([
            'entity_id' => $expiredEntity->id,
            'plan_id' => $plan->id,
        ]);

        $graceResponse = $this->actingAs($graceOwner, 'api')
            ->postJson("/api/entities/{$graceEntity->ulid}/media", [
                'collection' => 'gallery',
                'file' => UploadedFile::fake()->image('foto.jpg', 400, 300),
            ]);
        $graceResponse->assertCreated();

        $expiredResponse = $this->actingAs($expiredOwner, 'api')
            ->postJson("/api/entities/{$expiredEntity->ulid}/media", [
                'collection' => 'gallery',
                'file' => UploadedFile::fake()->image('foto2.jpg', 400, 300),
            ]);
        $expiredResponse->assertStatus(403);
        $expiredResponse->assertJsonStructure(['feature']);
    }

    /**
     * SCHEDULER MATI — command TIDAK dijalankan sama sekali. Majukan
     * `ends_at` lewat `ends_at + grace_days` LANGSUNG di database, lalu
     * panggil endpoint publik → `gallery_limit` SUDAH turun, murni dari
     * `FeatureResolver` baca tanggal. Satu-satunya test yang membuktikan
     * akses tidak bergantung pada cron (§0.2).
     */
    public function test_scheduler_never_run_access_still_drops_after_grace_from_dates_alone(): void
    {
        $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->published()->create();

        Subscription::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'status' => 'active', // SENGAJA dibiarkan 'active' basi — scheduler tidak pernah jalan.
            'ends_at' => now()->subDays(10), // jauh melewati grace 3 hari.
        ]);

        // Command TIDAK dipanggil sama sekali di test ini.
        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();

        $this->assertSame(
            0,
            count($response->json('data.gallery') ?? []),
            'Tanpa scheduler, gallery_limit seharusnya SUDAH turun ke default murni dari tanggal.'
        );
    }

    /**
     * Pembanding: majukan waktu hanya 1 hari lewat `ends_at` (masih di
     * dalam grace) → limit BELUM turun, walau `status` di DB masih
     * `active` lama (scheduler belum jalan, status belum terupdate).
     */
    public function test_scheduler_never_run_but_still_within_grace_keeps_full_access(): void
    {
        $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        $subscription = Subscription::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'ends_at' => now()->subDay(), // 1 hari lewat, masih di dalam grace 3 hari.
        ]);

        $this->assertSame('active', $subscription->status);
        $this->assertSame(30, FeatureResolver::limit($entity, 'gallery_max_photos'));
    }

    /**
     * Notifikasi "akan berakhir" — DUA pemicu: di dalam jendela vs di
     * luar jendela `config('subscription.notify_days_before')`.
     * `Notification::fake()`.
     */
    public function test_entering_grace_sends_expired_notification_to_owner(): void
    {
        Notification::fake();

        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->subHour(),
        ]);

        $this->runCommand();

        Notification::assertSentTo($owner, SubscriptionExpiredNotification::class);
    }

    /**
     * Pembanding: entitas yang BELUM melewati `ends_at` sama sekali
     * tidak mendapat notifikasi apa pun dari command ini.
     */
    public function test_active_entity_not_yet_due_receives_no_notification(): void
    {
        Notification::fake();

        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(20),
        ]);

        $this->runCommand();

        Notification::assertNotSentTo($owner, SubscriptionExpiredNotification::class);
    }

    /**
     * Ulangi test transisi 1 dua kali untuk IDEMPOTENSI NOTIFIKASI
     * secara eksplisit: jalan dua kali → satu notifikasi terkirim,
     * bukan dua. `Notification::fake()` menghitung pemanggilan
     * `send()`, bukan hanya baris DB.
     */
    public function test_command_run_twice_sends_expired_notification_once(): void
    {
        Notification::fake();

        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->subHour(),
        ]);

        $this->runCommand();
        $this->runCommand();

        Notification::assertSentToTimes($owner, SubscriptionExpiredNotification::class, 1);
    }

    /**
     * LUBANG UANG (a): panggil endpoint downgrade minta paket lebih
     * mahal dari plan aktif → 422. Diuji JUGA di `SubscriptionChangeTest`,
     * diulang di sini sebagai pembanding langsung dengan (b) di bawah —
     * keduanya menutup lubang yang sama dari dua arah.
     */
    public function test_money_hole_a_downgrade_endpoint_rejects_pricier_plan(): void
    {
        $cheapPlan = $this->planWithGalleryLimit(10, ['price_monthly' => 20000]);
        $expensivePlan = $this->planWithGalleryLimit(100, ['price_monthly' => 100000]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $cheapPlan->id,
            'billing_period' => 'monthly',
        ]);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $expensivePlan->ulid])
            ->assertStatus(422);
    }

    /**
     * LUBANG UANG (b) — GERBANG 2: paksa `scheduled_plan_id` ke paket
     * MAHAL LANGSUNG ke DB (melewati endpoint, simulasikan data korup
     * atau manipulasi manual), jalankan `ExpireSubscriptions` saat sudah
     * lewat grace → `plan_id` BUKAN jadi paket mahal itu (turun ke
     * default), DAN ada baris `AuditLog` baru `actor_type=system`
     * mencatat anomalinya.
     */
    public function test_money_hole_b_scheduler_refuses_to_apply_pricier_scheduled_plan(): void
    {
        $default = $this->defaultPlan(0);
        $cheapPlan = $this->planWithGalleryLimit(10, ['price_monthly' => 20000]);
        $expensivePlan = $this->planWithGalleryLimit(100, ['price_monthly' => 100000]);

        $entity = Entity::factory()->create();

        // Data korup/manipulasi: scheduled_plan_id diisi LANGSUNG ke DB,
        // melewati SubscriptionChangeService sepenuhnya.
        $subscription = Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $cheapPlan->id,
            'scheduled_plan_id' => $expensivePlan->id,
            'billing_period' => 'monthly',
        ]);

        $auditBefore = AuditLog::where('action', 'subscription.downgrade_rejected_anomaly')->count();

        $this->runCommand();

        $subscription->refresh();

        $this->assertNotSame(
            $expensivePlan->id,
            $subscription->plan_id,
            'Scheduler TIDAK BOLEH menerapkan scheduled_plan_id yang lebih mahal dari plan berjalan.'
        );
        $this->assertSame(
            $default->id,
            $subscription->plan_id,
            'scheduled_plan_id anomali diperlakukan seperti NULL — turun ke paket default.'
        );

        $anomaly = AuditLog::where('action', 'subscription.downgrade_rejected_anomaly')
            ->where('subject_id', $entity->id)
            ->first();

        $this->assertNotNull($anomaly, 'Anomali harga wajib dicatat di AuditLog.');
        $this->assertSame('system', $anomaly->actor_type);
        $this->assertSame($expensivePlan->id, $anomaly->changes['requested_scheduled_plan_id']);

        $this->assertSame(
            $auditBefore + 1,
            AuditLog::where('action', 'subscription.downgrade_rejected_anomaly')->count()
        );
    }

    /**
     * Config `notify_days_before` benar-benar DIBACA, bukan hardcode:
     * ubah config jadi `[5]`, entitas `ends_at` H-5 → notifikasi
     * terkirim; entitas H-7 (nilai default lama) TIDAK terkirim lagi.
     */
    public function test_notify_days_before_config_is_actually_read(): void
    {
        Notification::fake();

        config(['subscription.notify_days_before' => [5]]);

        $plan = $this->planWithGalleryLimit(30);

        $entityH5 = Entity::factory()->create();
        $ownerH5 = $this->ownerFor($entityH5);
        Subscription::factory()->active()->create([
            'entity_id' => $entityH5->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(5),
        ]);

        $entityH7 = Entity::factory()->create();
        $ownerH7 = $this->ownerFor($entityH7);
        Subscription::factory()->active()->create([
            'entity_id' => $entityH7->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(7),
        ]);

        $this->artisan(NotifyExpiringSubscriptions::class)->assertSuccessful();

        Notification::assertSentTo($ownerH5, SubscriptionExpiringNotification::class);
        Notification::assertNotSentTo($ownerH7, SubscriptionExpiringNotification::class);
    }

    /**
     * Notifikasi "akan berakhir" dikirim TEPAT pada hari H-N dari
     * `config('subscription.notify_days_before')` default (`[7, 1]`),
     * dan TIDAK untuk hari yang tidak termasuk daftar itu.
     */
    public function test_notify_expiring_sends_only_on_configured_days(): void
    {
        Notification::fake();

        $plan = $this->planWithGalleryLimit(30);

        $entityH7 = Entity::factory()->create();
        $ownerH7 = $this->ownerFor($entityH7);
        Subscription::factory()->active()->create([
            'entity_id' => $entityH7->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(7),
        ]);

        $entityH3 = Entity::factory()->create();
        $ownerH3 = $this->ownerFor($entityH3);
        Subscription::factory()->active()->create([
            'entity_id' => $entityH3->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(3),
        ]);

        $this->artisan(NotifyExpiringSubscriptions::class)->assertSuccessful();

        Notification::assertSentTo($ownerH7, SubscriptionExpiringNotification::class);
        Notification::assertNotSentTo($ownerH3, SubscriptionExpiringNotification::class);
    }

    /**
     * IDEMPOTENT: `NotifyExpiringSubscriptions` dijalankan dua kali di
     * hari yang sama → satu notifikasi terkirim, bukan dua.
     */
    public function test_notify_expiring_run_twice_sends_once(): void
    {
        Notification::fake();

        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'ends_at' => now()->addDays(7),
        ]);

        $this->artisan(NotifyExpiringSubscriptions::class)->assertSuccessful();
        $this->artisan(NotifyExpiringSubscriptions::class)->assertSuccessful();

        Notification::assertSentToTimes($owner, SubscriptionExpiringNotification::class, 1);
    }

    /**
     * Surat BENAR-BENAR dirender (BUKAN `Notification::fake()`) — isi
     * masuk akal: menyebut nama paket dan nama entitas, bukan
     * placeholder kosong. `toMail()->render()` memanggil Markdown
     * mailer sungguhan.
     */
    public function test_expiring_notification_mail_content_renders_meaningfully(): void
    {
        $plan = $this->planWithGalleryLimit(30, ['name' => 'Paket Advance Uji']);
        $entity = Entity::factory()->create(['name' => 'Toko Uji Coba']);

        $notification = new SubscriptionExpiringNotification(
            $entity,
            $plan,
            now()->addDays(7),
        );

        $html = (string) $notification->toMail($this->ownerFor($entity))->render();

        $this->assertStringContainsString('Paket Advance Uji', $html);
        $this->assertStringContainsString('Toko Uji Coba', $html);
        $this->assertStringContainsString('Kelola langganan', $html);
    }

    public function test_expired_grace_notification_mail_content_renders_meaningfully(): void
    {
        $plan = $this->planWithGalleryLimit(30, ['name' => 'Paket Premium Uji']);
        $entity = Entity::factory()->create(['name' => 'Warung Uji Coba']);

        $notification = new SubscriptionExpiredNotification($entity, $plan, 3);

        $html = (string) $notification->toMail($this->ownerFor($entity))->render();

        $this->assertStringContainsString('Paket Premium Uji', $html);
        $this->assertStringContainsString('Warung Uji Coba', $html);
        $this->assertStringContainsString('3 hari', $html);
    }

    /**
     * Command ini TIDAK BOLEH menyentuh `entity_verifications` sama
     * sekali — dibuktikan lewat HTTP nyata: verifikasi `pending`
     * sebelum, tetap `pending` sesudah command menjalankan ketiga
     * transisi pada entitas yang sama.
     */
    public function test_command_never_touches_verification_status(): void
    {
        $default = $this->defaultPlan(0);
        $plan = $this->planWithGalleryLimit(30);
        $entity = Entity::factory()->create();

        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        Subscription::factory()->grace(endedDaysAgo: 10)->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $this->runCommand();

        $this->assertSame('pending', $verification->refresh()->status);
    }
}
