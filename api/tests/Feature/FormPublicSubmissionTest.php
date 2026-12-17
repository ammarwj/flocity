<?php

namespace Tests\Feature;

use App\Models\EntityForm;
use App\Models\EntitySlug;
use App\Models\FormSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Permukaan ANONIM yang menyimpan data pribadi warga (Phase 4 Tahap 5,
 * §0.5). Test di sini membandingkan; tiap penolakan memeriksa
 * `form_submissions` tidak bertambah, bukan hanya status.
 */
class FormPublicSubmissionTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private $entity;

    private EntityForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();

        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity, customForms: 2, fieldsMax: 10);
        $this->form = $this->makeForm($this->entity);
    }

    private function url(?EntityForm $form = null): string
    {
        $form ??= $this->form;

        return "/api/entities/{$this->entity->slug}/forms/{$form->slug}/submissions";
    }

    public function test_anonymous_can_read_form_layout_and_submit_with_201_without_ulid(): void
    {
        $show = $this->getJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}")->assertOk();
        $show->assertJsonCount(3, 'data.fields');

        $response = $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $this->assertSame(['message'], array_keys($response->json()), 'Konfirmasi tidak boleh membawa apa pun selain pesan.');
        $this->assertSame(1, FormSubmission::count());
        $this->assertStringNotContainsString((string) FormSubmission::first()->ulid, $response->getContent());
    }

    public function test_success_message_is_returned_when_set_and_default_otherwise(): void
    {
        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])
            ->assertJsonPath('message', 'Terima kasih, formulir Anda sudah terkirim.');

        $this->form->update(['success_message' => 'Kami hubungi dalam 1 hari.']);

        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])
            ->assertJsonPath('message', 'Kami hubungi dalam 1 hari.');
    }

    public function test_submission_stores_label_snapshot_so_later_field_edits_do_not_corrupt_it(): void
    {
        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form, 'Budi')])->assertCreated();

        $this->fieldOf($this->form, 'name')->update(['label' => 'Nama baru']);

        $stored = FormSubmission::first()->data;
        $entry = $stored[$this->fieldOf($this->form, 'name')->ulid];
        $this->assertSame('Nama lengkap', $entry['label']);
        $this->assertSame('Budi', $entry['value']);
    }

    public function test_ip_hash_is_a_salted_hmac_of_the_visitor_ip_not_the_ip(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $hash = FormSubmission::first()->getRawOriginal('ip_hash');

        $this->assertSame(hash_hmac('sha256', '203.0.113.7', config('app.key')), $hash);
        $this->assertNotSame(hash('sha256', '203.0.113.7'), $hash, 'Hash tanpa garam bisa dibalik tabel pelangi.');
        $this->assertStringNotContainsString('203.0.113.7', $hash);
    }

    public function test_two_visitors_get_different_ip_hash(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])
            ->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();

        $this->assertSame(2, FormSubmission::query()->distinct()->count('ip_hash'));
    }

    // ------------------------------------------------------------------
    // Validasi — semuanya 422, NOL 500, NOL baris tersimpan
    // ------------------------------------------------------------------

    public function test_hostile_and_malformed_payloads_are_422_never_500_and_store_nothing(): void
    {
        $nameId = $this->fieldOf($this->form, 'name')->ulid;
        $emailId = $this->fieldOf($this->form, 'email')->ulid;
        $areaId = $this->fieldOf($this->form, 'textarea')->ulid;

        $cases = [
            'nilai array di field teks' => ['data' => [$nameId => ['a', 'b']]],
            'nilai objek di field teks' => ['data' => [$nameId => ['x' => 'y']]],
            'nilai null di field wajib' => ['data' => [$nameId => null]],
            'field wajib kosong' => ['data' => [$areaId => 'hanya pesan']],
            'string kosong di field wajib' => ['data' => [$nameId => '']],
            'angka bukan string' => ['data' => [$nameId => 12345]],
            'boolean bukan string' => ['data' => [$nameId => true]],
            'key tak dikenal' => ['data' => [$nameId => 'Budi', 'ulid_karangan' => 'x']],
            'key tak dikenal bertitik' => ['data' => [$nameId => 'Budi', 'a.b.c' => 'x']],
            'data bukan array' => ['data' => 'string'],
            'data kosong' => ['data' => []],
            'data hilang' => [],
            'email salah' => ['data' => [$nameId => 'Budi', $emailId => 'bukan-email']],
            'email 255 karakter' => ['data' => [$nameId => 'Budi', $emailId => str_repeat('a', 250).'@x.id']],
            'textarea 2001 karakter' => ['data' => [$nameId => 'Budi', $areaId => str_repeat('x', 2001)]],
            'nama 151 karakter' => ['data' => [$nameId => str_repeat('x', 151)]],
            'NUL byte di tengah' => ['data' => [$nameId => "Bu\0di"]],
            'NUL byte di textarea' => ['data' => [$nameId => 'Budi', $areaId => "pe\0san"]],
        ];

        $n = 0;
        foreach ($cases as $label => $payload) {
            // IP berbeda per kasus: percobaan yang gagal validasi juga
            // dihitung limiter (memang begitu seharusnya).
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.(++$n)])->postJson($this->url(), $payload);
            $this->assertSame(422, $response->status(), "Kasus '{$label}' harus 422, dapat {$response->status()}.");
        }

        $this->assertSame(0, FormSubmission::count(), 'Tidak satu pun payload buruk boleh menyimpan baris.');

        // Pembanding batas: 2000 karakter persis lolos, 2001 ditolak.
        $this->postJson($this->url(), ['data' => [$nameId => 'Budi', $areaId => str_repeat('x', 2000)]])->assertCreated();
    }

    public function test_validation_errors_name_the_field_for_inline_display(): void
    {
        $nameId = $this->fieldOf($this->form, 'name')->ulid;
        $emailId = $this->fieldOf($this->form, 'email')->ulid;

        $this->postJson($this->url(), ['data' => [$emailId => 'salah']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(["data.{$nameId}", "data.{$emailId}"]);
    }

    public function test_text_plain_content_type_is_422_not_500(): void
    {
        $response = $this->call('POST', $this->url(), [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{"data":{}}');

        $this->assertSame(422, $response->status());
        $this->assertSame(0, FormSubmission::count());
    }

    public function test_two_megabyte_payload_is_422_and_total_data_over_16kb_is_422(): void
    {
        $nameId = $this->fieldOf($this->form, 'name')->ulid;

        $huge = $this->postJson($this->url(), ['data' => [$nameId => 'Budi', 'x' => str_repeat('a', 2 * 1024 * 1024)]]);
        $this->assertSame(422, $huge->status());

        // Setiap nilai di bawah 2000 tapi total di atas 16KB: jumlah key
        // dibatasi jumlah field, jadi 16KB hanya bisa dicapai lewat
        // field-nya sendiri — dibuktikan dengan formulir 10 textarea.
        $big = $this->makeForm($this->entity, 'Besar');
        $big->fields()->delete();
        $ids = [];
        for ($i = 0; $i < 10; $i++) {
            $ids[] = $big->fields()->create(['type' => 'textarea', 'label' => "T{$i}", 'sort_order' => $i])->ulid;
        }
        $payload = array_fill_keys($ids, str_repeat('x', 1900));  // 19.000 byte total
        $this->postJson($this->url($big), ['data' => $payload])->assertStatus(422)->assertJsonValidationErrors('data');

        $this->assertSame(0, FormSubmission::count());
    }

    public function test_radio_checkbox_date_phone_types_validate_against_their_own_shape(): void
    {
        $form = $this->makeForm($this->entity, 'Lengkap');
        $form->fields()->delete();
        $radio = $form->fields()->create(['type' => 'radio', 'label' => 'R', 'options' => ['Ya', 'Tidak'], 'sort_order' => 0, 'is_required' => true]);
        $check = $form->fields()->create(['type' => 'checkbox', 'label' => 'C', 'options' => ['A', 'B', 'C'], 'sort_order' => 1]);
        $date = $form->fields()->create(['type' => 'date', 'label' => 'D', 'sort_order' => 2]);
        $phone = $form->fields()->create(['type' => 'phone', 'label' => 'P', 'sort_order' => 3]);

        $bad = [
            'radio di luar pilihan' => [$radio->ulid => 'Mungkin'],
            'checkbox elemen di luar pilihan' => [$radio->ulid => 'Ya', $check->ulid => ['A', 'Z']],
            'checkbox bukan array' => [$radio->ulid => 'Ya', $check->ulid => 'A'],
            'checkbox kembar' => [$radio->ulid => 'Ya', $check->ulid => ['A', 'A']],
            'checkbox elemen objek' => [$radio->ulid => 'Ya', $check->ulid => [['x' => 1]]],
            'tanggal bukan tanggal' => [$radio->ulid => 'Ya', $date->ulid => '31/12/2026'],
            'tanggal mustahil' => [$radio->ulid => 'Ya', $date->ulid => '2026-02-31'],
            'telepon berisi huruf' => [$radio->ulid => 'Ya', $phone->ulid => 'abc12345'],
            'telepon newline' => [$radio->ulid => 'Ya', $phone->ulid => "08123456789\nX"],
        ];

        $n = 0;
        foreach ($bad as $label => $data) {
            $r = $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.(++$n)])->postJson($this->url($form), ['data' => $data]);
            $this->assertSame(422, $r->status(), "Kasus '{$label}' harus 422, dapat {$r->status()}.");
        }
        $this->assertSame(0, FormSubmission::count());

        $this->postJson($this->url($form), ['data' => [
            $radio->ulid => 'Ya', $check->ulid => ['A', 'C'], $date->ulid => '2026-12-17', $phone->ulid => '+62 812-3456-7890',
        ]])->assertCreated();
    }

    // ------------------------------------------------------------------
    // 404 — nonaktif, bukan milik entitas, draft, dan downgrade
    // ------------------------------------------------------------------

    public function test_inactive_form_is_404_for_both_show_and_submit_while_active_form_is_200(): void
    {
        $inactive = $this->makeForm($this->entity, 'Tutup', active: false);

        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$inactive->slug}")->assertNotFound();
        $this->postJson($this->url($inactive), ['data' => $this->validAnswers($inactive)])->assertNotFound();
        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}")->assertOk();
        $this->assertSame(0, FormSubmission::count());
    }

    public function test_form_of_a_draft_entity_is_404_like_the_profile(): void
    {
        $draft = $this->makeEntity('draft');
        $this->givePlan($draft);
        $form = $this->makeForm($draft);

        $this->getJson("/api/entities/{$draft->slug}/forms/{$form->slug}")->assertNotFound();
        $this->postJson("/api/entities/{$draft->slug}/forms/{$form->slug}/submissions", ['data' => $this->validAnswers($form)])->assertNotFound();
    }

    public function test_form_cannot_be_reached_through_another_entitys_slug(): void
    {
        $other = $this->makeEntity();
        $this->givePlan($other);

        $this->getJson("/api/entities/{$other->slug}/forms/{$this->form->slug}")->assertNotFound();
        $this->postJson("/api/entities/{$other->slug}/forms/{$this->form->slug}/submissions", ['data' => $this->validAnswers($this->form)])
            ->assertNotFound();
    }

    public function test_old_entity_slug_still_reaches_the_form(): void
    {
        EntitySlug::create(['entity_id' => $this->entity->id, 'slug' => 'nama-lama']);

        $this->getJson("/api/entities/nama-lama/forms/{$this->form->slug}")->assertOk();
    }

    /**
     * Downgrade: formulir tidak menerima kiriman baru (404), tetapi
     * kiriman LAMA tetap utuh — dua assert berarah berlawanan.
     */
    public function test_after_downgrade_form_stops_accepting_but_old_submissions_stay(): void
    {
        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();
        $this->assertSame(1, FormSubmission::count());

        $this->givePlan($this->entity, customForms: 0);

        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertNotFound();
        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}")->assertNotFound();

        $this->assertSame(1, FormSubmission::count(), 'Downgrade tidak boleh menghapus kiriman.');
        $this->assertDatabaseHas('entity_forms', ['id' => $this->form->id]);

        // Pembanding: upgrade kembali → formulir hidup lagi dan kiriman lama masih di sana.
        $this->givePlan($this->entity, customForms: 2);
        $this->postJson($this->url(), ['data' => $this->validAnswers($this->form)])->assertCreated();
        $this->assertSame(2, FormSubmission::count());
    }

    /**
     * Tiga formulir, batas turun dari 3 ke 1: yang tertua (id terkecil)
     * tetap tampil. Menonaktifkannya TIDAK menaikkan formulir lain
     * melewati batas.
     */
    public function test_downgrade_keeps_first_forms_and_deactivating_one_does_not_promote_another(): void
    {
        $this->givePlan($this->entity, customForms: 3);
        $second = $this->makeForm($this->entity, 'Kedua');
        $third = $this->makeForm($this->entity, 'Ketiga');

        $this->givePlan($this->entity, customForms: 1);

        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$this->form->slug}")->assertOk();
        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$second->slug}")->assertNotFound();
        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$third->slug}")->assertNotFound();

        $this->form->update(['is_active' => false]);

        $this->getJson("/api/entities/{$this->entity->slug}/forms/{$second->slug}")->assertNotFound();
        $this->assertSame(3, EntityForm::count());
    }

    public function test_fields_beyond_form_fields_max_are_hidden_publicly_and_not_validated(): void
    {
        $form = $this->makeForm($this->entity, 'Panjang');
        $form->fields()->delete();
        $first = $form->fields()->create(['type' => 'name', 'label' => 'N', 'sort_order' => 0, 'is_required' => true]);
        $hiddenRequired = $form->fields()->create(['type' => 'text', 'label' => 'H', 'sort_order' => 1, 'is_required' => true]);

        $this->givePlan($this->entity, customForms: 5, fieldsMax: 1);

        $show = $this->getJson("/api/entities/{$this->entity->slug}/forms/{$form->slug}")->assertOk();
        $show->assertJsonCount(1, 'data.fields');

        // Field tersembunyi yang wajib TIDAK menghalangi kiriman...
        $this->postJson($this->url($form), ['data' => [$first->ulid => 'Budi']])->assertCreated();
        // ...dan mengirimnya dianggap key tak dikenal.
        $this->postJson($this->url($form), ['data' => [$first->ulid => 'Budi', $hiddenRequired->ulid => 'x']])->assertStatus(422);
        $this->assertDatabaseHas('form_fields', ['id' => $hiddenRequired->id]);
    }

    // ------------------------------------------------------------------
    // Rate limit — per pengirim, bukan global
    // ------------------------------------------------------------------

    public function test_rate_limit_is_per_visitor_ip_not_global(): void
    {
        $answers = ['data' => $this->validAnswers($this->form)];
        $clientOne = fn () => $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1']);
        $clientTwo = fn () => $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2']);

        for ($i = 1; $i <= 5; $i++) {
            $clientOne()->postJson($this->url(), $answers)->assertCreated();
        }

        $clientOne()->postJson($this->url(), $answers)->assertStatus(429);
        $this->assertSame(5, FormSubmission::count(), 'Permintaan yang kena 429 tidak boleh menyimpan baris.');

        // Pembanding: klien KEDUA masih 201 — batasnya per pengirim.
        $clientTwo()->postJson($this->url(), $answers)->assertCreated();
    }

    /**
     * Throttle BERNAMA: menghabiskan jatah kirim formulir TIDAK
     * mematikan login — temuan berulang Phase 3.
     */
    public function test_exhausting_form_submit_limit_does_not_lock_login_for_the_same_ip(): void
    {
        $answers = ['data' => $this->validAnswers($this->form)];
        $client = fn () => $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9']);

        for ($i = 0; $i < 6; $i++) {
            $client()->postJson($this->url(), $answers);
        }
        $client()->postJson($this->url(), $answers)->assertStatus(429);

        $client()->postJson('/api/auth/login', ['email' => 'x@example.test', 'password' => 'salah-banget'])
            ->assertStatus(401);
    }

    /**
     * Audit `security` 2026-12-17.
     *
     * `forms-submit` punya DUA jendela (`AppServiceProvider`): 5 per 10
     * menit DAN 30 per hari, dengan key BERBEDA (`m:`/`d:`). Jendela
     * kedua sebelumnya NOL test: test yang ada berhenti di 6 permintaan,
     * jadi batas harian tidak pernah tersentuh. Konsekuensinya persis
     * jebakan yang docblock limiter itu sendiri sebutkan — dua `Limit`
     * dengan key SAMA berbagi satu penghitung cache, dan jendela kedua
     * jadi kode mati. Menyamakan key-nya (`d:` → `m:`) atau membuang
     * `perDay` sama sekali lolos tanpa satu test merah.
     *
     * Dua subjek, satu endpoint: pengirim yang sudah menghabiskan jatah
     * HARIAN tetap 429 di jendela 10 menit yang BARU, sementara pengirim
     * kedua di saat yang sama masih 201. Tanpa pembanding kedua, test
     * ini akan hijau walau batasnya global.
     */
    public function test_daily_cap_bites_across_fresh_ten_minute_windows_and_stays_per_sender(): void
    {
        $answers = ['data' => $this->validAnswers($this->form)];
        $heavy = fn () => $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.21']);

        // 6 jendela 10 menit x 5 kiriman = 30 = tepat batas harian.
        for ($window = 0; $window < 6; $window++) {
            for ($i = 0; $i < 5; $i++) {
                $heavy()->postJson($this->url(), $answers)->assertCreated();
            }

            $this->travel(11)->minutes();
        }

        $this->assertSame(30, FormSubmission::count());

        // Jendela 10 menit yang BARU — jatahnya kosong lagi — tetapi
        // jatah HARIAN sudah habis. Kalau kedua `Limit` berbagi satu
        // key, permintaan ini 201 dan batas harian tidak pernah ada.
        $heavy()->postJson($this->url(), $answers)->assertStatus(429);
        $this->assertSame(30, FormSubmission::count(), 'Permintaan yang kena 429 tidak boleh menyimpan baris.');

        // Pembanding: pengirim LAIN pada detik yang sama masih lolos —
        // batas harian pun per pengirim, bukan per platform.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.22'])
            ->postJson($this->url(), $answers)
            ->assertCreated();
    }
}
