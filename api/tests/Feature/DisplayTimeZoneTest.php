<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\FormSubmission;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\DailyAnalyticsAggregator;
use App\Services\FormSubmissionExportService;
use App\Support\DisplayTime;
use App\Support\FlocityMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/**
 * Semua waktu di sini jatuh antara 00.00 dan 07.00 WIB atau tepat
 * sebelumnya: satu-satunya rentang di mana hari WIB dan hari UTC berbeda.
 * Test pada siang hari hijau walau zona waktunya diabaikan.
 */
class DisplayTimeZoneTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    /** 01.00 WIB tanggal 1 Januari, masih 31 Desember menurut UTC. */
    private const EARLY = '2026-12-31T18:00:00Z';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dates_follow_the_config_and_analytics_shares_the_same_default(): void
    {
        $this->assertSame('1 Januari 2027', FlocityMail::date(Carbon::parse(self::EARLY)));
        $this->assertSame('Asia/Jakarta', DailyAnalyticsAggregator::timezone());

        config(['app.display_timezone' => 'UTC']);
        $this->assertSame('31 Desember 2026', FlocityMail::date(Carbon::parse(self::EARLY)));
        $this->assertSame('UTC', DailyAnalyticsAggregator::timezone());
    }

    public function test_invoice_pdf_prints_the_wib_date(): void
    {
        $invoice = Invoice::factory()->create([
            'entity_id' => Entity::factory()->create()->id,
            'plan_id' => Plan::factory()->create()->id,
            'issued_at' => Carbon::parse(self::EARLY),
        ]);

        // Data yang diserahkan ke view, bukan byte PDF: font subset
        // membuat pencarian teks tanggal di PDF tidak bisa diandalkan.
        $seen = null;
        view()->composer('pdf.invoice', function ($view) use (&$seen): void {
            $seen = $view->getData()['issuedAtFormatted'];
        });

        $owner = User::factory()->create();
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        EntityMember::create(['entity_id' => $invoice->entity_id, 'user_id' => $owner->id, 'entity_role_id' => $role->id, 'accepted_at' => now()]);
        $this->grantOwnerBilling($role);

        $this->actingAs($owner, 'api')->get("/api/invoices/{$invoice->ulid}/pdf")->assertOk();
        $this->assertSame('01 Januari 2027', $seen);
    }

    private function grantOwnerBilling(EntityRole $role): void
    {
        $permission = Permission::firstOrCreate(['slug' => 'entity.subscription.manage'], ['scope' => 'entity', 'description' => 'x']);
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id, 'role_scope' => 'entity', 'permission_id' => $permission->id, 'created_at' => now(),
        ]);
    }

    public function test_csv_export_filters_and_prints_by_wib_day(): void
    {
        $entity = Entity::factory()->create();
        $form = new EntityForm(['name' => 'Kontak', 'is_active' => true]);
        $form->forceFill(['entity_id' => $entity->id, 'slug' => 'kontak'])->save();
        foreach (['2026-12-31T16:59:00Z', '2026-12-31T17:01:00Z', '2027-01-01T16:59:00Z', '2027-01-01T17:01:00Z'] as $at) {
            (new FormSubmission)->forceFill([
                'form_id' => $form->id, 'entity_id' => $entity->id, 'data' => [],
                'ip_hash' => str_repeat('a', 64), 'submitted_at' => Carbon::parse($at),
            ])->save();
        }

        $response = app(FormSubmissionExportService::class)->export($form, User::factory()->create(), '2027-01-01', '2027-01-01', null);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Dikirim pada (WIB)', $csv);
        $this->assertStringContainsString('2027-01-01 00:01:00', $csv);
        $this->assertStringContainsString('2027-01-01 23:59:00', $csv);
        $this->assertStringNotContainsString('2026-12-31', $csv);
        $this->assertStringNotContainsString('2027-01-02', $csv);
        $this->assertSame(2, AuditLog::where('action', 'form_submission.exported')->sole()->changes['rows']);
    }

    public function test_ad_stats_change_day_at_wib_midnight_and_default_range_includes_today(): void
    {
        $ad = $this->ad(['starts_at' => Carbon::parse('2026-12-01'), 'ends_at' => Carbon::parse('2027-02-01')]);

        foreach (['2026-12-31T16:59:00Z', '2026-12-31T17:01:00Z'] as $at) {
            Carbon::setTestNow($at);
            $this->postJson("/api/ads/{$ad->ulid}/impression")->assertNoContent();
        }

        $this->assertSame(
            ['2026-12-31', '2027-01-01'],
            DB::table('advertisement_stats')->where('advertisement_id', $ad->id)->orderBy('date')->pluck('date')->all()
        );

        $data = $this->actingAs($this->platformUser(['ads.manage']))
            ->getJson("/api/admin/advertisements/{$ad->ulid}/stats")->assertOk()->json('data');
        $this->assertSame('2027-01-01', $data['to']);
        $this->assertSame(2, $data['totals']['impressions']);
    }

    public function test_expiry_reminder_is_picked_by_wib_day_and_says_the_same_number_of_days(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-31T00:00:00Z'); // 07.00 WIB, jadwal harian

        $owner = User::factory()->create();
        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
        $make = function (string $endsAt) use ($owner, $role): Entity {
            $entity = Entity::factory()->create();
            EntityMember::create(['entity_id' => $entity->id, 'user_id' => $owner->id, 'entity_role_id' => $role->id, 'accepted_at' => now()]);
            Subscription::factory()->create(['entity_id' => $entity->id, 'status' => 'active', 'ends_at' => Carbon::parse($endsAt)]);

            return $entity;
        };
        $tomorrow = $make(self::EARLY);                 // 1 Jan 01.00 WIB
        $dayAfter = $make('2027-01-01T18:00:00Z');      // 2 Jan 01.00 WIB, 1 Jan UTC

        config(['subscription.notify_days_before' => [1]]);
        $this->artisan('subscriptions:notify-expiring')->assertSuccessful();
        // `audit_logs.created_at` diisi jam database, bukan jam palsu test.
        DB::table('audit_logs')->where('action', 'subscription.expiring_notified')->update(['created_at' => now()]);
        $this->artisan('subscriptions:notify-expiring')->assertSuccessful();

        Notification::assertSentToTimes($owner, SubscriptionExpiringNotification::class, 1);
        Notification::assertSentTo($owner, SubscriptionExpiringNotification::class, function ($n) use ($tomorrow, $dayAfter, $owner): bool {
            $this->assertNotSame($dayAfter->id, $n->entity->id);
            $this->assertStringContainsString('berakhir 1 hari lagi', $n->toMail($owner)->subject);

            return $n->entity->id === $tomorrow->id;
        });
        $this->assertSame('2026-12-31', DisplayTime::today()->toDateString());
    }
}
