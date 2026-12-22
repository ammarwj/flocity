<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\PaymentAdminResource;
use App\Http\Resources\InvoiceResource;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\QueryParam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Daftar seluruh transaksi pembayaran untuk staf platform (PRD §8.6,
 * docs/phase2-progress.md Tahap 7). Gate: `payments.view`, diperiksa
 * manual (pola yang sama dengan `AuditLogController`/`RegionController`
 * — tidak ada sumbu entitas di sini sama sekali, jadi Policy terpisah
 * tidak diperlukan). Middleware `platform.staff` di route group sudah
 * menolak pengelola entitas SEBELUM baris ini dieksekusi.
 *
 * TIDAK ADA endpoint yang mengubah status invoice/payment jadi `paid`
 * di sini maupun di mana pun dalam controller ini — dan itu DISENGAJA.
 * PRD §8.6 melarang admin mengubah `pending` jadi `paid` tanpa bukti
 * sah, dan prosedur bukti sah itu belum ada (lihat
 * docs/phase2-progress.md "Sengaja TIDAK dikerjakan di Phase 2" poin 1,
 * alur refund). Satu-satunya penulis status tetap
 * `PaymentNotificationService` (CLAUDE.md "Pembayaran").
 */
class PaymentController extends Controller
{
    private function authorizeView(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('payments.view')) {
            abort(403, 'Tidak berhak melihat transaksi pembayaran.');
        }
    }

    /**
     * `GET /api/admin/payments` — seluruh transaksi, terbaru dulu.
     * `?status=` menyaring `payments.status` (nilai sama dengan
     * `invoices.status`, docs/erd.md §5).
     */
    public function index(Request $request)
    {
        $this->authorizeView($request);

        $query = Payment::query()->with('invoice.entity')->orderByDesc('created_at');

        if ($status = QueryParam::string($request, 'status')) {
            $query->where('status', $status);
        }

        /*
         * `?q=` mencocokkan identifier yang staf salin dari dashboard
         * Midtrans: order id (`FC_INV_…`, sama dengan nomor invoice) atau
         * transaction id. Cocok sebagian untuk order id supaya potongan
         * nomor cukup; transaction id hanya persis, karena UUID yang
         * terpotong tidak pernah dicari orang. Tidak mencari nama
         * entitas: halaman ini menyelidiki transaksi, bukan direktori.
         */
        if ($q = QueryParam::string($request, 'q')) {
            $q = trim($q);
            $query->where(function ($where) use ($q) {
                $where->where('gateway_order_id', 'ilike', '%'.addcslashes($q, '%_\\').'%')
                    ->orWhere('gateway_transaction_id', $q);
            });
        }

        return PaymentAdminResource::collection($query->paginate(20));
    }

    /**
     * `GET /api/admin/payments/invoices/{ulid}` — lihat SATU invoice
     * lengkap dengan riwayat percobaan bayarnya. Jalur admin terpisah
     * dari `GET /api/invoices/{ulid}` (gate `payments.view`, bukan
     * `InvoicePolicy::view()`) supaya pesan 403-nya konsisten dengan
     * endpoint admin lain di grup ini — bukan penyimpangan, dua
     * konsumen berbeda untuk data yang sama.
     */
    public function showInvoice(Request $request, string $ulid): JsonResponse
    {
        $this->authorizeView($request);

        $invoice = Invoice::where('ulid', $ulid)
            ->with(['entity', 'payments' => fn ($q) => $q->orderByDesc('created_at')])
            ->firstOrFail();

        $data = (new InvoiceResource($invoice))->toArray($request);
        $data['entity'] = PaymentAdminResource::entitySummary($invoice);
        $data['payments'] = PaymentAdminResource::collection($invoice->payments)->toArray($request);

        /*
         * Riwayat kejadian tagihan ini dari `audit_logs`: diterbitkan,
         * lalu tiap notifikasi Midtrans yang diproses. Bentuknya DIPILIH,
         * bukan `changes` mentah: `invoice.issued` menyimpan `entity_id`
         * internal, dan isi `payment_webhooks` (payload, signature) tetap
         * tidak pernah keluar (docs/api-contract.md §5).
         */
        $data['history'] = AuditLog::query()
            ->where('subject_type', 'invoice')
            ->where('subject_id', $invoice->id)
            ->with('actor')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'actor' => $log->actor?->name,
                'actor_type' => $log->actor_type,
                'transaction_status' => $log->changes['transaction_status'] ?? null,
                'fraud_status' => $log->changes['fraud_status'] ?? null,
                'rejected_reason' => $log->changes['rejected_reason'] ?? null,
                'created_at' => $log->created_at,
            ])
            ->all();

        return response()->json(['data' => $data]);
    }
}
