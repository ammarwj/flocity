<?php

namespace App\Http\Requests\Admin\PublicService;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/public-services/{ulid}/verify (docs/phase3-progress.md
 * Tahap 3). TANPA BODY YANG BERARTI SATU PUN — `verified_by` SELALU
 * `auth()->id()` dibaca langsung di dalam `PublicServiceVerificationService`
 * (lihat docblock service itu, §0.1), dan `verify()` SENGAJA tidak
 * menerima parameter aktor. Form Request ini ada supaya rute punya
 * tempat menolak body yang menyelipkan `verified_by` tanpa harus
 * dibaca controller sama sekali.
 */
class VerifyRequest extends FormRequest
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
        return [];
    }
}
