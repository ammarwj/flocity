<?php

namespace App\Http\Requests\Ads;

use App\Models\Advertisement;
use App\Models\Entity;
use App\Rules\SafeAdTargetUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST/PUT /api/admin/advertisements. TIDAK ada rule untuk `status`,
 * `media_file_id`, `id`, `ulid` — Form Request ini tidak mengenalnya,
 * jadi `validated()` tidak pernah memuatnya walau klien menyelipkannya
 * (status hanya ditulis `AdvertisementPublishingService`).
 *
 * Tujuan: TEPAT SATU dari `target_url` (eksternal, `SafeAdTargetUrl`)
 * atau `target_entity` (ULID entitas yang sudah `published`).
 */
class StoreAdvertisementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $required = $create ? 'required' : 'sometimes';

        return [
            'advertiser' => [$required, 'string', 'size:26', 'exists:advertisers,ulid'],
            'title' => [$required, 'string', 'max:150'],
            'placement' => [$required, 'string', Rule::in(Advertisement::PLACEMENTS)],
            'starts_at' => [$required, 'date'],
            'ends_at' => [$required, 'date'],
            'target_url' => ['sometimes', 'nullable', 'string', 'max:2048', new SafeAdTargetUrl, 'prohibits:target_entity'],
            'target_entity' => [
                'sometimes', 'nullable', 'string', 'size:26',
                Rule::exists('entities', 'ulid')->where('status', 'published')->whereNull('deleted_at'),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $hasUrl = filled($this->input('target_url'));
                $hasEntity = filled($this->input('target_entity'));

                if ($this->isMethod('POST') && ! $hasUrl && ! $hasEntity) {
                    $validator->errors()->add('target_url', 'Isi salah satu: tautan tujuan atau entitas tujuan.');
                }

                // PUT yang menyebut kedua kunci tujuan tapi mengosongkan keduanya.
                if (! $this->isMethod('POST')
                    && ($this->has('target_url') || $this->has('target_entity'))
                    && ! $hasUrl && ! $hasEntity
                ) {
                    $validator->errors()->add('target_url', 'Iklan harus punya tujuan: tautan atau entitas.');
                }

                if ($this->has('starts_at') && $this->has('ends_at')
                    && strtotime((string) $this->input('ends_at')) <= strtotime((string) $this->input('starts_at'))
                ) {
                    $validator->errors()->add('ends_at', 'Tanggal selesai harus sesudah tanggal mulai.');
                }
            },
        ];
    }

    /**
     * Dipakai controller untuk memastikan entitas tujuan benar-benar
     * dimuat dari ULID tervalidasi, bukan dari input mentah.
     */
    public function targetEntity(): ?Entity
    {
        $ulid = $this->validated('target_entity');

        return $ulid ? Entity::where('ulid', $ulid)->first() : null;
    }
}
