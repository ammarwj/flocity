<?php

namespace App\Http\Resources;

use App\Models\SubscriptionHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk satu baris riwayat langganan (docs/phase2-progress.md Tahap 7,
 * PRD §2.2 aturan 11). `from_plan`/`to_plan` dibaca dari relasi `plans`
 * SAAT INI, bukan snapshot — beda dari invoice. Ini DISENGAJA: riwayat
 * langganan menjawab "paket apa yang pernah dipakai", bukan "berapa
 * yang pernah ditagih" (itu urusan invoice, yang memang snapshot).
 * Nama paket yang admin ubah sesudahnya akan ikut berubah di baris
 * riwayat lama — baris itu tetap append-only (`entity_id`/`from_plan_id`/
 * `to_plan_id`/`reason` tidak pernah ditulis ulang), hanya LABEL nama
 * paketnya yang mengikuti keadaan `plans` terkini.
 *
 * `changed_by` di-null-kan kalau aktor sistem (`changed_by IS NULL` —
 * downgrade yang diterapkan scheduler, bukan user yang mengklik).
 *
 * @mixin SubscriptionHistory
 */
class SubscriptionHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'from_plan' => $this->fromPlan ? [
                'slug' => $this->fromPlan->slug,
                'name' => $this->fromPlan->name,
            ] : null,
            'to_plan' => [
                'slug' => $this->toPlan->slug,
                'name' => $this->toPlan->name,
            ],
            'reason' => $this->reason,
            'changed_by' => $this->changedBy?->name,
            'created_at' => $this->created_at,
        ];
    }
}
