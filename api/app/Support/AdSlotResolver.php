<?php

namespace App\Support;

use App\Models\Advertisement;
use App\Models\Entity;
use Illuminate\Database\Eloquent\Collection;

/**
 * PENJAWAB TUNGGAL "iklan apa yang tayang di slot ini". Slot iklan
 * adalah blok TERPISAH (keputusan user 2026-12-17): hasil direktori dan
 * pencarian tidak pernah memanggil resolver ini.
 *
 * "Boleh tayang" bukan dijawab di sini, melainkan di
 * `Advertisement::scopeLive()`. Resolver hanya menambah dua hal: filter
 * placement dan janji paket `no_third_party_ads`.
 *
 * `no_third_party_ads` dibaca `FeatureResolver::enabled()` — fitur
 * paket, bukan nama paket. Entitas yang paketnya mencakup fitur itu
 * tidak menampilkan iklan pihak ketiga di profilnya.
 *
 * Label "Sponsor" bukan urusan resolver; ia melekat di
 * `Advertisement::LABEL` dan diterbitkan resource. Resolver hanya
 * mengembalikan model, dan satu-satunya pembungkusnya yang mengirim
 * ke klien adalah `PublicAdResource`.
 */
class AdSlotResolver
{
    /**
     * @return Collection<int, Advertisement>
     */
    public function forPlacement(string $placement, ?Entity $profile = null): Collection
    {
        if (! in_array($placement, Advertisement::PLACEMENTS, true)) {
            return new Collection;
        }

        if ($placement === 'profile') {
            // Slot profil tanpa entitas yang jelas tidak tayang, dan
            // profil berpaket bebas-iklan tidak melihat iklan pihak ketiga.
            if ($profile === null || FeatureResolver::enabled($profile, 'no_third_party_ads')) {
                return new Collection;
            }
        }

        return Advertisement::query()
            ->live()
            ->where('placement', $placement)
            ->with(['mediaFile', 'targetEntity.primaryCategory'])
            ->inRandomOrder()
            ->limit(max(1, (int) config('ads.slots_per_placement', 1)))
            ->get();
    }
}
