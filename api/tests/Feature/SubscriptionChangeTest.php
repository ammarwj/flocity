<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMedia;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\Invoice;
use App\Models\MediaFile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionActivationService;
use App\Services\SubscriptionChangeService;
use App\Support\FeatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Upgrade & downgrade langganan (docs/phase2-progress.md Tahap 5).
 * Pasangan pembanding diambil harfiah dari daftar periksa Tahap 5 —
 * lihat komentar per test untuk rujukannya.
 */
class SubscriptionChangeTest extends TestCase
{
    use RefreshDatabase;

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

    private function nonMember(): User
    {
        return User::factory()->create();
    }

    private function tokenFor(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    /**
     * Laravel menyimpan guard yang sudah di-resolve di container
     * aplikasi test (lihat pola yang sama di
     * `SubscriptionCheckoutTest::checkout()`). Dalam SATU test yang
     * memanggil endpoint ber-`auth:api` dengan DUA token milik user
     * berbeda secara berurutan, guard yang sudah ter-resolve untuk
     * token pertama tetap dipakai untuk request kedua tanpa
     * memperhatikan header `Authorization` baru — request kedua
     * diam-diam tetap jadi user pertama. `forgetScopedInstances()` +
     * `forgetGuards()` dipanggil sebelum TIAP request bergantian user,
     * supaya guard di-resolve ulang dari header yang sedang dikirim.
     */
    private function requestAs(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        $request = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user));

        return match ($method) {
            'GET' => $request->getJson($uri),
            'POST' => $request->postJson($uri, $data),
            'DELETE' => $request->deleteJson($uri),
            default => throw new \InvalidArgumentException("Metode tidak didukung: {$method}"),
        };
    }

    private function planWithGalleryLimit(int $limit): Plan
    {
        $feature = Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );

        $plan = Plan::factory()->create();
        $plan->features()->attach($feature->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    private function invoiceFor(Entity $entity, Plan $plan, string $billingPeriod = 'monthly'): Invoice
    {
        return Invoice::create([
            'entity_id' => $entity->id,
            'user_id' => $entity->created_by,
            'plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'billing_period_snapshot' => $billingPeriod,
            'amount' => 1,
            'status' => 'pending',
            'number' => 'INV-TEST-'.Str::random(10),
            'period_start' => now(),
            'period_end' => now()->addMonth(),
            'issued_at' => now(),
            'due_at' => now()->addDay(),
        ]);
    }

    /**
     * Pasangan #9: `scheduled_plan_id` terisi sesudah schedule, NULL
     * sesudah cancel.
     */
    public function test_schedule_then_cancel_toggles_scheduled_plan_id(): void
    {
        $entity = Entity::factory()->create();
        $fromPlan = $this->planWithGalleryLimit(30);
        $toPlan = $this->planWithGalleryLimit(10);

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $fromPlan->id,
        ]);

        $service = app(SubscriptionChangeService::class);

        $service->scheduleDowngrade($entity, $toPlan);
        $this->assertSame($toPlan->id, $subscription->refresh()->scheduled_plan_id);

        $service->cancelScheduledDowngrade($entity);
        $this->assertNull($subscription->refresh()->scheduled_plan_id);
    }

    /**
     * Pasangan #5: downgrade tidak langsung berlaku. `POST downgrade`
     * lalu segera `GET subscription` → plan masih lama, scheduled_plan
     * terisi.
     */
    public function test_downgrade_does_not_apply_immediately(): void
    {
        $entity = Entity::factory()->create();
        $fromPlan = $this->planWithGalleryLimit(30);
        $toPlan = $this->planWithGalleryLimit(10);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $fromPlan->id,
        ]);

        $owner = $this->ownerFor($entity);
        $token = $this->tokenFor($owner);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $toPlan->ulid])
            ->assertOk();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/entities/{$entity->ulid}/subscription")
            ->assertOk();

        $this->assertSame($fromPlan->slug, $response->json('data.plan.slug'));
        $this->assertSame($toPlan->slug, $response->json('data.scheduled_plan.slug'));
        $this->assertSame(30, $response->json('data.gallery_limit'));
    }

    /**
     * Pasangan #6: batalkan downgrade. `POST` lalu `DELETE`, majukan
     * waktu — karena `ExpireSubscriptions` (Tahap 6) belum ada, tidak
     * ada scheduler yang bisa "dijalankan" di sini. Dibuktikan SECARA
     * LOGIKA: `scheduled_plan_id` NULL dan `FeatureResolver::plan()`
     * masih membaca paket LAMA walau waktu sudah bergerak — karena
     * `plan_id` tidak pernah disentuh oleh `cancelScheduledDowngrade()`.
     *
     * Waktu dimajukan sampai MELEWATI `ends_at` TAPI TETAP DI DALAM
     * jendela grace (`config('subscription.grace_days')`, §0.2) —
     * bukan sampai benar-benar kedaluwarsa. Melewati grace akan membuat
     * `FeatureResolver` jatuh ke paket default TERLEPAS dari downgrade
     * dibatalkan atau tidak (itu perilaku `§0.2` yang benar, bukan efek
     * `cancelScheduledDowngrade()`), dan assert di bawah akan gagal
     * karena ALASAN YANG SALAH — bukan karena downgrade gagal dibatalkan.
     * Penerapan PENUH saat benar-benar kedaluwarsa adalah pekerjaan
     * Tahap 6, bukan diklaim selesai di sini.
     */
    public function test_cancelling_downgrade_keeps_original_plan(): void
    {
        $entity = Entity::factory()->create();
        $fromPlan = $this->planWithGalleryLimit(30);
        $toPlan = $this->planWithGalleryLimit(10);

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $fromPlan->id,
            'ends_at' => now()->addDay(),
        ]);

        $owner = $this->ownerFor($entity);
        $token = $this->tokenFor($owner);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $toPlan->ulid])
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson("/api/entities/{$entity->ulid}/subscription/downgrade")
            ->assertOk();

        // `ends_at` + 1 hari, masih di dalam grace 3 hari default.
        Carbon::setTestNow(now()->addDays(2));

        try {
            $this->assertNull($subscription->refresh()->scheduled_plan_id);
            $this->assertSame($fromPlan->id, FeatureResolver::plan($entity->refresh())->id);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Pasangan #7: downgrade lalu upgrade (bayar) sebelum periode habis
     * → paket akhir yang baru dibayar, bukan scheduled lama.
     */
    public function test_upgrade_after_scheduled_downgrade_clears_the_schedule(): void
    {
        $entity = Entity::factory()->create();
        $oldPlan = $this->planWithGalleryLimit(30);
        $scheduledDowngradePlan = $this->planWithGalleryLimit(10);
        $newPaidPlan = $this->planWithGalleryLimit(100);

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $oldPlan->id,
        ]);

        app(SubscriptionChangeService::class)->scheduleDowngrade($entity, $scheduledDowngradePlan);
        $this->assertSame($scheduledDowngradePlan->id, $subscription->refresh()->scheduled_plan_id);

        $invoice = $this->invoiceFor($entity, $newPaidPlan);
        app(SubscriptionActivationService::class)->activate($invoice);

        $subscription->refresh();
        $this->assertNull($subscription->scheduled_plan_id);
        $this->assertSame($newPaidPlan->id, $subscription->plan_id);
    }

    /**
     * Downgrade-lalu-upgrade (pembanding lain untuk invarian yang sama,
     * diminta eksplisit sebagai item #2): 31 foto tersembunyi oleh
     * downgrade, lalu tampil lagi sesudah upgrade dibayar — dibuktikan
     * lewat `EntityPublicResource`, bukan hanya baca kolom.
     */
    public function test_downgrade_then_upgrade_restores_full_gallery_on_public_profile(): void
    {
        $category = Category::factory()->create();
        $entity = Entity::factory()->published()->create(['primary_category_id' => $category->id]);

        $advancedPlan = $this->planWithGalleryLimit(30);
        $basicPlan = $this->planWithGalleryLimit(10);

        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $advancedPlan->id,
        ]);

        $this->createGalleryPhotos($entity, 31);

        app(SubscriptionChangeService::class)->scheduleDowngrade($entity, $basicPlan);

        // Downgrade belum berlaku (akhir periode) — galeri publik masih
        // 30 (limit paket LAMA), bukan 10. Scheduler Tahap 6 belum ada.
        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(30, $response->json('data.gallery'));

        // Bayar paket baru (>=31 foto) → scheduled dibersihkan, DAN
        // seluruh 31 foto tampil karena limit baru menampungnya.
        $biggerPlan = $this->planWithGalleryLimit(100);
        app(SubscriptionActivationService::class)->activate($this->invoiceFor($entity, $biggerPlan));

        $response = $this->getJson("/api/entities/{$entity->slug}/public")->assertOk();
        $this->assertCount(31, $response->json('data.gallery'));
        $this->assertSame(31, DB::table('entity_media')->where('entity_id', $entity->id)->count());
    }

    /**
     * Pasangan #8: upgrade tanpa proration. Langganan dengan 20 hari
     * sisa, bayar paket lain → `ends_at` baru dihitung dari TANGGAL
     * BAYAR, selisih terhadap `now()` sama dengan satu periode penuh —
     * bukan sekadar "berubah".
     */
    public function test_upgrade_has_no_proration_new_period_starts_from_payment_date(): void
    {
        $entity = Entity::factory()->create();
        $oldPlan = $this->planWithGalleryLimit(10);
        $newPlan = $this->planWithGalleryLimit(30);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $oldPlan->id,
            'started_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
        ]);

        $invoice = $this->invoiceFor($entity, $newPlan, 'monthly');
        app(SubscriptionActivationService::class)->activate($invoice);

        $endsAt = Subscription::where('entity_id', $entity->id)->first()->ends_at;

        $this->assertEqualsWithDelta(
            now()->copy()->addMonth()->getTimestamp(),
            $endsAt->getTimestamp(),
            5,
            'Upgrade seharusnya memulai periode penuh baru dari tanggal bayar, bukan menambah sisa periode lama.'
        );
    }

    /**
     * Isolasi antarentitas (#10): akun yang bukan anggota entitas
     * mendapat 403 di ketiga endpoint baru; owner mendapat 200.
     */
    public function test_non_member_is_forbidden_on_all_three_endpoints(): void
    {
        $entity = Entity::factory()->create();
        $plan = $this->planWithGalleryLimit(30);
        $targetPlan = $this->planWithGalleryLimit(10);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $owner = $this->ownerFor($entity);
        $stranger = $this->nonMember();

        $this->requestAs($stranger, 'GET', "/api/entities/{$entity->ulid}/subscription")
            ->assertForbidden();
        $this->requestAs($owner, 'GET', "/api/entities/{$entity->ulid}/subscription")
            ->assertOk();

        $this->requestAs($stranger, 'POST', "/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $targetPlan->ulid])
            ->assertForbidden();
        $this->requestAs($owner, 'POST', "/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $targetPlan->ulid])
            ->assertOk();

        $this->requestAs($stranger, 'DELETE', "/api/entities/{$entity->ulid}/subscription/downgrade")
            ->assertForbidden();
        $this->requestAs($owner, 'DELETE', "/api/entities/{$entity->ulid}/subscription/downgrade")
            ->assertOk();
    }

    /**
     * Entitas Free (tanpa baris `subscriptions`) yang mencoba downgrade
     * → 422 nonteknis, bukan 500 mentah.
     */
    public function test_downgrade_without_existing_subscription_is_rejected_with_422(): void
    {
        $entity = Entity::factory()->create();
        $plan = $this->planWithGalleryLimit(10);

        $owner = $this->ownerFor($entity);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $plan->ulid])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan');
    }

    /**
     * GAP QA 2026-12-09: `cancelScheduledDowngrade()` tanpa downgrade
     * terjadwal wajib NO-OP murni — tidak menulis `audit_logs` apa pun
     * (class itu tidak menulis `subscription_history` sama sekali, hanya
     * `AuditLog::record()`). Sabotase "hapus pengecekan
     * `scheduled_plan_id === null`" lolos tanpa memerahkan test apa pun
     * sampai test ini ditambahkan — `audit_logs` bertambah padahal tidak
     * ada downgrade terjadwal untuk dibatalkan.
     */
    public function test_cancelling_with_no_scheduled_downgrade_writes_no_audit_log(): void
    {
        $entity = Entity::factory()->create();
        $plan = $this->planWithGalleryLimit(30);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
        ]);

        $before = DB::table('audit_logs')
            ->where('action', 'subscription.downgrade_cancelled')
            ->count();

        app(SubscriptionChangeService::class)->cancelScheduledDowngrade($entity);

        $this->assertSame(
            $before,
            DB::table('audit_logs')->where('action', 'subscription.downgrade_cancelled')->count(),
            'cancelScheduledDowngrade() tanpa downgrade terjadwal seharusnya NO-OP, tidak menulis audit log.'
        );
    }

    /**
     * GERBANG 1 (docs/phase2-progress.md Tahap 6, KEPUTUSAN MENGIKAT):
     * `POST .../downgrade` ke paket LEBIH MAHAL dari paket aktif → 422,
     * TANPA menulis `scheduled_plan_id` apa pun. Ini lubang uang yang
     * audit keamanan Tahap 5 temukan (temuan #2): tanpa gerbang ini,
     * "downgrade" ke paket mahal menulis jadwal tanpa pembayaran, dan
     * Tahap 6 (`ExpireSubscriptions`) akan menerapkannya sebagai upgrade
     * gratis saat grace habis.
     */
    public function test_downgrade_to_more_expensive_plan_is_rejected_with_422(): void
    {
        $cheapPlan = Plan::factory()->create(['price_monthly' => 20000]);
        $expensivePlan = Plan::factory()->create(['price_monthly' => 100000]);

        $entity = Entity::factory()->create();
        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $cheapPlan->id,
            'billing_period' => 'monthly',
        ]);

        $owner = $this->ownerFor($entity);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $expensivePlan->ulid])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan');

        $this->assertNull(
            $subscription->refresh()->scheduled_plan_id,
            'Paket lebih mahal seharusnya ditolak SEBELUM menulis scheduled_plan_id apa pun.'
        );

        // Pembanding: target yang BUKAN paket aktif dan LEBIH MURAH
        // pada endpoint yang sama → 200. Paket di test ini sengaja
        // BUKAN `$cheapPlan` (itu = paket aktif, kasus NO-OP yang diuji
        // terpisah di `test_downgrade_to_current_plan_is_a_noop_without_history_row`),
        // supaya 422 di atas terbukti karena HARGA, bukan karena
        // endpointnya rusak untuk semua input.
        $evenCheaperPlan = Plan::factory()->create(['price_monthly' => 10000]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $evenCheaperPlan->ulid])
            ->assertOk();

        $this->assertSame($evenCheaperPlan->id, $subscription->refresh()->scheduled_plan_id);
    }

    /**
     * Pembanding harga yang lebih lengkap: downgrade ke paket SEDIKIT
     * lebih murah (bukan sama, bukan jauh lebih mahal) tetap diterima
     * 200 dan menulis jadwal — gerbang 1 membandingkan NOMINAL, bukan
     * `sort_order` atau nama.
     */
    public function test_downgrade_to_cheaper_plan_is_accepted(): void
    {
        $expensivePlan = Plan::factory()->create(['price_monthly' => 100000, 'sort_order' => 0]);
        $cheapPlan = Plan::factory()->create(['price_monthly' => 50000, 'sort_order' => 99]);

        $entity = Entity::factory()->create();
        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $expensivePlan->id,
            'billing_period' => 'monthly',
        ]);

        $owner = $this->ownerFor($entity);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $cheapPlan->ulid])
            ->assertOk();

        $this->assertSame($cheapPlan->id, $subscription->refresh()->scheduled_plan_id);
    }

    /**
     * Downgrade ke paket yang SAMA dengan paket aktif saat ini — KEPUTUSAN
     * yang diambil tugas ini: NO-OP (200), BUKAN 422. Ditulis eksplisit
     * di sini karena backend Tahap 5/`security` mencatatnya sebagai
     * perilaku AMBIGU yang menunggu keputusan; tahap ini memutuskannya.
     * Alasan NO-OP (bukan 422): akibatnya nol (dikonfirmasi audit Tahap
     * 5 — paket "ditukar" dengan dirinya sendiri), dan 422 untuk aksi
     * yang tidak merusak apa pun memaksa frontend menangani error untuk
     * sesuatu yang tidak salah. TIDAK menulis `scheduled_plan_id`
     * (tetap NULL) dan TIDAK menambah baris `subscription_history`.
     */
    public function test_downgrade_to_current_plan_is_a_noop_without_history_row(): void
    {
        $plan = $this->planWithGalleryLimit(30);

        $entity = Entity::factory()->create();
        $subscription = Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'billing_period' => 'monthly',
        ]);

        $owner = $this->ownerFor($entity);

        $historyBefore = DB::table('subscription_history')->where('entity_id', $entity->id)->count();

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $plan->ulid])
            ->assertOk();

        $this->assertNull($subscription->refresh()->scheduled_plan_id);
        $this->assertSame(
            $historyBefore,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Downgrade ke paket aktif sendiri seharusnya NO-OP, tidak menambah baris subscription_history.'
        );
    }

    /**
     * Dedup: DUA `POST .../downgrade` berturut-turut ke TARGET YANG
     * SAMA (bukan ke paket aktif) → hanya SATU baris `subscription_history`
     * untuk jadwal itu. `subscription_history` append-only tidak boleh
     * menumpuk baris yang tidak mengubah apa pun — ini temuan QA Tahap 5
     * ("3 baris untuk 3 panggilan POST, termasuk yang tidak berlaku")
     * yang tugas ini diminta menutup secara eksplisit.
     */
    public function test_repeated_downgrade_to_same_target_writes_history_once(): void
    {
        $currentPlan = $this->planWithGalleryLimit(30);
        $targetPlan = $this->planWithGalleryLimit(10);

        $entity = Entity::factory()->create();
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $currentPlan->id,
            'billing_period' => 'monthly',
        ]);

        $owner = $this->ownerFor($entity);
        $token = $this->tokenFor($owner);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $targetPlan->ulid])
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/entities/{$entity->ulid}/subscription/downgrade", ['plan' => $targetPlan->ulid])
            ->assertOk();

        $this->assertSame(
            1,
            DB::table('subscription_history')
                ->where('entity_id', $entity->id)
                ->where('to_plan_id', $targetPlan->id)
                ->count(),
            'Dua POST berturut ke target yang SAMA seharusnya menulis satu baris history, bukan dua.'
        );
    }

    /**
     * Helper: buat N baris `entity_media` collection gallery dengan
     * `sort_order` berurutan, media_file yang valid.
     */
    private function createGalleryPhotos(Entity $entity, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $mediaFile = MediaFile::create([
                'disk' => 'r2',
                'path' => "entities/{$entity->ulid}/gallery/{$i}.webp",
                'mime' => 'image/webp',
                'size_bytes' => 1000,
                'width' => 100,
                'height' => 100,
                'checksum' => hash('sha256', (string) $i),
            ]);

            EntityMedia::create([
                'entity_id' => $entity->id,
                'media_file_id' => $mediaFile->id,
                'collection' => 'gallery',
                'sort_order' => $i,
            ]);
        }
    }
}
