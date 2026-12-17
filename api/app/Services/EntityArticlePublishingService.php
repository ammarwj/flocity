<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EntityArticle;
use App\Models\User;

/**
 * PENJAWAB TUNGGAL untuk "apakah artikel ini boleh tampil ke publik?"
 * (docs/phase4-progress.md §0.1, §0.4). `status` dan `published_at`
 * TIDAK ADA di `EntityArticle::$fillable` — ini satu-satunya jalur
 * yang menulisnya. `ArticleSinglePublisherTest` memindai `api/app/`
 * untuk memastikan tidak ada penulis lain, dalam KEDUA bentuk
 * (`$article->status = ...; save()` dan
 * `EntityArticle::where(...)->update([...])`) — pelajaran Phase 2:
 * pemindai yang hanya mengenal satu bentuk dilewati satu baris di
 * `SubscriptionPolicy` sementara 202 test hijau.
 *
 * Pola `forceFill()->save()` persis `PublicServicePublishingService`
 * (Phase 3) — `update()` akan diam-diam TIDAK menulis apa pun karena
 * guard mass-assignment, jadi `forceFill()` satu-satunya cara yang
 * sah menulis kolom ini.
 */
class EntityArticlePublishingService
{
    public function publish(EntityArticle $article, User $actor): void
    {
        $article->forceFill([
            'status' => 'published',
            'published_at' => now(),
        ])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_article.published',
            subjectType: 'entity_article',
            subjectId: $article->id,
            changes: ['from' => 'draft', 'to' => 'published'],
        );
    }

    /**
     * Mengembalikan artikel ke draft. `published_at` dikosongkan —
     * artikel yang diterbitkan ulang mendapat `published_at` BARU,
     * bukan tanggal terbit pertamanya (beda sengaja dari slug yang
     * tidak pernah berubah: tanggal terbit menjelaskan KAPAN sebuah
     * versi mulai tampil, bukan identitas tautannya).
     */
    public function unpublish(EntityArticle $article, User $actor): void
    {
        $article->forceFill([
            'status' => 'draft',
            'published_at' => null,
        ])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity_article.unpublished',
            subjectType: 'entity_article',
            subjectId: $article->id,
            changes: ['from' => 'published', 'to' => 'draft'],
        );
    }
}
