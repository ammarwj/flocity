<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\FormSubmission;
use App\Models\Subscription;
use App\Services\ProfileEventService;
use App\Support\ProfileEventPartitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Kiriman formulir tercatat ke analitik (keputusan user 2026-12-17).
 * Tiga hal yang dibandingkan: kiriman sukses VS kiriman ditolak (angka
 * hanya naik pada yang sukses), entitas dengan analitik VS tanpa (tetap
 * tercatat), dan pencatatan sehat VS gagal (kiriman warga tetap lolos).
 */
class FormSubmissionAnalyticsTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private $entity;

    private $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        ProfileEventPartitions::ensureWindow();
        Cache::flush();
        RateLimiter::clear('forms-submit');

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity, customForms: 2);
        $this->form = $this->makeForm($this->entity);
    }

    private function submitUrl(): string
    {
        return "/api/entities/{$this->entity->slug}/forms/{$this->form->slug}/submissions";
    }

    private function formEvents(): int
    {
        return DB::table('profile_events')->where('entity_id', $this->entity->id)->where('type', 'form')->count();
    }

    private function attachAnalytics($plan): void
    {
        foreach (['basic_analytics' => [0, true], 'advanced_analytics' => [0, true], 'analytics_history_days' => [30, true]] as $key => [$value, $enabled]) {
            $plan->features()->attach(Feature::where('key', $key)->firstOrFail()->id, ['value' => $value, 'enabled' => $enabled]);
        }
    }

    public function test_successful_submission_adds_exactly_one_form_event_and_a_rejected_one_adds_none(): void
    {
        $this->assertSame(0, $this->formEvents());

        // Ditolak (field wajib kosong) → nol kejadian.
        $this->postJson($this->submitUrl(), ['data' => []])->assertStatus(422);
        $this->assertSame(0, $this->formEvents());

        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form)])->assertCreated();
        $this->assertSame(1, $this->formEvents());

        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form, 'Warga Dua')])->assertCreated();
        $this->assertSame(2, $this->formEvents());

        // Kejadian server: tanpa pengenal pengunjung maupun referrer.
        $event = DB::table('profile_events')->where('type', 'form')->first();
        $this->assertNull($event->visitor_hash);
        $this->assertNull($event->referrer);
    }

    public function test_dashboard_form_submits_count_rises_by_exactly_one(): void
    {
        $this->attachAnalytics(Subscription::where('entity_id', $this->entity->id)->firstOrFail()->plan);
        $owner = $this->memberOf($this->entity, 'owner');

        $count = function () use ($owner): int {
            $this->artisan('analytics:aggregate-daily')->assertExitCode(0);
            $items = $this->actingAs($owner, 'api')->getJson("/api/entities/{$this->entity->ulid}/analytics")
                ->assertOk()->json('data.breakdown.items');

            return collect($items)->firstWhere('key', 'form')['total'];
        };

        $before = $count();
        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $this->assertSame($before + 1, $count());
    }

    public function test_submission_is_recorded_even_when_the_entity_plan_has_no_analytics(): void
    {
        // Paket tes TANPA fitur analitik apa pun: pembaca (dashboard) menolak 403 + feature,
        // tetapi penulis tetap mencatat — entitas yang naik paket kemudian punya riwayatnya.
        $owner = $this->memberOf($this->entity, 'owner');

        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $this->assertSame(1, $this->formEvents());
        $this->actingAs($owner, 'api')->getJson("/api/entities/{$this->entity->ulid}/analytics")
            ->assertForbidden()->assertJsonPath('feature', 'basic_analytics');
    }

    public function test_submission_still_succeeds_when_the_analytics_writer_throws(): void
    {
        $this->mock(ProfileEventService::class)
            ->shouldReceive('recordFormSubmit')->once()->andThrow(new RuntimeException('analitik mati'));

        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form)])
            ->assertCreated();

        $this->assertSame(1, FormSubmission::count(), 'Kiriman warga harus tetap tersimpan.');
    }

    public function test_submission_still_succeeds_when_the_events_table_itself_is_unavailable(): void
    {
        // Kegagalan DATABASE sungguhan, bukan mock: di PostgreSQL error di dalam transaksi
        // meracuni transaksi itu kecuali ada savepoint. Test berjalan di dalam transaksi
        // RefreshDatabase, jadi query sesudahnya membuktikan savepoint-nya bekerja.
        DB::statement('ALTER TABLE profile_events RENAME TO profile_events_hilang');

        $this->postJson($this->submitUrl(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $this->assertSame(1, FormSubmission::count());
        $this->assertSame(1, DB::table('form_submissions')->where('form_id', $this->form->id)->count());
    }
}
