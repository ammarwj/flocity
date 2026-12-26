<?php

namespace App\Services;

use App\Exceptions\FeatureLimitException;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\FormField;
use App\Models\User;
use App\Support\FeatureResolver;
use App\Support\PlanVisibleSlice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PENJAWAB TUNGGAL untuk "apakah entitas ini boleh punya formulir/field
 * sebanyak ini" dan satu-satunya penulis `entity_forms`/`form_fields`
 * (Phase 4 Tahap 5, docs/phase4-progress.md). Dua angka, dua gate,
 * keduanya dari `plan_features` lewat `FeatureResolver` — nol nama
 * paket:
 *   - `custom_forms`     → jumlah formulir
 *   - `form_fields_max`  → jumlah field per formulir
 *
 * Susunan field disimpan lewat SATU panggilan (`syncFields`), bukan CRUD
 * per field: susunan formulir adalah satu keputusan, dan dua request
 * yang setengah jadi meninggalkan formulir yang tidak bisa dirender.
 */
class EntityFormService
{
    /** Isian formulir kontak, semuanya wajib. */
    private const CONTACT_FIELDS = [
        ['name', 'Nama'],
        ['text', 'Nomor WhatsApp atau email'],
        ['textarea', 'Pesan'],
    ];

    public function create(Entity $entity, User $actor, array $attributes): EntityForm
    {
        $limit = FeatureResolver::limit($entity, 'custom_forms');

        if ($limit <= 0) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup formulir kustom. Tingkatkan paket untuk mengaktifkannya.',
                'custom_forms',
                0,
            );
        }

        if ($entity->entityForms()->where('kind', EntityForm::CUSTOM)->count() >= $limit) {
            throw new FeatureLimitException(
                "Paket Anda mencakup {$limit} formulir. Hapus satu formulir atau tingkatkan paket untuk menambah.",
                'custom_forms',
                $limit,
            );
        }

        $form = new EntityForm($attributes);
        $form->entity_id = $entity->id;
        $form->slug = $this->uniqueSlug((string) $attributes['name'], $entity->id);
        $form->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_form.created',
            subjectType: 'entity_form',
            subjectId: $form->id,
            changes: ['entity_id' => $entity->id],
        );

        return $form;
    }

    /**
     * Menyalakan/mematikan formulir kontak (fitur paket `contact_form`).
     * Dibuat saat pertama dinyalakan; dimatikan = `is_active` false, jadi
     * kiriman lama tetap terbaca. Mematikan boleh di paket apa pun.
     */
    public function setContactForm(Entity $entity, User $actor, bool $active): EntityForm
    {
        if ($active && ! FeatureResolver::enabled($entity, 'contact_form')) {
            throw new FeatureLimitException(
                'Paket Anda tidak mencakup formulir kontak. Tingkatkan paket untuk mengaktifkannya.',
                'contact_form',
                0,
            );
        }

        return DB::transaction(function () use ($entity, $actor, $active): EntityForm {
            // Dua ketukan bersamaan tidak membuat dua formulir.
            Entity::whereKey($entity->id)->lockForUpdate()->first();

            $form = $entity->entityForms()->where('kind', EntityForm::CONTACT)->first();

            if (! $form) {
                abort_unless($active, 404);

                $form = new EntityForm([
                    'name' => 'Kirim pesan',
                    'success_message' => 'Pesan Anda sudah terkirim.',
                ]);
                $form->entity_id = $entity->id;
                $form->kind = EntityForm::CONTACT;
                $form->slug = $this->uniqueSlug('Kirim pesan', $entity->id);
                $form->save();

                foreach (self::CONTACT_FIELDS as $index => [$type, $label]) {
                    $form->fields()->create([
                        'type' => $type, 'label' => $label, 'is_required' => true, 'sort_order' => $index,
                    ]);
                }
            }

            $form->update(['is_active' => $active]);

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: $active ? 'entity_form.contact_enabled' : 'entity_form.contact_disabled',
                subjectType: 'entity_form',
                subjectId: $form->id,
                changes: ['entity_id' => $entity->id],
            );

            return $form;
        });
    }

    /** Formulir kontak isiannya tetap: hanya bisa dinyalakan atau dimatikan. */
    private function refuseContact(EntityForm $form): void
    {
        if ($form->isContact()) {
            throw ValidationException::withMessages([
                'form' => ['Formulir kontak tidak bisa diubah atau dihapus. Matikan kalau tidak dipakai.'],
            ]);
        }
    }

    public function update(EntityForm $form, User $actor, array $attributes): EntityForm
    {
        $this->refuseContact($form);

        $form->update($attributes);

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_form.updated',
            subjectType: 'entity_form',
            subjectId: $form->id,
            changes: ['fields' => array_keys($attributes)],
        );

        return $form;
    }

    /**
     * Menghapus formulir yang SUDAH punya kiriman ditolak. Kiriman
     * adalah korespondensi warga yang hanya OWNER boleh hapus (§0.0f) —
     * kalau penghapusan formulir (wewenang `entity.forms.manage`, bisa
     * dipegang operator) ikut menghapus kirimannya, itu jalur hapus
     * kedua yang melewati gerbang owner. Jalur sah untuk formulir yang
     * tidak dipakai lagi adalah `is_active = false`; database sendiri
     * juga menolak (FK `form_submissions.form_id` NO ACTION).
     */
    public function delete(EntityForm $form, User $actor): void
    {
        $this->refuseContact($form);

        if ($form->submissions()->exists()) {
            throw ValidationException::withMessages([
                'form' => ['Formulir ini sudah menerima kiriman dan tidak dapat dihapus. Nonaktifkan formulir agar tidak menerima kiriman baru.'],
            ]);
        }

        $id = $form->id;
        $entityId = $form->entity_id;

        $form->delete();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_form.deleted',
            subjectType: 'entity_form',
            subjectId: $id,
            changes: ['entity_id' => $entityId],
        );
    }

    /**
     * Mengganti seluruh susunan field. `id` pada item = mempertahankan
     * field yang ada (ulid-nya stabil, jadi formulir yang sudah
     * ditanam tidak berubah identitasnya); item tanpa `id` = field
     * baru; field yang tidak disebut = dihapus. Kiriman lama aman:
     * `form_submissions.data` menyimpan snapshot label, bukan rujukan
     * ke baris field.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function syncFields(EntityForm $form, User $actor, array $items): void
    {
        $this->refuseContact($form);

        $entity = $form->entity;
        $max = FeatureResolver::limit($entity, 'form_fields_max');

        if (count($items) > $max) {
            throw new FeatureLimitException(
                $max > 0
                    ? "Paket Anda mencakup {$max} field per formulir. Kurangi field atau tingkatkan paket."
                    : 'Paket Anda tidak mencakup field formulir. Tingkatkan paket untuk mengaktifkannya.',
                'form_fields_max',
                $max,
            );
        }

        $existing = $form->fields()->get()->keyBy('ulid');

        foreach ($items as $i => $item) {
            if (isset($item['id']) && ! $existing->has($item['id'])) {
                throw ValidationException::withMessages([
                    "fields.{$i}.id" => ['Field ini bukan bagian dari formulir ini.'],
                ]);
            }
        }

        DB::transaction(function () use ($form, $items, $existing): void {
            $keep = [];

            foreach ($items as $index => $item) {
                $attributes = [
                    'type' => $item['type'],
                    'label' => $item['label'],
                    'help_text' => $item['help_text'] ?? null,
                    'is_required' => (bool) ($item['is_required'] ?? false),
                    'options' => in_array($item['type'], FormField::OPTION_TYPES, true)
                        ? array_values($item['options'])
                        : null,
                    'sort_order' => $index,
                ];

                if (isset($item['id'])) {
                    $field = $existing[$item['id']];
                    $field->update($attributes);
                } else {
                    $field = $form->fields()->create($attributes);
                }

                $keep[] = $field->id;
            }

            $form->fields()->whereNotIn('id', $keep)->delete();
        });

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_form.fields_updated',
            subjectType: 'entity_form',
            subjectId: $form->id,
            changes: ['count' => count($items)],
        );
    }

    /**
     * PENJAWAB TUNGGAL "formulir mana yang tampil/menerima kiriman".
     * Pemotongan `custom_forms` dihitung dari SEMUA formulir (urut `id`)
     * LALU disaring `is_active` — menonaktifkan satu formulir tidak
     * boleh menaikkan formulir lain melewati batas paket. Formulir kontak
     * di luar hitungan itu dan tampil paling atas.
     *
     * @param  Collection<int, EntityForm>|Builder|Relation  $forms
     * @return Collection<int, EntityForm>
     */
    public static function publicSlice($forms, Entity $entity): Collection
    {
        $all = $forms instanceof Collection ? $forms : $forms->get();

        $contact = FeatureResolver::enabled($entity, 'contact_form')
            ? $all->where('kind', EntityForm::CONTACT)
            : collect();

        return $contact
            ->concat(PlanVisibleSlice::take($all->where('kind', EntityForm::CUSTOM), $entity, 'custom_forms', ['id' => 'asc']))
            ->where('is_active', true)
            ->values();
    }

    public function isAcceptingSubmissions(EntityForm $form): bool
    {
        return self::publicSlice($form->entity->entityForms(), $form->entity)
            ->contains('id', $form->id);
    }

    /**
     * Formulir yang boleh diakses publik (aktif + dalam batas paket),
     * dengan field yang sudah dipotong `form_fields_max`. null → 404.
     */
    public function findPublic(Entity $entity, string $formSlug): ?EntityForm
    {
        $form = self::publicSlice($entity->entityForms(), $entity)
            ->first(fn (EntityForm $f) => strcasecmp($f->slug, $formSlug) === 0);

        if (! $form) {
            return null;
        }

        $form->setRelation('entity', $entity);
        $fields = $form->fields()->get();
        $form->setRelation('visibleFields', $form->isContact()
            ? $fields
            : PlanVisibleSlice::take($fields, $entity, 'form_fields_max'));

        return $form;
    }

    private function uniqueSlug(string $source, int $entityId): string
    {
        $base = Str::slug($source) ?: 'formulir';
        $candidate = $base;
        $suffix = 2;

        while (EntityForm::where('entity_id', $entityId)->where('slug', $candidate)->exists()) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }
}
