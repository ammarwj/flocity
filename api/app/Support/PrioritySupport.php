<?php

namespace App\Support;

use App\Models\Entity;

/** Penjawab tunggal "entitas ini boleh memakai dukungan prioritas, dan lewat mana". */
final class PrioritySupport
{
    /** Tautan WhatsApp tim dengan nama entitas terisi, atau null kalau paket tidak mencakup. */
    public static function urlFor(Entity $entity): ?string
    {
        $number = preg_replace('/\D/', '', (string) config('support.priority_whatsapp'));

        if ($number === '' || ! FeatureResolver::enabled($entity, 'priority_support')) {
            return null;
        }

        // Slug ikut: nama entitas bisa kembar.
        $text = "Halo tim Flocity, saya pengelola {$entity->name} ({$entity->slug}). Saya butuh bantuan: ";

        return "https://wa.me/{$number}?text=".rawurlencode($text);
    }
}
