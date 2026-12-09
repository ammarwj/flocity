<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA penulis `plans` dan `plan_features`, dan SATU-SATUNYA
 * pemanggil `AuditLog::record()` untuk perubahan paket
 * (docs/phase2-progress.md Tahap 3). Controller admin TIDAK menulis ke
 * kedua tabel ini langsung — pola yang sama dengan
 * `PermissionOverrideService` (satu-satunya penulis izin per-anggota).
 *
 * Kenapa perlu kelas ini dan bukan sekadar `Plan::create()` di
 * controller: `is_default` punya partial unique index (tepat satu baris
 * `true`) yang HANYA aman ditegakkan lewat transaction yang memindahkan
 * flag itu dari paket lama SEBELUM menyalakannya di paket baru — bukan
 * trigger database diam-diam yang tidak diketahui kode (CLAUDE.md tugas
 * #7).
 */
class PlanConfigurationService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createPlan(User $actor, array $attributes): Plan
    {
        return DB::transaction(function () use ($actor, $attributes): Plan {
            if (! empty($attributes['is_default'])) {
                $this->clearExistingDefault();
            }

            $plan = Plan::create($attributes);

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'plan.created',
                subjectType: 'plan',
                subjectId: $plan->id,
                changes: ['attributes' => $attributes],
            );

            return $plan;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updatePlan(User $actor, Plan $plan, array $attributes): Plan
    {
        return DB::transaction(function () use ($actor, $plan, $attributes): Plan {
            $wantsDefault = array_key_exists('is_default', $attributes) && (bool) $attributes['is_default'];

            if ($wantsDefault) {
                $this->clearExistingDefault(exceptPlanId: $plan->id);
            }

            $old = $plan->only(array_keys($attributes));
            $plan->update($attributes);

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'plan.updated',
                subjectType: 'plan',
                subjectId: $plan->id,
                changes: ['from' => $old, 'to' => $attributes],
            );

            return $plan->fresh();
        });
    }

    /**
     * Sync SELURUH baris `plan_features` milik satu paket sekaligus.
     * Baris yang tidak disebut di `$rows` DIHAPUS dari paket ini (sync,
     * bukan merge) — itu memang semantik `PUT` di kontrak ini: admin
     * mengirim bentuk akhir yang diinginkan, bukan delta.
     *
     * Untuk `features.type = 'boolean'`: `value` dipaksa `null`,
     * `enabled` dari payload. Untuk `type = 'limit'`: `enabled` selalu
     * `true` saat `value` terisi (docblock migration `plan_features`) —
     * ditegakkan di sini, bukan di skema.
     *
     * @param  array<int, array{key: string, value?: int|null, enabled?: bool|null}>  $rows
     */
    public function syncFeatures(User $actor, Plan $plan, array $rows): Plan
    {
        return DB::transaction(function () use ($actor, $plan, $rows): Plan {
            $keys = array_column($rows, 'key');
            $features = Feature::query()->whereIn('key', $keys)->get()->keyBy('key');

            $sync = [];
            foreach ($rows as $row) {
                $feature = $features->get($row['key']);

                if ($feature === null) {
                    continue;
                }

                $isLimit = $feature->type === 'limit';

                $sync[$feature->id] = [
                    'value' => $isLimit ? (int) ($row['value'] ?? 0) : null,
                    'enabled' => $isLimit ? true : (bool) ($row['enabled'] ?? false),
                ];
            }

            $oldFeatureState = $plan->features()->get()->map(fn ($f) => [
                'key' => $f->key,
                'value' => $f->pivot->value,
                'enabled' => $f->pivot->enabled,
            ])->all();

            $plan->features()->sync($sync);

            AuditLog::record(
                actorId: $actor->id,
                actorType: 'user',
                action: 'plan.features.synced',
                subjectType: 'plan',
                subjectId: $plan->id,
                changes: ['from' => $oldFeatureState, 'to' => $rows],
            );

            return $plan->fresh('features');
        });
    }

    private function clearExistingDefault(?int $exceptPlanId = null): void
    {
        Plan::default()
            ->when($exceptPlanId !== null, fn ($query) => $query->where('id', '!=', $exceptPlanId))
            ->update(['is_default' => false]);
    }
}
