<?php

namespace App\Http\Resources;

use App\Models\Advertisement;
use Illuminate\Http\Request;

/**
 * Entitas yang tampil karena paketnya. `sponsor_label` selalu ada (PRD §5.5):
 * tidak ada bentuk "entitas bersponsor tanpa label".
 */
class SponsoredEntityResource extends EntityPublicResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['sponsor_label' => Advertisement::LABEL];
    }
}
