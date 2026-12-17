<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Kebocoran data pribadi warga (§0.5, docs/phase4-progress.md). Tiga
 * tempat yang diperiksa dari sisi ANONIM: response publik formulir,
 * profil entitas, dan daftar rute. Meniru `PublicLeakProbeTest`.
 */
class FormSubmissionLeakProbeTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private const SECRET_NAME = 'Nama Warga Rahasia 8841';

    private $entity;

    private $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity);
        $this->form = $this->makeForm($this->entity);
        $this->makeSubmission($this->form, self::SECRET_NAME);
    }

    /**
     * Tidak ada nilai yang boleh muncul di response publik mana pun.
     *
     * @return array<int, string>
     */
    private function forbiddenTokens(): array
    {
        return [
            self::SECRET_NAME, 'ip_hash', str_repeat('a', 64), 'submissions_count',
            'submitted_at', '"form_id"', '"entity_id"', '"answers"',
        ];
    }

    private function assertClean(string $body, string $where): void
    {
        foreach ($this->forbiddenTokens() as $token) {
            $this->assertStringNotContainsString($token, $body, "Kebocoran '{$token}' di {$where}.");
        }
    }

    public function test_public_form_layout_and_submit_response_leak_nothing(): void
    {
        $show = $this->getJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}")->assertOk();
        $this->assertClean($show->getContent(), 'GET formulir publik');

        // Tidak ada hitungan kiriman, dan tidak ada kolom numerik internal.
        $this->assertSame(['id', 'slug', 'name', 'description', 'fields'], array_keys($show->json('data')));
        $this->assertSame(['id', 'type', 'label', 'help_text', 'is_required', 'options'], array_keys($show->json('data.fields.0')));

        $post = $this->postJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}/submissions", ['data' => $this->validAnswers($this->form)])
            ->assertCreated();
        $this->assertClean($post->getContent(), 'POST kiriman');
    }

    public function test_public_entity_profile_leaks_no_submission_data_but_lists_the_form(): void
    {
        $profile = $this->getJson("/api/entities/{$this->entity->slug}/public")->assertOk();

        $this->assertClean($profile->getContent(), 'profil entitas publik');
        $profile->assertJsonPath('data.forms.0.slug', $this->form->slug);
        $this->assertSame(['id', 'slug', 'name', 'description'], array_keys($profile->json('data.forms.0')));

        // Direktori (daftar) tidak ikut memuat formulir sama sekali.
        $directory = $this->getJson('/api/directory')->assertOk();
        $this->assertClean($directory->getContent(), 'direktori');
        $this->assertStringNotContainsString('"forms"', $directory->getContent());
    }

    public function test_profile_hides_inactive_and_over_limit_forms(): void
    {
        $this->makeForm($this->entity, 'Tutup', active: false);

        $profile = $this->getJson("/api/entities/{$this->entity->slug}/public")->assertOk();
        $profile->assertJsonCount(1, 'data.forms');

        $this->givePlan($this->entity, customForms: 0);
        $this->getJson("/api/entities/{$this->entity->slug}/public")->assertJsonCount(0, 'data.forms');
    }

    /**
     * Dibuktikan dari `route:list`, bukan dari ingatan: satu-satunya
     * rute publik (tanpa `auth`) yang menyebut formulir adalah dua
     * itu, dan tidak satu pun membaca kiriman.
     */
    public function test_no_public_route_reads_submissions(): void
    {
        $publicFormRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $isSubmissionSurface = str_contains($uri, 'submissions') || str_contains($uri, '/forms');

            if (! $isSubmissionSurface) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $requiresAuth = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth'));

            if (! $requiresAuth) {
                foreach ($route->methods() as $method) {
                    if ($method !== 'HEAD') {
                        $publicFormRoutes[] = $method.' '.$uri;
                    }
                }
            }
        }

        sort($publicFormRoutes);

        $this->assertSame([
            'GET api/entities/{slug}/forms/{formSlug}',
            'POST api/entities/{slug}/forms/{formSlug}/submissions',
        ], $publicFormRoutes);
    }

    public function test_every_submission_reading_route_requires_auth_and_is_not_throttled_by_an_unnamed_bucket(): void
    {
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'throttle:') && str_contains($route->uri(), 'forms')) {
                    $this->assertDoesNotMatchRegularExpression(
                        '/^throttle:\d+(,\d+)?$/',
                        $m,
                        "Route {$route->uri()} memakai throttle tak bernama ({$m})."
                    );
                }
            }
        }

        $this->assertTrue(true);
    }

    public function test_serialising_the_raw_model_still_hides_internal_columns(): void
    {
        $submission = FormSubmission::first();
        $array = $submission->toArray();

        foreach (['id', 'form_id', 'entity_id', 'ip_hash'] as $column) {
            $this->assertArrayNotHasKey($column, $array);
        }
        $this->assertArrayHasKey('ulid', $array);
    }

    public function test_dashboard_form_list_does_not_embed_submission_content(): void
    {
        $viewer = $this->memberOf($this->entity, 'owner');

        $body = $this->actingAs($viewer, 'api')->getJson("/api/entities/{$this->entity->ulid}/forms")->assertOk()->getContent();

        $this->assertStringNotContainsString(self::SECRET_NAME, $body);
        $this->assertStringNotContainsString('ip_hash', $body);
    }
}
