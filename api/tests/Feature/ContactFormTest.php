<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\Feature;
use App\Models\FormSubmission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/** Formulir kontak (`contact_form`), dengan paket dari `PlanSeeder` sungguhan. */
class ContactFormTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        (new PlanSeeder)->run();
    }

    private function on(string $plan, ?Entity $entity = null): Entity
    {
        $entity ??= $this->makeEntity();
        Subscription::where('entity_id', $entity->id)->delete();
        Subscription::factory()->active()->create([
            'entity_id' => $entity->id, 'plan_id' => Plan::where('slug', $plan)->sole()->id,
        ]);

        return $entity;
    }

    private function toggle(Entity $entity, User $user, bool $active)
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($user, 'api')->putJson("/api/entities/{$entity->ulid}/contact-form", ['is_active' => $active]);
    }

    private function publicForms(Entity $entity): array
    {
        $this->app->forgetScopedInstances();

        return $this->getJson("/api/entities/{$entity->slug}/public")->assertOk()->json('data.forms');
    }

    /** @return array<string, string> */
    private function answers(Entity $entity): array
    {
        $fields = $this->getJson("/api/entities/{$entity->slug}/forms/kirim-pesan")->assertOk()->json('data.fields');
        $this->assertCount(3, $fields);

        return array_combine(array_column($fields, 'id'), ['Budi', '0812 3456 789', 'Buka hari Minggu?']);
    }

    public function test_basic_can_enable_it_and_receive_messages_while_free_is_refused(): void
    {
        $basic = $this->on('basic');
        $free = $this->on('free');

        $this->toggle($free, $this->memberOf($free, 'owner'), true)
            ->assertForbidden()->assertJsonPath('feature', 'contact_form');
        $this->assertSame([], $this->publicForms($free));

        $owner = $this->memberOf($basic, 'owner');
        $id = $this->toggle($basic, $owner, true)->assertOk()
            ->assertJsonPath('data.kind', 'contact')
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.is_accepting_submissions', true)->json('data.id');
        $this->assertSame(['kirim-pesan'], array_column($this->publicForms($basic), 'slug'));

        $url = "/api/entities/{$basic->slug}/forms/kirim-pesan/submissions";
        $answers = $this->answers($basic);
        $this->postJson($url, ['data' => $answers])->assertCreated()->assertJsonPath('message', 'Pesan Anda sudah terkirim.');
        array_pop($answers);
        $this->postJson($url, ['data' => $answers])->assertUnprocessable();

        $this->actingAs($owner, 'api')->getJson("/api/entities/{$basic->ulid}/forms/{$id}/submissions")
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_it_does_not_use_the_custom_form_quota(): void
    {
        $entity = $this->makeEntity();
        $plan = $this->givePlan($entity, customForms: 1, fieldsMax: 1);
        $plan->features()->attach(Feature::where('key', 'contact_form')->sole()->id, ['value' => 0, 'enabled' => true]);
        $owner = $this->memberOf($entity, 'owner');

        $this->toggle($entity, $owner, true)->assertOk();
        $this->actingAs($owner, 'api')->getJson("/api/entities/{$entity->ulid}")
            ->assertJsonPath('data.forms_used', 0)->assertJsonPath('data.has_contact_form', true);
        $this->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Pesanan'])->assertCreated();
        $this->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Kedua'])
            ->assertForbidden()->assertJsonPath('feature', 'custom_forms');

        $this->assertSame(['kirim-pesan', 'pesanan'], array_column($this->publicForms($entity), 'slug'));
        // `form_fields_max` 1 tidak memotong tiga isian kontak.
        $this->answers($entity);
    }

    public function test_turning_it_off_or_downgrading_hides_it_but_keeps_the_messages(): void
    {
        $entity = $this->on('basic');
        $owner = $this->memberOf($entity, 'owner');
        $id = $this->toggle($entity, $owner, true)->json('data.id');
        $url = "/api/entities/{$entity->slug}/forms/kirim-pesan";
        $answers = $this->answers($entity);
        $this->postJson("{$url}/submissions", ['data' => $answers])->assertCreated();

        $this->toggle($entity, $owner, false)->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("{$url}/submissions", ['data' => $answers])->assertNotFound();
        $this->toggle($entity, $owner, true)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertCount(1, $this->publicForms($entity));

        $this->on('free', $entity);
        $this->assertSame([], $this->publicForms($entity));
        $this->postJson("{$url}/submissions", ['data' => $answers])->assertNotFound();
        $this->toggle($entity, $owner, true)->assertForbidden();
        // Mematikan tetap boleh, dan kirimannya masih ada.
        $this->toggle($entity, $owner, false)->assertOk();
        $this->assertSame(1, FormSubmission::count());
        $this->assertSame(1, EntityForm::where('entity_id', $entity->id)->count());
    }

    public function test_only_members_with_the_forms_permission_may_toggle_it(): void
    {
        $entity = $this->on('basic');
        $denied = $this->memberOf($entity, 'operator', denies: ['entity.forms.manage']);
        $granted = $this->memberOf($entity, 'operator', grants: ['entity.forms.manage']);
        $outsider = $this->memberOf($this->on('basic'), 'owner');

        foreach ([$denied, $outsider, $this->platformUser()] as $user) {
            $this->toggle($entity, $user, true)->assertForbidden()->assertJsonMissingPath('feature');
        }
        $this->assertSame(0, EntityForm::count());
        $this->toggle($entity, $granted, true)->assertOk();
    }

    public function test_its_fields_cannot_be_changed_and_it_cannot_be_deleted_unlike_a_custom_form(): void
    {
        $entity = $this->on('advance');
        $owner = $this->memberOf($entity, 'owner');
        $contact = $this->toggle($entity, $owner, true)->json('data.id');
        $custom = $this->actingAs($owner, 'api')->postJson("/api/entities/{$entity->ulid}/forms", ['name' => 'Pesanan'])->json('data.id');

        foreach ([$contact => 422, $custom => 200] as $id => $status) {
            $base = "/api/entities/{$entity->ulid}/forms/{$id}";
            $this->putJson($base, ['name' => 'Baru'])->assertStatus($status);
            $this->putJson("{$base}/fields", ['fields' => [['type' => 'text', 'label' => 'NIK']]])->assertStatus($status);
            $this->deleteJson($base)->assertStatus($status === 200 ? 204 : 422);
        }
        $this->assertSame(['Nama', 'Nomor WhatsApp atau email', 'Pesan'], EntityForm::sole()->fields->pluck('label')->all());
    }
}
