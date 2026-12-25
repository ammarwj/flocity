<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FormSubmission;
use App\Models\Subscription;
use App\Support\DisplayTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Ekspor CSV kiriman formulir (keputusan user 2026-12-17): hak OWNER
 * seperti hapus, audit beraktor + jumlah baris, limiter bernama, batas
 * baris eksplisit, nol kolom internal. Tiap penolakan memeriksa bahwa
 * TIDAK ADA baris audit ekspor — gerbang yang menolak lalu tetap
 * mengirim berkas atau mencatat tidak tertangkap assert status saja.
 */
class FormSubmissionExportTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private $entity;

    private $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        RateLimiter::clear('forms-export');

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity);
        $this->form = $this->makeForm($this->entity);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url($form = null, string $query = ''): string
    {
        $form ??= $this->form;

        return "/api/entities/{$this->entity->ulid}/forms/{$form->ulid}/submissions/export".$query;
    }

    private function exportAudits(): int
    {
        return AuditLog::where('action', 'form_submission.exported')->count();
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private function parse(string $csv): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM UTF-8 hilang.');

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($csv, 3));
        rewind($handle);
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function submit($form, array $answers, ?Carbon $at = null): FormSubmission
    {
        $data = [];
        foreach ($answers as $type => $value) {
            $field = $form->fields->firstWhere('type', $type);
            $data[$field->ulid] = ['label' => $field->label, 'type' => $type, 'value' => $value];
        }

        $s = new FormSubmission;
        $s->forceFill([
            'form_id' => $form->id,
            'entity_id' => $form->entity_id,
            'data' => $data,
            'ip_hash' => 'IPHASHRAHASIA'.str_repeat('a', 51),
            'submitted_at' => $at ?? now(),
        ])->save();

        return $s;
    }

    public function test_four_subjects_one_endpoint_only_owner_gets_the_file(): void
    {
        $this->submit($this->form, ['name' => 'Warga Satu']);

        $owner = $this->memberOf($this->entity, 'owner');
        // Operator dengan SEMUA izin formulir — inti test: gerbangnya kepemilikan, bukan izin.
        $operator = $this->memberOf($this->entity, 'operator', grants: [
            'entity.forms.manage', 'entity.forms.submissions.view', 'entity.members.manage',
        ]);
        $super = $this->platformUser('super_admin');
        $admin = $this->platformUser('admin');
        $foreignOwner = $this->memberOf($this->makeEntity(), 'owner');

        $this->getJson($this->url())->assertUnauthorized();

        foreach ([$operator, $super, $admin, $foreignOwner] as $subject) {
            $this->actingAs($subject, 'api')->getJson($this->url())->assertForbidden();
            $this->assertSame(0, $this->exportAudits(), 'Penolakan tidak boleh meninggalkan audit ekspor.');
        }

        $response = $this->actingAs($owner, 'api')->get($this->url())->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(1, $this->exportAudits());
    }

    public function test_owner_who_is_denied_view_permission_can_still_export_because_the_gate_is_ownership(): void
    {
        $ownerDenied = $this->memberOf($this->entity, 'owner', denies: ['entity.forms.submissions.view']);
        $this->submit($this->form, ['name' => 'A']);

        $this->actingAs($ownerDenied, 'api')->get($this->url())->assertOk();
    }

    public function test_file_contains_answers_and_no_internal_columns(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $row = $this->submit($this->form, ['name' => 'Siti Aminah', 'email' => 'siti@example.test', 'textarea' => "Baris satu\nBaris dua"]);

        $csv = $this->actingAs($owner, 'api')->get($this->url())->assertOk()->streamedContent();
        $rows = $this->parse($csv);

        $this->assertSame(['Dikirim pada (WIB)', 'Nama lengkap', 'Email', 'Pesan'], $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame(['Siti Aminah', 'siti@example.test', "Baris satu\nBaris dua"], array_slice($rows[1], 1));

        // Data internal tidak ikut sama sekali.
        $this->assertStringNotContainsString('IPHASHRAHASIA', $csv);
        $this->assertStringNotContainsString($row->ulid, $csv);
        $this->assertStringNotContainsString($this->form->ulid, $csv);
        $this->assertStringNotContainsString('ip_hash', $csv);
    }

    public function test_cells_starting_with_formula_characters_are_neutralised(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $this->submit($this->form, ['name' => '=HYPERLINK("http://jahat.test","klik")', 'textarea' => '@SUM(1+1)']);

        $rows = $this->parse($this->actingAs($owner, 'api')->get($this->url())->streamedContent());

        foreach ([$rows[1][1], $rows[1][3]] as $cell) {
            $this->assertStringStartsWith("'", $cell, 'Sel berawalan rumus harus diberi awalan pelolos.');
            $this->assertNotContains($cell[0], ['=', '+', '-', '@', "\t", "\r"]);
        }
    }

    public function test_audit_log_records_actor_and_the_exact_row_count_per_export(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $this->submit($this->form, ['name' => 'A']);
        $this->submit($this->form, ['name' => 'B']);
        $this->submit($this->form, ['name' => 'C']);

        $csv = $this->actingAs($owner, 'api')->get($this->url())->streamedContent();

        $log = AuditLog::where('action', 'form_submission.exported')->sole();
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame($this->form->id, $log->subject_id);
        $this->assertSame(3, $log->changes['rows']);
        $this->assertSame($this->entity->id, $log->changes['entity_id']);
        $this->assertCount($log->changes['rows'], array_slice($this->parse($csv), 1), 'Jumlah di audit harus sama dengan jumlah baris di berkas.');

        // Ekspor kedua = baris audit kedua, bukan penimpaan.
        $this->actingAs($owner, 'api')->get($this->url())->streamedContent();
        $this->assertSame(2, $this->exportAudits());
    }

    public function test_date_range_filters_rows_and_the_audit_count_follows(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $tz = DisplayTime::timezone();
        $this->submit($this->form, ['name' => 'Lama'], Carbon::parse('2026-01-10 10:00', $tz)->utc());
        $this->submit($this->form, ['name' => 'Tengah'], Carbon::parse('2026-02-15 23:59:30', $tz)->utc());
        $this->submit($this->form, ['name' => 'Baru'], Carbon::parse('2026-03-20 08:00', $tz)->utc());

        $csv = $this->actingAs($owner, 'api')->get($this->url(query: '?from=2026-02-01&to=2026-02-15'))->assertOk()->streamedContent();
        $rows = $this->parse($csv);

        $this->assertCount(2, $rows);
        $this->assertSame('Tengah', $rows[1][1], 'Batas "to" inklusif sampai akhir hari.');
        $this->assertSame(1, AuditLog::where('action', 'form_submission.exported')->sole()->changes['rows']);

        $all = $this->parse($this->actingAs($owner, 'api')->get($this->url())->streamedContent());
        $this->assertCount(4, $all);
    }

    public function test_row_cap_is_enforced_and_lives_in_one_place_config(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        foreach (['A', 'B', 'C'] as $n) {
            $this->submit($this->form, ['name' => $n]);
        }

        config(['forms.export_max_rows' => 2]);
        $this->actingAs($owner, 'api')->getJson($this->url())->assertStatus(422)->assertJsonValidationErrors('to');
        $this->assertSame(0, $this->exportAudits(), 'Ekspor yang ditolak tidak mengeluarkan data, jadi tidak diaudit.');

        // Pembanding: ubah config → perilaku ikut berubah (bukan angka tertanam).
        config(['forms.export_max_rows' => 3]);
        $this->actingAs($owner, 'api')->get($this->url())->assertOk();
        $this->assertSame(1, $this->exportAudits());
    }

    public function test_range_width_and_date_format_are_validated(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');

        $this->actingAs($owner, 'api')->getJson($this->url(query: '?from=2025-01-01&to=2026-12-31'))
            ->assertStatus(422)->assertJsonValidationErrors('to');
        $this->actingAs($owner, 'api')->getJson($this->url(query: '?from=2026-05-02&to=2026-05-01'))
            ->assertStatus(422)->assertJsonValidationErrors('to');
        $this->actingAs($owner, 'api')->getJson($this->url(query: '?from=bukan-tanggal'))
            ->assertStatus(422)->assertJsonValidationErrors('from');
        $this->assertSame(0, $this->exportAudits());

        config(['forms.export_max_range_days' => 1000]);
        $this->actingAs($owner, 'api')->get($this->url(query: '?from=2025-01-01&to=2026-12-31'))->assertOk();
    }

    public function test_only_this_forms_submissions_are_exported(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $sibling = $this->makeForm($this->entity, 'Saudara');
        $foreignForm = $this->makeForm($this->makeEntity(), 'Asing');

        $this->submit($this->form, ['name' => 'Milik Sendiri']);
        $this->submit($sibling, ['name' => 'Formulir Saudara']);
        $this->submit($foreignForm, ['name' => 'Entitas Lain']);

        $csv = $this->actingAs($owner, 'api')->get($this->url())->streamedContent();

        $this->assertStringContainsString('Milik Sendiri', $csv);
        $this->assertStringNotContainsString('Formulir Saudara', $csv);
        $this->assertStringNotContainsString('Entitas Lain', $csv);

        // Formulir entitas lain lewat URL entitas sendiri → 404, bukan berkas.
        $this->actingAs($owner, 'api')->getJson($this->url($foreignForm))->assertNotFound();
    }

    public function test_answers_to_since_removed_fields_keep_their_column(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $this->submit($this->form, ['name' => 'Lama', 'textarea' => 'Pesan lama']);
        $this->form->fields->firstWhere('type', 'textarea')->delete();

        $rows = $this->parse($this->actingAs($owner, 'api')->get($this->url())->streamedContent());

        $this->assertContains('Pesan', $rows[0]);
        $this->assertContains('Pesan lama', $rows[1]);
    }

    public function test_limiter_is_per_account_not_global(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $otherEntity = $this->makeEntity();
        $otherOwner = $this->memberOf($otherEntity, 'owner');
        $otherForm = $this->makeForm($otherEntity, 'Lain');

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($owner, 'api')->get($this->url())->assertOk();
        }
        $this->actingAs($owner, 'api')->getJson($this->url())->assertStatus(429);
        $this->assertSame(5, $this->exportAudits(), 'Permintaan yang kena 429 tidak diaudit.');

        $this->actingAs($otherOwner, 'api')
            ->get("/api/entities/{$otherEntity->ulid}/forms/{$otherForm->ulid}/submissions/export")->assertOk();
    }

    public function test_export_is_read_only_and_survives_a_plan_without_forms(): void
    {
        // Downgrade menyembunyikan, tidak menghapus: pemilik tetap bisa membawa pulang
        // data warga yang sudah masuk walau paketnya tak lagi mencakup formulir.
        $owner = $this->memberOf($this->entity, 'owner');
        $this->submit($this->form, ['name' => 'Tetap Ada']);
        Subscription::where('entity_id', $this->entity->id)->delete();

        $csv = $this->actingAs($owner, 'api')->get($this->url())->assertOk()->streamedContent();

        $this->assertStringContainsString('Tetap Ada', $csv);
        $this->assertSame(1, FormSubmission::count(), 'Ekspor tidak boleh menghapus apa pun.');
    }

    public function test_form_resource_exposes_can_export_flag_owner_vs_operator(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        $operator = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.manage', 'entity.forms.submissions.view']);

        $listUrl = "/api/entities/{$this->entity->ulid}/forms";

        $this->actingAs($owner, 'api')->getJson($listUrl)->assertOk()->assertJsonPath('data.0.can_export_submissions', true);
        $this->actingAs($operator, 'api')->getJson($listUrl)->assertOk()->assertJsonPath('data.0.can_export_submissions', false);
    }
}
