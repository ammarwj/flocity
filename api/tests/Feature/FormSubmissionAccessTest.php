<?php

namespace Tests\Feature;

use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Acceptance criteria Phase 4: "Data formulir hanya untuk pengelola
 * berizin di entitas itu". Empat subjek, satu endpoint — dan setiap
 * subjek memeriksa BADAN response, bukan hanya status: 403 yang
 * membawa data pribadi di badannya tetap kebocoran.
 */
class FormSubmissionAccessTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private $entity;

    private $form;

    private $submission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity);
        $this->form = $this->makeForm($this->entity);
        $this->submission = $this->makeSubmission($this->form, 'Rahasia Warga Unik');
    }

    private function listUrl(): string
    {
        return "/api/entities/{$this->entity->ulid}/forms/{$this->form->ulid}/submissions";
    }

    private function showUrl(): string
    {
        return "/api/submissions/{$this->submission->ulid}";
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function endpoints(): array
    {
        return [
            'daftar kiriman' => ['listUrl'],
            'detail kiriman' => ['showUrl'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_four_subjects_one_endpoint(string $urlMethod): void
    {
        $url = $this->{$urlMethod}();

        $viewer = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);
        $blind = $this->memberOf($this->entity, 'operator');
        $foreignOwner = $this->memberOf($this->makeEntity(), 'owner');

        // 1. anonim → 401
        $this->getJson($url)->assertUnauthorized();

        // 2. anggota TANPA izin → 403, badan tanpa data
        $denied = $this->actingAs($blind, 'api')->getJson($url);
        $denied->assertForbidden();
        $this->assertStringNotContainsString('Rahasia Warga Unik', $denied->getContent());

        // 3. anggota DENGAN izin, role identik dengan nomor 2 → 200
        $ok = $this->actingAs($viewer, 'api')->getJson($url)->assertOk();

        // 4. anggota ENTITAS LAIN → 403, badan tanpa data
        $foreign = $this->actingAs($foreignOwner, 'api')->getJson($url);
        $foreign->assertForbidden();
        $this->assertStringNotContainsString('Rahasia Warga Unik', $foreign->getContent());

        $this->assertNotSame($denied->status(), $ok->status());
    }

    public function test_deny_override_blocks_read_even_though_owner_role_allows(): void
    {
        $allowed = $this->memberOf($this->entity, 'owner');
        $denied = $this->memberOf($this->entity, 'owner', denies: ['entity.forms.submissions.view']);

        $this->actingAs($allowed, 'api')->getJson($this->showUrl())->assertOk();
        $this->actingAs($denied, 'api')->getJson($this->showUrl())->assertForbidden();
        $this->actingAs($denied, 'api')->getJson($this->listUrl())->assertForbidden();
    }

    /**
     * Pembanding yang paling mudah terlupa dan paling mahal kalau
     * salah: super admin platform membuka kiriman entitas orang lain.
     */
    public function test_platform_super_admin_and_admin_are_forbidden_while_member_is_ok(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $super = $this->platformUser('super_admin');
        $admin = $this->platformUser('admin');

        foreach ([$this->listUrl(), $this->showUrl()] as $url) {
            $asSuper = $this->actingAs($super, 'api')->getJson($url);
            $asAdmin = $this->actingAs($admin, 'api')->getJson($url);

            $asSuper->assertForbidden();
            $asAdmin->assertForbidden();
            $this->assertStringNotContainsString('Rahasia Warga Unik', $asSuper->getContent());

            $this->actingAs($owner, 'api')->getJson($url)->assertOk();
        }
    }

    public function test_pending_invitation_cannot_read_submissions(): void
    {
        $invitee = User::factory()->create();
        EntityMember::create([
            'entity_id' => $this->entity->id, 'user_id' => $invitee->id,
            'entity_role_id' => EntityRole::where('slug', 'owner')->value('id'),
            'accepted_at' => null,
        ]);

        $this->actingAs($invitee, 'api')->getJson($this->showUrl())->assertForbidden();
        $this->actingAs($invitee, 'api')->getJson($this->listUrl())->assertForbidden();
    }

    public function test_guessing_submission_ulids_never_yields_data(): void
    {
        $foreignOwner = $this->memberOf($this->makeEntity(), 'owner');
        $next = (string) Str::ulid();

        // ULID tak dikenal → 404; ULID yang ADA tapi milik entitas lain → 403. Tidak ada 200.
        $this->actingAs($foreignOwner, 'api')->getJson("/api/submissions/{$next}")->assertNotFound();
        $this->actingAs($foreignOwner, 'api')->getJson($this->showUrl())->assertForbidden();
    }

    public function test_list_is_scoped_to_the_form_in_the_path_and_carries_no_answers(): void
    {
        $viewer = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);
        $otherForm = $this->makeForm($this->entity, 'Lain');
        $this->makeSubmission($otherForm, 'Milik Formulir Lain');

        $response = $this->actingAs($viewer, 'api')->getJson($this->listUrl())->assertOk();

        $response->assertJsonCount(1, 'data');
        $this->assertSame($this->submission->ulid, $response->json('data.0.id'));
        $this->assertStringNotContainsString('Rahasia Warga Unik', $response->getContent(), 'Daftar tidak membawa isi kiriman.');
        $this->assertStringNotContainsString('Milik Formulir Lain', $response->getContent());
        $this->assertSame(['id', 'submitted_at'], array_keys($response->json('data.0')));
    }

    /**
     * Regresi kebocoran: `::collection()` mengirim kunci koleksi sebagai
     * argumen constructor kedua, sehingga baris indeks 1 ke atas dulu
     * mendapat bentuk detail. Test satu baris tidak pernah menangkapnya —
     * karena itu SETIAP baris diperiksa, dan pembandingnya detail.
     */
    public function test_every_row_of_a_multi_row_list_is_lean_while_detail_carries_answers(): void
    {
        $viewer = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);
        $this->makeSubmission($this->form, 'Warga Kedua Rahasia');
        $this->makeSubmission($this->form, 'Warga Ketiga Rahasia');

        $response = $this->actingAs($viewer, 'api')->getJson($this->listUrl())->assertOk();

        $response->assertJsonCount(3, 'data');
        foreach ($response->json('data') as $i => $row) {
            $this->assertSame(['id', 'submitted_at'], array_keys($row), "baris indeks {$i} bocor");
        }
        foreach (['Rahasia Warga Unik', 'Warga Kedua Rahasia', 'Warga Ketiga Rahasia', '"answers"', '"can_delete"', '"form"'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent());
        }

        // Pembanding: detail kiriman yang sama MEMANG membawa isi.
        $detail = $this->actingAs($viewer, 'api')->getJson($this->showUrl())->assertOk();
        $this->assertArrayHasKey('answers', $detail->json('data'));
        $this->assertArrayHasKey('can_delete', $detail->json('data'));
        $this->assertArrayHasKey('form', $detail->json('data'));
    }

    public function test_form_ulid_of_another_entity_in_path_is_404_for_the_list(): void
    {
        $foreignEntity = $this->makeEntity();
        $this->givePlan($foreignEntity);
        $foreignForm = $this->makeForm($foreignEntity);
        $owner = $this->memberOf($this->entity, 'owner');

        $this->actingAs($owner, 'api')
            ->getJson("/api/entities/{$this->entity->ulid}/forms/{$foreignForm->ulid}/submissions")
            ->assertNotFound();
    }

    public function test_detail_shows_answers_with_label_snapshot_and_never_internal_columns(): void
    {
        $viewer = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);

        $response = $this->actingAs($viewer, 'api')->getJson($this->showUrl())->assertOk();

        $response->assertJsonPath('data.answers.0.label', 'Nama lengkap');
        $response->assertJsonPath('data.answers.0.value', 'Rahasia Warga Unik');
        $response->assertJsonPath('data.can_delete', false);

        $body = $response->getContent();
        foreach (['ip_hash', str_repeat('a', 64), '"form_id"', '"entity_id"'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body);
        }
    }

    public function test_downgrade_keeps_old_submissions_readable_and_count_intact(): void
    {
        $viewer = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);
        $this->makeSubmission($this->form, 'Kedua');

        $this->givePlan($this->entity, customForms: 0);

        $this->actingAs($viewer, 'api')->getJson($this->listUrl())->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($viewer, 'api')->getJson($this->showUrl())->assertOk();
        $this->assertSame(2, FormSubmission::count());
    }
}
