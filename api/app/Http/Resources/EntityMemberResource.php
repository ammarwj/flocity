<?php

namespace App\Http\Resources;

use App\Models\EntityMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris keanggotaan entitas (GET/POST/DELETE
 * /api/entities/{ulid}/members, docs/api-contract.md §6). Identifier
 * `ulid` (migration 000071) — PK auto-increment `entity_members.id`
 * dan `users.id` TIDAK PERNAH ikut (kontrak §3).
 *
 * `permissions` adalah daftar override PER-ANGGOTA mentah (slug +
 * effect), bukan hasil resolusi akhir — pembaca daftar ini (frontend)
 * HANYA boleh menampilkannya sebagai "izin tambahan yang diberikan
 * owner", bukan menghitung ulang wewenang efektif dari sana. Wewenang
 * efektif pemanggil SENDIRI terhadap entitas ada di `EntityResource`
 * (`can_manage_members` dkk), bukan di sini — resource ini mewakili
 * ANGGOTA LAIN yang dilihat, bukan "siapa saya".
 *
 * @mixin EntityMember
 */
class EntityMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->ulid,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'role' => $this->whenLoaded('entityRole', fn () => $this->entityRole?->slug),
            'is_owner' => $this->isRole('owner'),
            'invited_at' => $this->created_at,
            'accepted_at' => $this->accepted_at,
            'is_pending' => $this->accepted_at === null,
            'permissions' => $this->whenLoaded('permissionOverrides', fn () => $this->permissionOverrides
                ->map(fn ($override) => [
                    'permission' => $override->permission?->slug,
                    'effect' => $override->effect,
                ])->values()),
        ];
    }
}
