<?php

namespace App\Http\Resources;

use App\Models\Entity;
use App\Models\User;
use App\Support\FeatureResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk entitas di dashboard pengelola (docs/api-contract.md §6
 * "Dashboard entitas"). `id` yang keluar adalah `ulid`, PK auto-increment
 * TIDAK PERNAH ikut (kontrak §3).
 *
 * Flag turunan (kontrak §4) — PENJAWAB TUNGGAL untuk tiap flag adalah
 * `EntityPolicy`/`User::hasEntityPermission()` (izin) dan
 * `FeatureResolver` (batas paket, Phase 2 Tahap 2), dipanggil di sini,
 * bukan dihitung ulang. Frontend tidak pernah menulis
 * `if (role === 'owner')` atau `if (plan.slug === 'premium')`.
 * `$request->user()` WAJIB ada (resource ini hanya dipakai di balik
 * `auth:api`) — tidak ada null-check di sini sengaja, supaya pemanggilan
 * dari context publik/anon yang tidak punya user akan error keras lebih
 * dulu daripada diam-diam menganggap "tidak bisa apa-apa".
 *
 * @mixin Entity
 */
class EntityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Entity $entity */
        $entity = $this->resource;

        $plan = FeatureResolver::plan($entity);
        $galleryLimit = FeatureResolver::limit($entity, 'gallery_max_photos');
        $galleryUsed = $this->whenLoaded(
            'entityMedia',
            fn () => $this->entityMedia->where('collection', 'gallery')->count(),
            fn () => $this->entityMedia()->where('collection', 'gallery')->count()
        );

        $subscription = $entity->subscription;

        /*
         * Keanggotaan, BUKAN izin spesifik — `EntityPolicy::view()`
         * meloloskan SIAPA PUN yang login untuk entitas `published`
         * (itu memang disengaja: dashboard boleh menampilkan entitas
         * orang lain yang sudah publik). Konsekuensinya: kolom
         * KOMERSIAL di bawah tidak boleh ikut keluar lewat jalur itu.
         *
         * Paket efektif, tanggal berakhir langganan, dan batas/pemakaian
         * galeri adalah data bisnis entitas itu — pesaing yang punya
         * satu akun gratis bisa memanen ULID dari `/api/directory`
         * (anonim) lalu membaca tier dan tanggal jatuh tempo seluruh
         * entitas published. `gallery_limit` ikut digerbangi karena
         * angkanya SENDIRI yang menyebut tier sejak Phase 2 (100 =
         * Premium) — menggerbangi `plan` saja menutup nama tanpa
         * menutup fakta.
         */
        $isMember = $user->entityMembershipFor($entity) !== null;

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->whenLoaded('primaryCategory', fn () => [
                'slug' => $this->primaryCategory?->slug,
                'name' => $this->primaryCategory?->name,
            ]),
            'short_description' => $this->short_description,
            'status' => $this->status,
            'is_published' => $this->status === 'published',
            'published_at' => $this->published_at,
            'verification_status' => $this->entityVerification?->status ?? 'unverified',

            // Flag turunan — klien tidak menyusun ulang aturan server
            // (CLAUDE.md "UI & design system"; kontrak §4).
            'can_edit' => $user->hasEntityPermission($this->resource, 'entity.profile.manage'),
            'can_publish' => $user->hasEntityPermission($this->resource, 'entity.publish'),
            'can_upload_photo' => $user->hasEntityPermission($this->resource, 'entity.gallery.manage')
                && $galleryUsed < $galleryLimit,
            'can_manage_members' => $user->hasEntityPermission($this->resource, 'entity.members.manage'),
            'gallery_limit' => $isMember ? $galleryLimit : 0,
            'gallery_used' => $isMember ? $galleryUsed : 0,

            // Paket efektif — FeatureResolver::plan(), bukan baca
            // langsung `subscription.plan` (entitas tanpa baris
            // subscriptions tetap punya paket: default). `null` untuk
            // non-anggota: KEY-nya tetap ada supaya web yang sudah
            // ter-deploy tidak pecah (dua deploy, bukan satu —
            // CLAUDE.md), nilainya yang ditahan.
            'plan' => $isMember ? [
                'slug' => $plan->slug,
                'name' => $plan->name,
            ] : null,
            'subscription_active' => $isMember ? $subscription !== null : false,
            'subscription_ends_at' => $isMember ? $subscription?->ends_at : null,

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
