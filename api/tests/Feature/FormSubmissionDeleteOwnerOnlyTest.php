<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EntityMember;
use App\Models\FormSubmission;
use App\Models\Permission;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Keputusan user 2026-12-10 (§0.0f): hapus kiriman = hak OWNER
 * (kepemilikan), bukan izin; nol retensi otomatis. Empat subjek satu
 * endpoint; tiga dari empat memeriksa BARISNYA MASIH ADA — gate yang
 * menolak lalu menghapus adalah bug yang assert status tidak tangkap.
 */
class FormSubmissionDeleteOwnerOnlyTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private $entity;

    private $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity);
        $this->form = $this->makeForm($this->entity);
    }

    private function bulkUrl($form = null): string
    {
        $form ??= $this->form;

        return "/api/entities/{$this->entity->ulid}/forms/{$form->ulid}/submissions";
    }

    public function test_single_delete_four_subjects_one_endpoint(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        // Operator yang diberi SEMUA izin formulir yang ada — itulah yang membuat test ini bermakna.
        $operator = $this->memberOf($this->entity, 'operator', grants: [
            'entity.forms.manage', 'entity.forms.submissions.view', 'entity.members.manage',
        ]);
        $super = $this->platformUser('super_admin');
        $admin = $this->platformUser('admin');
        $foreignOwner = $this->memberOf($this->makeEntity(), 'owner');

        $target = $this->makeSubmission($this->form, 'Target');
        $url = "/api/submissions/{$target->ulid}";

        // anonim (paling awal: actingAs menempel antar-request) → 401, baris MASIH ADA
        $this->deleteJson($url)->assertUnauthorized();
        $this->assertDatabaseHas('form_submissions', ['id' => $target->id]);

        // operator yang diberi izin → 403, baris MASIH ADA
        $this->actingAs($operator, 'api')->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('form_submissions', ['id' => $target->id]);

        // admin & super admin platform → 403, baris MASIH ADA
        $this->actingAs($super, 'api')->deleteJson($url)->assertForbidden();
        $this->actingAs($admin, 'api')->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('form_submissions', ['id' => $target->id]);

        // owner entitas LAIN → 403, baris MASIH ADA
        $this->actingAs($foreignOwner, 'api')->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('form_submissions', ['id' => $target->id]);

        // owner → 204, baris HILANG (hard delete)
        $this->actingAs($owner, 'api')->deleteJson($url)->assertNoContent();
        $this->assertDatabaseMissing('form_submissions', ['id' => $target->id]);
    }

    public function test_bulk_delete_four_subjects_one_endpoint(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $operator = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.manage', 'entity.forms.submissions.view']);
        $super = $this->platformUser('super_admin');
        $foreignOwner = $this->memberOf($this->makeEntity(), 'owner');
        $rows = [$this->makeSubmission($this->form, 'A'), $this->makeSubmission($this->form, 'B')];
        $payload = ['submissions' => collect($rows)->pluck('ulid')->all()];

        foreach ([$operator, $super, $foreignOwner] as $subject) {
            $this->actingAs($subject, 'api')->deleteJson($this->bulkUrl(), $payload)->assertForbidden();
            $this->assertSame(2, FormSubmission::count(), 'Baris harus masih ada sesudah penolakan.');
        }

        $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), $payload)->assertNoContent();
        $this->assertSame(0, FormSubmission::count());
    }

    public function test_deny_of_view_permission_does_not_take_away_ownership_delete_and_grant_does_not_give_it(): void
    {
        // Bukti bahwa gerbangnya KEPEMILIKAN, bukan izin: owner yang di-deny
        // `submissions.view` tetap pemilik; operator yang di-grant tidak jadi pemilik.
        $ownerDenied = $this->memberOf($this->entity, 'owner', denies: ['entity.forms.submissions.view']);
        $operatorGranted = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view', 'entity.forms.manage']);
        $row = $this->makeSubmission($this->form);

        $this->actingAs($operatorGranted, 'api')->deleteJson("/api/submissions/{$row->ulid}")->assertForbidden();
        $this->assertDatabaseHas('form_submissions', ['id' => $row->id]);

        $this->actingAs($ownerDenied, 'api')->deleteJson("/api/submissions/{$row->ulid}")->assertNoContent();
    }

    /**
     * Gagal UTUH, bukan sebagian: daftar yang mencampur kiriman
     * formulir sendiri dan kiriman entitas lain → NOL baris terhapus.
     */
    public function test_bulk_delete_with_a_foreign_ulid_deletes_nothing_while_all_valid_list_deletes_all(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $mine = [$this->makeSubmission($this->form, 'A'), $this->makeSubmission($this->form, 'B')];

        $foreignEntity = $this->makeEntity();
        $foreignForm = $this->makeForm($foreignEntity);
        $foreign = $this->makeSubmission($foreignForm, 'Orang Lain');

        // formulir lain di entitas YANG SAMA juga "bukan milik formulir ini"
        $sibling = $this->makeSubmission($this->makeForm($this->entity, 'Saudara'), 'Saudara');

        $mixed = ['submissions' => [$mine[0]->ulid, $mine[1]->ulid, $foreign->ulid]];
        $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), $mixed)
            ->assertStatus(422)->assertJsonValidationErrors('submissions');

        $withSibling = ['submissions' => [$mine[0]->ulid, $sibling->ulid]];
        $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), $withSibling)->assertStatus(422);

        $withUnknown = ['submissions' => [$mine[0]->ulid, (string) Str::ulid()]];
        $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), $withUnknown)->assertStatus(422);

        $this->assertSame(4, FormSubmission::count(), 'Satu ULID asing = NOL baris terhapus.');
        $this->assertSame(0, AuditLog::where('action', 'form_submission.deleted')->count());

        // Pembanding: daftar yang seluruhnya sah → semuanya terhapus, yang asing utuh.
        $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), ['submissions' => [$mine[0]->ulid, $mine[1]->ulid]])
            ->assertNoContent();
        $this->assertDatabaseMissing('form_submissions', ['id' => $mine[0]->id]);
        $this->assertDatabaseMissing('form_submissions', ['id' => $mine[1]->id]);
        $this->assertDatabaseHas('form_submissions', ['id' => $foreign->id]);
        $this->assertDatabaseHas('form_submissions', ['id' => $sibling->id]);
    }

    public function test_bulk_delete_rejects_malformed_and_oversized_lists(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $row = $this->makeSubmission($this->form);

        foreach ([
            'kosong' => ['submissions' => []],
            'hilang' => [],
            'bukan array' => ['submissions' => 'x'],
            'elemen objek' => ['submissions' => [['a' => 1]]],
            'kembar' => ['submissions' => [$row->ulid, $row->ulid]],
            '101 elemen' => ['submissions' => array_map(fn () => (string) Str::ulid(), range(1, 101))],
        ] as $label => $payload) {
            $r = $this->actingAs($owner, 'api')->deleteJson($this->bulkUrl(), $payload);
            $this->assertSame(422, $r->status(), "Kasus '{$label}' harus 422, dapat {$r->status()}.");
        }

        $this->assertDatabaseHas('form_submissions', ['id' => $row->id]);
    }

    public function test_each_deleted_submission_writes_one_audit_row_with_actor_and_no_personal_data(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $rows = [
            $this->makeSubmission($this->form, 'Nama Warga Satu'),
            $this->makeSubmission($this->form, 'Nama Warga Dua'),
            $this->makeSubmission($this->form, 'Nama Warga Tiga'),
        ];

        $this->actingAs($owner, 'api')
            ->deleteJson($this->bulkUrl(), ['submissions' => collect($rows)->pluck('ulid')->all()])
            ->assertNoContent();

        $logs = AuditLog::where('action', 'form_submission.deleted')->get();
        $this->assertCount(3, $logs, 'N kiriman = N baris audit, bukan satu.');
        $this->assertSame([], $logs->whereNull('actor_id')->all(), 'Nol audit tanpa aktor.');
        $this->assertSame([$owner->id], $logs->pluck('actor_id')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(collect($rows)->pluck('id')->all(), $logs->pluck('subject_id')->all());
        $this->assertStringNotContainsString('Nama Warga', $logs->toJson(), 'Audit log bukan salinan kedua data pribadi.');

        // Penghapusan tunggal juga beraudit.
        $single = $this->makeSubmission($this->form, 'Satu Lagi');
        $this->actingAs($owner, 'api')->deleteJson("/api/submissions/{$single->ulid}")->assertNoContent();
        $this->assertSame(4, AuditLog::where('action', 'form_submission.deleted')->count());
    }

    public function test_submission_delete_permission_no_longer_exists_in_seeder_or_database(): void
    {
        $this->assertNull(Permission::where('slug', 'entity.forms.submissions.delete')->first());

        // Dan tidak bisa diberikan: izin yang tidak berefek adalah UI yang berbohong.
        $owner = $this->memberOf($this->entity, 'owner');
        $operator = $this->memberOf($this->entity, 'operator');
        $member = EntityMember::where('user_id', $operator->id)->firstOrFail();

        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$this->entity->ulid}/members/{$member->ulid}/permissions", [
                'permission' => 'entity.forms.submissions.delete', 'effect' => 'grant',
            ])->assertStatus(422);

        // Pembanding: izin yang masih ada bisa diberikan.
        $this->actingAs($owner, 'api')
            ->putJson("/api/entities/{$this->entity->ulid}/members/{$member->ulid}/permissions", [
                'permission' => 'entity.forms.submissions.view', 'effect' => 'grant',
            ])->assertOk();
    }

    public function test_seeder_rerun_does_not_resurrect_the_dropped_permission(): void
    {
        (new PermissionSeeder)->run();

        $this->assertNull(Permission::where('slug', 'entity.forms.submissions.delete')->first());
    }

    /**
     * Nol retensi otomatis — dari `schedule:list` dan dari berkas
     * jadwalnya, bukan dari ingatan.
     */
    public function test_no_scheduled_task_touches_form_submissions(): void
    {
        Artisan::call('schedule:list');
        $listed = Artisan::output();

        $this->assertStringContainsString('subscriptions:expire', $listed, 'schedule:list tidak terbaca — test ini tidak bermakna.');
        $this->assertStringNotContainsString('form', strtolower($listed));
        $this->assertStringNotContainsString('submission', strtolower($listed));

        $console = (string) file_get_contents(base_path('routes/console.php'));
        $this->assertStringNotContainsString('form_submissions', $console);
        $this->assertStringNotContainsString('FormSubmission', $console);

        // Dan tidak ada command/job di app/ yang mereferensikan tabelnya.
        foreach (['Console', 'Jobs'] as $dir) {
            $path = app_path($dir);
            if (! is_dir($path)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $this->assertStringNotContainsString('FormSubmission', file_get_contents($file->getPathname()), $file->getPathname());
                    $this->assertStringNotContainsString('form_submissions', file_get_contents($file->getPathname()), $file->getPathname());
                }
            }
        }
    }

    public function test_deleting_the_entity_form_does_not_wipe_submissions_behind_the_owners_back(): void
    {
        // Pasangan test_database_itself_refuses...: jalur hapus formulir tidak
        // pernah jadi jalur hapus kiriman. Operator ber-forms.manage vs owner.
        $operator = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.manage']);
        $this->makeSubmission($this->form);

        $this->actingAs($operator, 'api')
            ->deleteJson("/api/entities/{$this->entity->ulid}/forms/{$this->form->ulid}")
            ->assertStatus(422);

        $this->assertSame(1, FormSubmission::count());
    }
}
