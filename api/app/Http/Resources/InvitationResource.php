<?php

namespace App\Http\Resources;

use App\Models\EntityMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu undangan tertunda, dilihat oleh ORANG YANG DIUNDANG
 * (`GET /api/invitations`).
 *
 * Sengaja sempit: undangan bukan keanggotaan (`PendingInvitationAccessTest`),
 * jadi yang terlihat hanya yang dibutuhkan untuk memutuskan terima atau
 * tolak: nama entitas, kategorinya, siapa yang mengundang, dan kapan.
 * Deskripsi, status draft, kontak, dan email pengundang TIDAK ikut;
 * siapa pun yang tahu email seseorang bisa mengundangnya, jadi isi
 * undangan tidak boleh jadi jalan samping membaca entitas draft.
 *
 * @mixin EntityMember
 */
class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'entity' => [
                'id' => $this->entity->ulid,
                'name' => $this->entity->name,
                'category' => $this->entity->primaryCategory?->name,
            ],
            'role' => $this->entityRole?->slug,
            'invited_by' => $this->inviter?->name,
            'invited_at' => $this->created_at,
        ];
    }
}
