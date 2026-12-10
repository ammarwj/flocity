<?php

namespace App\Http\Requests\Admin\PublicServiceReport;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/public-service-reports/{ulid}/handle
 * (docs/phase3-progress.md Tahap 6). `handled_by` SENGAJA TIDAK ADA di
 * sini — tidak sebagai rule, tidak dibaca di controller. Satu-satunya
 * aktor yang pernah tersimpan adalah `auth()->id()` di dalam
 * `PublicServiceReportService::handle()`. Payload yang menyelipkan
 * `handled_by` diabaikan total karena tidak pernah divalidasi maupun
 * dibaca — bukan karena ditolak.
 */
class HandleRequest extends FormRequest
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
        return [
            'status' => ['required', 'string', 'in:resolved,rejected'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status penindakan wajib dipilih.',
            'status.in' => 'Status penindakan tidak dikenal.',
        ];
    }
}
