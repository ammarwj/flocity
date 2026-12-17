<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EntityForm;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Perancang formulir (Phase 4 Tahap 5). Dua sumbu gerbang dibandingkan:
 * wewenang (`entity.forms.manage`, per-anggota) dan paket
 * (`custom_forms`, `form_fields_max`, dari `plan_features`).
 */
class FormBuilderTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    public function test_owner_can_create_form_but_operator_without_permission_cannot(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $operator = $this->memberOf($entity, 'operator');

        $this->actingAs($operator, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Ditolak'])
            ->assertForbidden()
            ->assertJsonMissingPath('feature');

        $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Pemesanan Meja'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'pemesanan-meja');

        $this->assertSame(1, EntityForm::count());
    }

    public function test_post_response_reports_the_same_is_active_as_a_later_get(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');

        $created = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Tanpa Is Active'])
            ->assertCreated();

        $this->assertTrue($created->json('data.is_active'), 'POST tidak boleh membalas null/absen');

        $listed = collect($this->actingAs($owner, 'api')
            ->getJson("/api/entities/{$entity->ulid}/forms")
            ->assertOk()->json('data'))->firstWhere('id', $created->json('data.id'));

        $this->assertNotNull($listed);
        $this->assertSame($listed['is_active'], $created->json('data.is_active'));

        // Pembanding: nilai eksplisit false juga setia.
        $off = $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Nonaktif', 'is_active' => false])
            ->assertCreated();
        $this->assertFalse($off->json('data.is_active'));
    }

    /**
     * Dua operator ber-role IDENTIK, satu diberi `entity.forms.manage`.
     */
    public function test_operator_granted_forms_manage_differs_from_identical_operator_without_it(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $granted = $this->memberOf($entity, 'operator', grants: ['entity.forms.manage']);
        $plain = $this->memberOf($entity, 'operator');
        $denied = $this->memberOf($entity, 'owner', denies: ['entity.forms.manage']);

        $this->actingAs($plain, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'A'])->assertForbidden();
        $this->actingAs($denied, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'B'])->assertForbidden();
        $this->actingAs($granted, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'C'])->assertCreated();
    }

    public function test_platform_super_admin_cannot_design_forms_of_a_foreign_entity(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $super = $this->platformUser('super_admin');

        $this->actingAs($super, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Disisipkan'])
            ->assertForbidden();
        $this->actingAs($owner, 'api')
            ->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Sah'])
            ->assertCreated();

        $this->assertDatabaseMissing('entity_forms', ['name' => 'Disisipkan']);
    }

    public function test_account_cannot_touch_forms_of_an_entity_it_does_not_belong_to(): void
    {
        $mine = $this->makeEntity();
        $other = $this->makeEntity();
        $this->givePlan($mine);
        $this->givePlan($other);
        $me = $this->memberOf($mine, 'owner');
        $this->memberOf($other, 'owner');
        $foreignForm = $this->makeForm($other);

        $this->actingAs($me, 'api')->getJson("/api/entities/{$other->ulid}/forms")->assertForbidden();
        $this->actingAs($me, 'api')->postJson("/api/entities/{$other->ulid}/forms", ['name' => 'X'])->assertForbidden();
        $this->actingAs($me, 'api')
            ->putJson("/api/entities/{$other->ulid}/forms/{$foreignForm->ulid}", ['name' => 'Dibajak'])
            ->assertForbidden();

        // Pembanding: entitas sendiri → 200.
        $this->actingAs($me, 'api')->getJson("/api/entities/{$mine->ulid}/forms")->assertOk();
        $this->assertSame($foreignForm->name, $foreignForm->fresh()->name);
    }

    /**
     * Form entitas lain yang ULID-nya ditempel di path entitas SENDIRI:
     * 404, bukan 200 — satu akun dengan dua entitas lolos Policy di
     * keduanya, jadi hanya penyaring `entity_id` yang menolak.
     */
    public function test_form_ulid_of_another_entity_is_404_under_own_entity_path(): void
    {
        $a = $this->makeEntity();
        $owner = $this->memberOf($a, 'owner');
        $b = $this->makeEntity(creator: $owner);
        EntityMember::create([
            'entity_id' => $b->id, 'user_id' => $owner->id,
            'entity_role_id' => EntityRole::where('slug', 'owner')->value('id'),
            'accepted_at' => now(),
        ]);
        $this->givePlan($a);
        $this->givePlan($b);
        $formB = $this->makeForm($b);

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$a->ulid}/forms/{$formB->ulid}", ['name' => 'Lewat Path Salah'])
            ->assertNotFound();
        $this->assertSame($formB->name, $formB->fresh()->name);

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$b->ulid}/forms/{$formB->ulid}", ['name' => 'Sah'])
            ->assertOk();
    }

    public function test_form_count_is_limited_by_custom_forms_feature_not_plan_name(): void
    {
        $limited = $this->makeEntity();
        $roomy = $this->makeEntity();
        $none = $this->makeEntity();
        $this->givePlan($limited, customForms: 1);
        $this->givePlan($roomy, customForms: 3);
        $this->givePlan($none, customForms: 0);

        foreach ([$limited, $roomy, $none] as $e) {
            $this->memberOf($e, 'owner');
        }

        $ownerOf = fn ($e) => User::whereHas('entityMembers', fn ($q) => $q->where('entity_id', $e->id))->first();

        $this->actingAs($ownerOf($limited), 'api')->postJson("/api/entities/{$limited->ulid}/forms", ['name' => 'Satu'])->assertCreated();
        $this->actingAs($ownerOf($limited), 'api')->postJson("/api/entities/{$limited->ulid}/forms", ['name' => 'Dua'])
            ->assertForbidden()->assertJsonPath('feature', 'custom_forms')->assertJsonPath('limit', 1);

        $this->actingAs($ownerOf($roomy), 'api')->postJson("/api/entities/{$roomy->ulid}/forms", ['name' => 'Satu'])->assertCreated();
        $this->actingAs($ownerOf($roomy), 'api')->postJson("/api/entities/{$roomy->ulid}/forms", ['name' => 'Dua'])->assertCreated();

        $this->actingAs($ownerOf($none), 'api')->postJson("/api/entities/{$none->ulid}/forms", ['name' => 'Nol'])
            ->assertForbidden()->assertJsonPath('feature', 'custom_forms')->assertJsonPath('limit', 0)
            ->assertJsonPath('message', 'Paket Anda tidak mencakup formulir kustom. Tingkatkan paket untuk mengaktifkannya.');
    }

    public function test_sync_fields_replaces_layout_in_one_call_and_keeps_ids_stable(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $form = $this->makeForm($entity);
        $nameField = $this->fieldOf($form, 'name');

        $response = $this->actingAs($owner, 'api')->putJson(
            "/api/entities/{$entity->ulid}/forms/{$form->ulid}/fields",
            ['fields' => [
                ['type' => 'radio', 'label' => 'Pilih satu', 'options' => ['A', 'B']],
                ['id' => $nameField->ulid, 'type' => 'name', 'label' => 'Nama panjang', 'is_required' => true],
            ]]
        )->assertOk();

        $response->assertJsonCount(2, 'data.fields');
        $this->assertSame(2, $form->fields()->count());
        $this->assertSame('Nama panjang', $nameField->fresh()->label);   // id lama dipertahankan
        $this->assertSame(1, $nameField->fresh()->sort_order);           // urutan mengikuti payload
        $this->assertDatabaseMissing('form_fields', ['label' => 'Email']); // yang tidak disebut dibuang
        $this->assertSame(1, AuditLog::where('action', 'entity_form.fields_updated')->count());
    }

    public function test_field_type_is_a_closed_list_and_file_is_rejected_with_422(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $form = $this->makeForm($entity);
        $url = "/api/entities/{$entity->ulid}/forms/{$form->ulid}/fields";

        // 'file' (§0.0a), tipe karangan, dan tipe sah — satu endpoint.
        $this->actingAs($owner, 'api')->putJson($url, ['fields' => [['type' => 'file', 'label' => 'KTP']]])
            ->assertStatus(422)->assertJsonValidationErrors(['fields.0.type']);
        $this->actingAs($owner, 'api')->putJson($url, ['fields' => [['type' => 'script', 'label' => 'X']]])
            ->assertStatus(422)->assertJsonValidationErrors(['fields.0.type']);
        $this->actingAs($owner, 'api')->putJson($url, ['fields' => [['type' => 'text', 'label' => 'Alamat']]])
            ->assertOk();

        $this->assertDatabaseMissing('form_fields', ['type' => 'file']);
    }

    public function test_database_check_constraint_also_rejects_file_type(): void
    {
        $form = $this->makeForm($this->makeEntity());

        $this->expectException(QueryException::class);
        DB::table('form_fields')->insert([
            'ulid' => (string) Str::ulid(), 'form_id' => $form->id,
            'type' => 'file', 'label' => 'KTP', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_options_shape_is_validated_not_accepted_as_is(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $form = $this->makeForm($entity);
        $url = "/api/entities/{$entity->ulid}/forms/{$form->ulid}/fields";

        $bad = [
            'radio tanpa pilihan' => [['type' => 'radio', 'label' => 'R']],
            'satu pilihan saja' => [['type' => 'radio', 'label' => 'R', 'options' => ['A']]],
            '21 pilihan' => [['type' => 'radio', 'label' => 'R', 'options' => array_map(fn ($i) => "P{$i}", range(1, 21))]],
            'pilihan 101 karakter' => [['type' => 'radio', 'label' => 'R', 'options' => ['A', str_repeat('x', 101)]]],
            'pilihan bukan string' => [['type' => 'radio', 'label' => 'R', 'options' => ['A', ['x' => 1]]]],
            'pilihan kembar' => [['type' => 'radio', 'label' => 'R', 'options' => ['A', 'A']]],
            'options di tipe teks' => [['type' => 'text', 'label' => 'T', 'options' => ['A', 'B']]],
            'kunci tak dikenal' => [['type' => 'text', 'label' => 'T', 'is_admin' => true]],
            'label 151 karakter' => [['type' => 'text', 'label' => str_repeat('x', 151)]],
            'NUL byte di label' => [['type' => 'text', 'label' => "Na\0ma"]],
        ];

        foreach ($bad as $case => $fields) {
            $r = $this->actingAs($owner, 'api')->putJson($url, ['fields' => $fields]);
            $this->assertSame(422, $r->status(), "Kasus '{$case}' harus 422, dapat {$r->status()}.");
        }

        $this->assertSame(3, $form->fields()->count(), 'Tidak satu pun payload buruk boleh mengubah susunan.');

        // Pembanding: bentuk yang sah.
        $this->actingAs($owner, 'api')->putJson($url, ['fields' => [
            ['type' => 'checkbox', 'label' => 'Hari', 'options' => ['Senin', 'Selasa']],
        ]])->assertOk();
    }

    public function test_field_count_is_limited_by_form_fields_max(): void
    {
        $small = $this->makeEntity();
        $big = $this->makeEntity();
        $this->givePlan($small, fieldsMax: 2);
        $this->givePlan($big, fieldsMax: 5);
        $smallOwner = $this->memberOf($small, 'owner');
        $bigOwner = $this->memberOf($big, 'owner');
        $smallForm = $this->makeForm($small);
        $bigForm = $this->makeForm($big);

        $three = ['fields' => [
            ['type' => 'text', 'label' => 'a'], ['type' => 'text', 'label' => 'b'], ['type' => 'text', 'label' => 'c'],
        ]];

        $this->actingAs($smallOwner, 'api')->putJson("/api/entities/{$small->ulid}/forms/{$smallForm->ulid}/fields", $three)
            ->assertForbidden()->assertJsonPath('feature', 'form_fields_max')->assertJsonPath('limit', 2);
        $this->actingAs($bigOwner, 'api')->putJson("/api/entities/{$big->ulid}/forms/{$bigForm->ulid}/fields", $three)
            ->assertOk();

        $this->assertSame(3, $smallForm->fields()->count(), 'Penolakan paket tidak boleh mengubah susunan lama.');
    }

    public function test_field_ulid_of_another_form_cannot_be_adopted(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $formA = $this->makeForm($entity, 'A');
        $formB = $this->makeForm($entity, 'B');
        $foreign = $this->fieldOf($formB, 'name');

        $this->actingAs($owner, 'api')->putJson(
            "/api/entities/{$entity->ulid}/forms/{$formA->ulid}/fields",
            ['fields' => [['id' => $foreign->ulid, 'type' => 'name', 'label' => 'Dicuri']]]
        )->assertStatus(422);

        $this->assertNotSame('Dicuri', $foreign->fresh()->label);
    }

    /**
     * Menghapus FORMULIR tidak boleh menjadi jalur hapus kiriman kedua
     * yang melewati gerbang owner (wewenang `forms.manage` bisa dipegang
     * operator). Dua subjek: formulir tanpa kiriman bisa dihapus,
     * formulir BER-kiriman tidak — dan kirimannya utuh.
     */
    public function test_deleting_a_form_with_submissions_is_refused_and_keeps_submissions(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $operator = $this->memberOf($entity, 'operator', grants: ['entity.forms.manage']);
        $empty = $this->makeForm($entity, 'Kosong');
        $used = $this->makeForm($entity, 'Terpakai');
        $this->makeSubmission($used);

        $this->actingAs($operator, 'api')->deleteJson("/api/entities/{$entity->ulid}/forms/{$used->ulid}")
            ->assertStatus(422)->assertJsonValidationErrors(['form']);
        $this->assertDatabaseHas('entity_forms', ['id' => $used->id]);
        $this->assertSame(1, FormSubmission::count());

        $this->actingAs($operator, 'api')->deleteJson("/api/entities/{$entity->ulid}/forms/{$empty->ulid}")
            ->assertNoContent();
        $this->assertDatabaseMissing('entity_forms', ['id' => $empty->id]);
    }

    public function test_database_itself_refuses_to_delete_a_form_that_has_submissions(): void
    {
        $form = $this->makeForm($this->makeEntity());
        $this->makeSubmission($form);

        $this->expectException(QueryException::class);
        DB::table('entity_forms')->where('id', $form->id)->delete();
    }

    public function test_form_changes_write_audit_log_with_actor(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');

        $created = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Audit'])->assertCreated();
        $ulid = $created->json('data.id');
        $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/forms/{$ulid}", ['name' => 'Audit 2'])->assertOk();
        $this->actingAs($owner, 'api')->deleteJson("/api/entities/{$entity->ulid}/forms/{$ulid}")->assertNoContent();

        foreach (['entity_form.created', 'entity_form.updated', 'entity_form.deleted'] as $action) {
            $log = AuditLog::where('action', $action)->first();
            $this->assertNotNull($log, "Audit {$action} hilang.");
            $this->assertSame($owner->id, $log->actor_id, "Audit {$action} tanpa aktor.");
        }
    }

    public function test_slug_is_created_once_and_does_not_change_when_name_changes(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');

        $created = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Kontak Kami', 'slug' => 'dipaksa'])->assertCreated();
        $ulid = $created->json('data.id');

        $this->actingAs($owner, 'api')->putJson("/api/entities/{$entity->ulid}/forms/{$ulid}", ['name' => 'Nama Baru', 'slug' => 'dipaksa'])->assertOk()
            ->assertJsonPath('data.slug', 'kontak-kami');
    }

    public function test_text_columns_have_length_limits(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $owner = $this->memberOf($entity, 'owner');
        $url = "/api/entities/{$entity->ulid}/forms";

        $this->actingAs($owner, 'api')->postJson($url, ['name' => str_repeat('x', 121)])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($owner, 'api')->postJson($url, ['name' => 'Ok', 'description' => str_repeat('x', 1001)])->assertStatus(422)->assertJsonValidationErrors('description');
        $this->actingAs($owner, 'api')->postJson($url, ['name' => 'Ok', 'success_message' => str_repeat('x', 501)])->assertStatus(422)->assertJsonValidationErrors('success_message');
        $this->actingAs($owner, 'api')->postJson($url, ['name' => "O\0k"])->assertStatus(422);
        $this->actingAs($owner, 'api')->postJson($url, ['name' => 'Ok', 'description' => str_repeat('x', 1000)])->assertCreated();
    }

    public function test_dashboard_resource_hides_submission_count_from_members_without_view_permission(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity);
        $viewer = $this->memberOf($entity, 'operator', grants: ['entity.forms.submissions.view']);
        $blind = $this->memberOf($entity, 'operator');
        $form = $this->makeForm($entity);
        $this->makeSubmission($form);

        $asViewer = $this->actingAs($viewer, 'api')->getJson("/api/entities/{$entity->ulid}/forms")->assertOk();
        $asBlind = $this->actingAs($blind, 'api')->getJson("/api/entities/{$entity->ulid}/forms")->assertOk();

        $this->assertSame(1, $asViewer->json('data.0.submissions_count'));
        $this->assertTrue($asViewer->json('data.0.can_view_submissions'));
        $this->assertNull($asBlind->json('data.0.submissions_count'));
        $this->assertFalse($asBlind->json('data.0.can_view_submissions'));
        $this->assertFalse($asViewer->json('data.0.can_delete_submissions'), 'Operator tidak pernah boleh menghapus kiriman.');
    }

    public function test_entity_resource_exposes_form_flags_per_member(): void
    {
        $entity = $this->makeEntity();
        $this->givePlan($entity, customForms: 3, fieldsMax: 7);
        $owner = $this->memberOf($entity, 'owner');
        $operator = $this->memberOf($entity, 'operator');

        $asOwner = $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}")->assertOk();
        $asOperator = $this->actingAs($operator, 'api')->getJson("/api/entities/{$entity->ulid}")->assertOk();
        // Operator yang diberi SEMUA izin formulir yang ada: pembanding yang
        // membedakan gerbang kepemilikan dari gerbang izin pada flag hapus.
        $powerOperator = $this->memberOf($entity, 'operator', grants: ['entity.forms.manage', 'entity.forms.submissions.view']);
        $asPower = $this->actingAs($powerOperator, 'api')->getJson("/api/entities/{$entity->ulid}")->assertOk();
        $this->assertTrue($asPower->json('data.can_manage_forms'));
        $this->assertTrue($asPower->json('data.can_view_form_submissions'));
        $this->assertFalse($asPower->json('data.can_delete_form_submissions'), 'Hapus kiriman = hak owner, bukan izin.');

        $this->assertTrue($asOwner->json('data.can_manage_forms'));
        $this->assertTrue($asOwner->json('data.can_view_form_submissions'));
        $this->assertTrue($asOwner->json('data.can_delete_form_submissions'));
        $this->assertSame(3, $asOwner->json('data.forms_limit'));
        $this->assertSame(7, $asOwner->json('data.form_fields_limit'));
        $this->assertSame(0, $asOwner->json('data.forms_used'));

        $this->assertFalse($asOperator->json('data.can_manage_forms'));
        $this->assertFalse($asOperator->json('data.can_view_form_submissions'));
        $this->assertFalse($asOperator->json('data.can_delete_form_submissions'));
    }
}
