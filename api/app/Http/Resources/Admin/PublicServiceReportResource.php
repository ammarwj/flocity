<?php

namespace App\Http\Resources\Admin;

use App\Models\PublicServiceReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk laporan warga untuk DASHBOARD ADMIN saja
 * (docs/phase3-progress.md Tahap 6). TIDAK ADA Resource publik untuk
 * laporan — tidak ada response publik laporan dalam bentuk apa pun,
 * termasuk hitungannya. Hanya dikembalikan dari controller di balik
 * `EnsurePlatformStaff` + `PublicServiceReportPolicy`.
 *
 * @mixin PublicServiceReport
 */
class PublicServiceReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'public_service' => $this->whenLoaded('publicService', fn () => [
                'ulid' => $this->publicService?->ulid,
                'slug' => $this->publicService?->slug,
                'name' => $this->publicService?->name,
            ]),
            'issue_type' => $this->issue_type,
            'message' => $this->message,
            'reporter_name' => $this->reporter_name,
            'reporter_contact' => $this->reporter_contact,
            'status' => $this->status,
            'handled_by' => $this->whenLoaded('handler', fn () => $this->handler?->name),
            'handled_at' => $this->handled_at,
            'admin_note' => $this->admin_note,
            'created_at' => $this->created_at,
        ];
    }
}
