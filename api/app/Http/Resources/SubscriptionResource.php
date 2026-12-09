<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Support\FeatureResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk langganan satu entitas di dashboard (docs/phase2-progress.md
 * Tahap 5). `plan` dan `gallery_limit` lewat `FeatureResolver` —
 * PENJAWAB TUNGGAL paket efektif, tidak dihitung ulang di sini.
 *
 * Field null-safe untuk entitas TANPA baris `subscriptions` (paket
 * default/Free): `started_at`/`ends_at`/`status`/`scheduled_plan`
 * semuanya `null`, tapi `plan` dan `gallery_limit` tetap terisi (paket
 * default BUKAN "tidak ada paket").
 *
 * @mixin Entity
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Entity $entity */
        $entity = $this->resource;

        $plan = FeatureResolver::plan($entity);
        $subscription = $entity->subscription;

        return [
            'plan' => [
                'slug' => $plan->slug,
                'name' => $plan->name,
            ],
            'gallery_limit' => FeatureResolver::limit($entity, 'gallery_max_photos'),
            'started_at' => $subscription?->started_at,
            'ends_at' => $subscription?->ends_at,
            'status' => $subscription?->status,
            'scheduled_plan' => $subscription?->scheduledPlan ? [
                'slug' => $subscription->scheduledPlan->slug,
                'name' => $subscription->scheduledPlan->name,
            ] : null,
        ];
    }
}
