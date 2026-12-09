<?php

namespace App\Http\Requests\Admin;

use App\Models\Feature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * `PUT /admin/plans/{plan}/features` — sync SELURUH baris
 * `plan_features` milik satu paket sekaligus (docs/phase2-progress.md
 * Tahap 3). Bentuk payload:
 *
 *   { "features": [ {"key": "gallery_max_photos", "value": 10}, … ] }
 *
 * `value` hanya bermakna untuk `features.type = 'limit'` (ERD §5,
 * CLAUDE.md tugas #6); untuk `type = 'boolean'`, `enabled` yang
 * dibaca, `value` wajib `null`. Validasi silang ini butuh tipe feature
 * sesungguhnya dari DB (bukan ditebak dari payload), jadi dicek di
 * `withValidator()`.
 */
class SyncPlanFeaturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: PlanPolicy::syncFeatures(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'features' => ['present', 'array'],
            'features.*.key' => ['required', 'string', 'exists:features,key'],
            'features.*.value' => ['nullable', 'integer'],
            'features.*.enabled' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rows = $this->input('features', []);

            if (! is_array($rows)) {
                return;
            }

            $keys = array_column($rows, 'key');
            $types = Feature::query()->whereIn('key', $keys)->pluck('type', 'key');

            $seen = [];

            foreach ($rows as $index => $row) {
                $key = $row['key'] ?? null;

                if (! is_string($key)) {
                    continue;
                }

                if (isset($seen[$key])) {
                    $validator->errors()->add("features.{$index}.key", 'Feature key tidak boleh dikirim dua kali dalam satu permintaan.');
                }
                $seen[$key] = true;

                $type = $types[$key] ?? null;

                if ($type === 'limit' && ($row['value'] ?? null) === null) {
                    $validator->errors()->add("features.{$index}.value", 'Fitur bertipe limit wajib mengisi value numerik.');
                }

                if ($type === 'boolean' && ($row['value'] ?? null) !== null) {
                    $validator->errors()->add("features.{$index}.value", 'Fitur bertipe boolean tidak memakai value — gunakan enabled.');
                }
            }
        });
    }
}
