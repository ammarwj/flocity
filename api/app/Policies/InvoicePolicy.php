<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Gate invoice entitas (docs/phase2-progress.md Tahap 7). Dua jalan
 * masuk yang SAMA-SAMA sah, sama pola dengan "data formulir hanya untuk
 * pengelola berizin" (CLAUDE.md "Keamanan") diterapkan ke uang:
 *
 *   1. Pengelola `entity.subscription.manage` DI ENTITAS invoice itu
 *      sendiri — sumbu entitas, sama persis gate `SubscriptionPolicy`.
 *   2. Staf platform ber-`payments.view` — sumbu platform, PRD §8.6.
 *
 * TIDAK ADA `before()` yang meloloskan staf platform ber-`entities.manage`:
 * beda dari `EntityMediaPolicy`, invoice adalah data UANG, dan wewenang
 * moderasi entitas bukan wewenang melihat tagihannya (sejalan
 * `SubscriptionPolicy::subscribe()` yang sengaja tanpa `before()` juga).
 * Satu-satunya jalan platform masuk adalah `payments.view` yang eksplisit.
 */
class InvoicePolicy
{
    /**
     * Daftar invoice SATU entitas (`GET /entities/{ulid}/invoices`).
     * Sumbu entitas saja — staf platform yang mau melihat seluruh
     * transaksi memakai `GET /api/admin/payments`, bukan endpoint ini
     * (docs/api-contract.md §6, akan ditambahkan).
     */
    public function viewAnyForEntity(User $user, $entity): bool
    {
        return $user->hasEntityPermission($entity, 'entity.subscription.manage');
    }

    /**
     * Detail satu invoice (`GET /invoices/{ulid}`). Dua jalan masuk —
     * lihat docblock class.
     */
    public function view(User $user, Invoice $invoice): bool
    {
        if ($user->hasPlatformPermission('payments.view')) {
            return true;
        }

        return $user->hasEntityPermission($invoice->entity, 'entity.subscription.manage');
    }
}
