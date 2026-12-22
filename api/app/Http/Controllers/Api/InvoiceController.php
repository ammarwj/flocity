<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Entity;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

    /**
     * `GET /api/invoices/{ulid}/pdf` — unduh invoice sebagai PDF.
     * Gate SAMA dengan `show()`, `InvoicePolicy::view()` — endpoint ini
     * tidak membuat pertanyaan wewenang baru, hanya format balasan
     * yang berbeda (keputusan user 2026-12-10, menutup
     * docs/phase2-progress.md Tahap 7 poin 2).
     *
     * Blade hanya membaca kolom `_snapshot` yang sama dengan
     * `InvoiceResource` (lihat docblock `Invoice` model) — PDF lama
     * tidak berubah saat admin menaikkan harga paket (PRD §2.2 aturan
     * 10). Nama entitas (`$invoice->entity->name`) aman ditampilkan
     * karena bukan data harga; email/telepon pemilik dan
     * `payments.raw_response` TIDAK dikirim ke view.
     *
     * Non-JSON KEDUA di Flocity Phase 1–2 setelah QR Code
     * (`EntityQrController`) — pola balas body biner yang sama:
     * `response($bytes, 200, ['Content-Type' => ...])`, bukan
     * `Pdf::download()` langsung sebagai return value.
     */
    public function downloadPdf(string $ulid): Response
    {
        $invoice = Invoice::where('ulid', $ulid)->firstOrFail();

        $this->authorize('view', $invoice);

        $statusLabels = [
            'pending' => 'Menunggu pembayaran',
            'paid' => 'Lunas',
            'failed' => 'Gagal',
            'expired' => 'Kedaluwarsa',
            'refunded' => 'Dikembalikan',
        ];

        /*
         * Hanya `payment_type` dari baris `payments` yang lunas, dipetakan
         * ke nama yang dikenali pembeli. `raw_response` (nomor VA, dsb.)
         * sengaja tidak dibaca, lihat docblock di atas.
         */
        $paymentTypeLabels = [
            'bank_transfer' => 'Transfer bank (virtual account)',
            'echannel' => 'Mandiri Bill Payment',
            'permata' => 'Transfer bank (virtual account)',
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'credit_card' => 'Kartu kredit',
        ];
        $paidType = $invoice->status === 'paid'
            ? $invoice->payments()->where('status', 'paid')->latest('paid_at')->value('payment_type')
            : null;

        $bytes = Pdf::setOption(['defaultFont' => 'DejaVu Sans'])
            ->loadView('pdf.invoice', [
                'invoice' => $invoice,
                'statusLabel' => $statusLabels[$invoice->status] ?? $invoice->status,
                'billingPeriodLabel' => $invoice->billing_period_snapshot === 'yearly' ? 'tahunan' : 'bulanan',
                'paymentMethodLabel' => $paidType ? ($paymentTypeLabels[$paidType] ?? 'Pembayaran online') : null,
                'paidAtShort' => $invoice->paid_at?->locale('id')->translatedFormat('d M Y'),
                'periodStartShort' => $invoice->period_start?->locale('id')->translatedFormat('d M Y'),
                'periodEndShort' => $invoice->period_end?->locale('id')->translatedFormat('d M Y'),
                'amountFormatted' => 'Rp'.number_format((float) $invoice->amount, 0, ',', '.'),
                'listPriceFormatted' => ($invoice->credit_amount > 0 || $invoice->discount_amount > 0) && $invoice->list_price_snapshot !== null
                    ? 'Rp'.number_format((float) $invoice->list_price_snapshot, 0, ',', '.')
                    : null,
                'discountFormatted' => $invoice->discount_amount > 0
                    ? '-Rp'.number_format((float) $invoice->discount_amount, 0, ',', '.')
                    : null,
                // Rp0 karena kode diskon: lunas tanpa baris `payments`.
                'settledByDiscount' => $invoice->status === 'paid' && $invoice->amount === 0 && $invoice->discount_amount > 0,
                'creditFormatted' => $invoice->credit_amount > 0
                    ? '-Rp'.number_format((float) $invoice->credit_amount, 0, ',', '.')
                    : null,
                'issuedAtFormatted' => $invoice->issued_at?->locale('id')->translatedFormat('d F Y'),
                'dueAtFormatted' => $invoice->due_at?->locale('id')->translatedFormat('d F Y'),
                'paidAtFormatted' => $invoice->paid_at?->locale('id')->translatedFormat('d F Y'),
            ])
            // `compress => 0`: stream PDF tidak di-deflate, supaya teks
            // (nominal, status) tetap bisa dicari langsung di raw bytes
            // — dipakai `InvoicePdfTest` untuk assert snapshot tanpa
            // menambah dependency parser PDF baru.
            ->output(['compress' => 0]);

        return response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->number.'.pdf"',
        ]);
    }
}
