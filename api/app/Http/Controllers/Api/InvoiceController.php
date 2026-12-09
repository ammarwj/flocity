<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Entity;
use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Invoice entitas, READ-ONLY (docs/phase2-progress.md Tahap 7). Tidak
 * ada `store`/`update`/`destroy` di controller ini — satu-satunya
 * penulis `invoices` tetap `InvoiceService` (penerbitan) dan
 * `PaymentNotificationService` (status), keduanya di luar HTTP (CLAUDE.md
 * "Pembayaran" — "pembayaran berhasil hanya karena webhook
 * terverifikasi").
 *
 * Gate lewat `InvoicePolicy` (lihat docblock class itu untuk dua jalan
 * masuk: pengelola entitas vs staf platform ber-`payments.view`).
 */
class InvoiceController extends Controller
{
    /**
     * Pola resolve manual yang sama dengan `SubscriptionController`/
     * `EntityMediaController`: grup rute ini memakai `{ulid}`, sementara
     * `Entity::getRouteKeyName()` menjawab `slug`.
     */
    private function resolveEntity(string $ulid): Entity
    {
        return Entity::where('ulid', $ulid)->firstOrFail();
    }

    /**
     * `GET /api/entities/{ulid}/invoices` — daftar invoice SATU
     * entitas, terbaru dulu. Hanya pengelola berizin di entitas itu
     * (bukan staf platform — mereka memakai `GET /api/admin/payments`).
     */
    public function index(Request $request, string $ulid)
    {
        $entity = $this->resolveEntity($ulid);

        if (! $request->user()?->can('viewAnyInvoicesForEntity', $entity)) {
            abort(403, 'Tidak berhak melihat invoice entitas ini.');
        }

        $invoices = Invoice::where('entity_id', $entity->id)
            ->orderByDesc('issued_at')
            ->paginate(20);

        return InvoiceResource::collection($invoices);
    }

    /**
     * `GET /api/invoices/{ulid}` — detail satu invoice. Identifier
     * `ulid`, bukan PK auto-increment (CLAUDE.md "Slug, QR Code, dan
     * URL publik").
     */
    public function show(string $ulid)
    {
        $invoice = Invoice::where('ulid', $ulid)->firstOrFail();

        $this->authorize('view', $invoice);

        return new InvoiceResource($invoice);
    }
}
