<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Feature;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformRole;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bahan test Tahap 5 (formulir). Memakai seeder SUNGGUHAN untuk role,
 * permission, dan feature — test yang merakit lantai permission
 * sendiri bisa hijau walau seeder-nya salah (lantai operator, izin
 * yang dibuang). Batas paket dirakit eksplisit per test: angka yang
 * diuji harus terlihat di test, bukan tersembunyi di seeder.
 */
trait BuildsFormFixtures
{
    protected function seedReference(): void
    {
        (new RoleSeeder)->run();
        (new PermissionSeeder)->run();
        (new FeatureSeeder)->run();
    }

    protected function makeEntity(string $status = 'published', ?User $creator = null): Entity
    {
        $creator ??= User::factory()->create();

        $category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        return Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::lower(Str::random(8)),
            'name' => 'Entitas '.Str::random(5),
            'primary_category_id' => $category->id,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'created_by' => $creator->id,
        ]);
    }

    /**
     * Anggota entitas yang SUDAH menerima undangan. `$grants`/`$denies`
     * = izin per-anggota (`entity_member_permissions`).
     *
     * @param  array<int, string>  $grants
     * @param  array<int, string>  $denies
     */
    protected function memberOf(Entity $entity, string $role, array $grants = [], array $denies = []): User
    {
        $user = User::factory()->create();

        $member = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => EntityRole::where('slug', $role)->firstOrFail()->id,
            'accepted_at' => now(),
        ]);

        foreach (['grant' => $grants, 'deny' => $denies] as $effect => $slugs) {
            foreach ($slugs as $slug) {
                DB::table('entity_member_permissions')->insert([
                    'entity_member_id' => $member->id,
                    'permission_id' => Permission::where('slug', $slug)->firstOrFail()->id,
                    'effect' => $effect,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $user;
    }

    protected function platformUser(string $role = 'super_admin'): User
    {
        return User::factory()->create([
            'platform_role_id' => PlatformRole::where('slug', $role)->firstOrFail()->id,
        ]);
    }

    protected function givePlan(Entity $entity, int $customForms = 5, int $fieldsMax = 10): Plan
    {
        $plan = Plan::factory()->create(['slug' => 'probe-'.Str::lower(Str::random(8))]);

        $plan->features()->attach(
            Feature::where('key', 'custom_forms')->firstOrFail()->id,
            ['value' => $customForms, 'enabled' => true]
        );
        $plan->features()->attach(
            Feature::where('key', 'form_fields_max')->firstOrFail()->id,
            ['value' => $fieldsMax, 'enabled' => true]
        );

        Subscription::where('entity_id', $entity->id)->delete();
        Subscription::factory()->active()->create(['entity_id' => $entity->id, 'plan_id' => $plan->id]);

        return $plan->refresh();
    }

    /**
     * Formulir dengan tiga field: nama (wajib), email (opsional),
     * pesan (textarea, opsional).
     */
    protected function makeForm(Entity $entity, string $name = 'Kontak', bool $active = true): EntityForm
    {
        $form = new EntityForm(['name' => $name, 'is_active' => $active]);
        $form->entity_id = $entity->id;
        $form->slug = Str::slug($name).'-'.Str::lower(Str::random(4));
        $form->save();

        foreach ([
            ['name', 'Nama lengkap', true, null],
            ['email', 'Email', false, null],
            ['textarea', 'Pesan', false, null],
        ] as $i => [$type, $label, $required, $options]) {
            $form->fields()->create([
                'type' => $type, 'label' => $label, 'is_required' => $required,
                'options' => $options, 'sort_order' => $i,
            ]);
        }

        return $form->load('fields');
    }

    /**
     * @return array<string, string>
     */
    protected function validAnswers(EntityForm $form, string $name = 'Warga Satu'): array
    {
        $data = [];
        foreach ($form->fields as $field) {
            $data[$field->ulid] = match ($field->type) {
                'name' => $name,
                'email' => 'warga@example.test',
                default => 'Halo',
            };
        }

        return $data;
    }

    protected function makeSubmission(EntityForm $form, string $name = 'Warga Satu'): FormSubmission
    {
        $field = $form->fields->firstWhere('type', 'name');

        $submission = new FormSubmission;
        $submission->forceFill([
            'form_id' => $form->id,
            'entity_id' => $form->entity_id,
            'data' => [$field->ulid => ['label' => $field->label, 'type' => 'name', 'value' => $name]],
            'ip_hash' => str_repeat('a', 64),
            'submitted_at' => now(),
        ])->save();

        return $submission;
    }

    protected function fieldOf(EntityForm $form, string $type): FormField
    {
        return $form->fields->firstWhere('type', $type);
    }
}
