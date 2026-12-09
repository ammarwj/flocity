<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\FeatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Tahap 2 — docs/phase2-progress.md §0.1/§0.2. Pasangan
 * pembanding wajib, bukan assert tunggal (daftar periksa
 * `.claude/agents/qa.md` baris "Batas galeri per paket").
 */
class FeatureResolverTest extends TestCase
{
    use RefreshDatabase;

    private function defaultPlan(int $limit = 0): Plan
    {
        $plan = Plan::factory()->default()->create();
        $plan->features()->attach($this->galleryOrCreate()->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    private function galleryOrCreate(): Feature
    {
        return Feature::firstOrCreate(
            ['key' => 'gallery_max_photos'],
            ['name' => 'Jumlah foto galeri', 'type' => 'limit', 'unit' => 'foto']
        );
    }

    private function planWithGalleryLimit(int $limit): Plan
    {
        $plan = Plan::factory()->create();
        $plan->features()->attach($this->galleryOrCreate()->id, ['value' => $limit, 'enabled' => true]);

        return $plan;
    }

    /**
     * Dua entitas dalam SATU akun, paket berbeda (satu tanpa baris
     * subscriptions, satu berlangganan paket ber-gallery_max_photos=30)
     * -> dua gallery_limit berbeda. Assert satu entitas akan hijau
     * walau batasnya diambil dari akun.
     */
    public function test_two_entities_under_one_account_with_different_plans_get_different_limits(): void
    {
        $this->defaultPlan(0);
        $premiumLikePlan = $this->planWithGalleryLimit(30);

        $entityWithoutSubscription = Entity::factory()->create();
        $entityWithSubscription = Entity::factory()->create();

        Subscription::factory()->active()->create([
            'entity_id' => $entityWithSubscription->id,
            'plan_id' => $premiumLikePlan->id,
        ]);

        $this->assertSame(0, FeatureResolver::limit($entityWithoutSubscription, 'gallery_max_photos'));
        $this->assertSame(30, FeatureResolver::limit($entityWithSubscription, 'gallery_max_photos'));
        $this->assertNotSame(
            FeatureResolver::limit($entityWithoutSubscription, 'gallery_max_photos'),
            FeatureResolver::limit($entityWithSubscription, 'gallery_max_photos'),
        );
    }

    /**
     * Entitas yang SAMA, sebelum vs sesudah baris subscriptions dibuat
     * -> batas naik. Satu keadaan saja akan hijau walau resolver selalu
     * mengembalikan nilai default.
     */
    public function test_same_entity_limit_increases_after_subscription_row_is_created(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $entity = Entity::factory()->create();

        $this->assertSame(0, FeatureResolver::limit($entity, 'gallery_max_photos'));

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $paidPlan->id,
        ]);

        $this->assertSame(10, FeatureResolver::limit($entity->refresh(), 'gallery_max_photos'));
    }

    /**
     * Tiga jendela grace, tiga hasil: ends_at kemarin (masih jalan),
     * 2 hari lalu (masih jalan), 4 hari lalu (turun default). Menguji
     * hanya "sudah lewat vs belum lewat" akan hijau walau grace_days
     * dibaca sebagai 0.
     */
    public function test_three_grace_windows_three_outcomes(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $yesterday = Entity::factory()->create();
        Subscription::factory()->grace(1)->create(['entity_id' => $yesterday->id, 'plan_id' => $paidPlan->id]);

        $twoDaysAgo = Entity::factory()->create();
        Subscription::factory()->grace(2)->create(['entity_id' => $twoDaysAgo->id, 'plan_id' => $paidPlan->id]);

        $fourDaysAgo = Entity::factory()->create();
        Subscription::factory()->grace(4)->create(['entity_id' => $fourDaysAgo->id, 'plan_id' => $paidPlan->id]);

        $this->assertSame(10, FeatureResolver::limit($yesterday, 'gallery_max_photos'), 'ends_at kemarin masih dalam grace 3 hari.');
        $this->assertSame(10, FeatureResolver::limit($twoDaysAgo, 'gallery_max_photos'), 'ends_at 2 hari lalu masih dalam grace 3 hari.');
        $this->assertSame(0, FeatureResolver::limit($fourDaysAgo, 'gallery_max_photos'), 'ends_at 4 hari lalu sudah melewati grace 3 hari -> default.');
    }

    /**
     * Batas jendela diuji pada KEDUA sisinya: tepat ends_at + 3 hari
     * minus satu menit -> masih jalan; plus satu menit -> default.
     * Off-by-one di perbandingan tanggal hanya muncul di satu hari
     * dari tiga, jadi test "4 hari lalu" saja tidak menjepitnya.
     */
    public function test_grace_window_boundary_both_sides(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $justInside = Entity::factory()->create();
        Subscription::factory()->create([
            'entity_id' => $justInside->id,
            'plan_id' => $paidPlan->id,
            'status' => 'grace',
            'started_at' => now()->subDays(30),
            // ends_at sedemikian hingga (ends_at + 3 hari) adalah satu menit DI MASA DEPAN.
            'ends_at' => now()->subDays(3)->addMinute(),
        ]);

        $justOutside = Entity::factory()->create();
        Subscription::factory()->create([
            'entity_id' => $justOutside->id,
            'plan_id' => $paidPlan->id,
            'status' => 'grace',
            'started_at' => now()->subDays(30),
            // ends_at sedemikian hingga (ends_at + 3 hari) adalah satu menit DI MASA LALU.
            'ends_at' => now()->subDays(3)->subMinute(),
        ]);

        $this->assertSame(10, FeatureResolver::limit($justInside, 'gallery_max_photos'), 'Satu menit SEBELUM batas grace -> masih paket berbayar.');
        $this->assertSame(0, FeatureResolver::limit($justOutside, 'gallery_max_photos'), 'Satu menit SESUDAH batas grace -> default.');
    }

    /**
     * grace_days diubah lewat config jadi 0 -> entitas yang tadinya
     * grace langsung turun. Membuktikan angkanya DIBACA dari config,
     * bukan ditulis di kode.
     */
    public function test_grace_days_is_read_from_config_not_hardcoded(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $entity = Entity::factory()->create();
        Subscription::factory()->grace(2)->create(['entity_id' => $entity->id, 'plan_id' => $paidPlan->id]);

        $this->assertSame(10, FeatureResolver::limit($entity, 'gallery_max_photos'), 'Dengan grace_days default (3), 2 hari lalu masih jalan.');

        config(['subscription.grace_days' => 0]);

        $this->assertSame(0, FeatureResolver::limit($entity, 'gallery_max_photos'), 'Dengan grace_days=0, entitas yang tadinya grace langsung turun ke default.');
    }

    /**
     * status = 'active' tapi ends_at + grace sudah lewat -> batas
     * turun ke default TANPA scheduler pernah jalan. Membedakan
     * "diturunkan" dari "disimpan" — bukti akses tidak bergantung
     * pada tulisan scheduler.
     */
    public function test_status_active_but_past_grace_window_still_falls_back_to_default_without_scheduler(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $entity = Entity::factory()->create();
        // status MASIH 'active' secara eksplisit, walau tanggalnya sudah lewat jauh.
        Subscription::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $paidPlan->id,
            'status' => 'active',
            'started_at' => now()->subDays(40),
            'ends_at' => now()->subDays(10),
        ]);

        // Tidak ada Artisan::call() atau command scheduler apa pun dipanggil di test ini.
        $this->assertSame(0, FeatureResolver::limit($entity, 'gallery_max_photos'));
    }

    /**
     * status = 'cancelled' tapi ends_at belum lewat -> masih dapat
     * paketnya sampai habis masa bayar.
     */
    public function test_cancelled_status_with_ends_at_in_future_still_gets_the_plan(): void
    {
        $this->defaultPlan(0);
        $paidPlan = $this->planWithGalleryLimit(10);

        $entity = Entity::factory()->create();
        Subscription::factory()->cancelled()->create(['entity_id' => $entity->id, 'plan_id' => $paidPlan->id]);

        $this->assertSame(10, FeatureResolver::limit($entity, 'gallery_max_photos'));
    }

    /**
     * plan(): nama/paket default bukan ditebak dari slug/name.
     */
    public function test_plan_returns_default_plan_object_for_entity_without_subscription(): void
    {
        $defaultPlan = $this->defaultPlan(0);
        $entity = Entity::factory()->create();

        $this->assertSame($defaultPlan->id, FeatureResolver::plan($entity)->id);
    }
}
