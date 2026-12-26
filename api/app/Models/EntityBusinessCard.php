<?php

namespace App\Models;

use App\Support\BusinessCardFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kartu nama entitas, satu per entitas. Isinya lihat `BusinessCardFields`. */
class EntityBusinessCard extends Model
{
    public const DESIGNS = ['terang', 'blok', 'nusantara', self::CUSTOM];

    /** Latar dari gambar unggahan; letak isian diatur sendiri. */
    public const CUSTOM = 'custom';

    protected $fillable = ['design', 'text_color', 'fields'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    /** Kartu tersimpan, atau kartu baru (belum disimpan) yang terisi dari profil. */
    public static function forEntity(Entity $entity): self
    {
        $card = self::with('mediaFile')->where('entity_id', $entity->id)->first();

        if ($card === null) {
            $card = new self([
                'design' => self::DESIGNS[0],
                'text_color' => '#1B2A47',
                'fields' => BusinessCardFields::fromProfile($entity),
            ]);
            $card->entity_id = $entity->id;
        }

        return $card->setRelation('entity', $entity);
    }
}
