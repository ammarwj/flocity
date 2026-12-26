<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoicePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `POST /api/invoices/{ulid}/payment`: lanjutkan atau ganti metode bayar.
 *
 * Gate-nya `subscribe` (izin langganan di entitas invoice), BUKAN
 * `InvoicePolicy::view`: staf platform ber-`payments.view` boleh membaca
 * tagihan, tetapi membatalkan dan menerbitkannya bukan urusan mereka.
 *
 * `invoice` di balasan bisa BERBEDA dari yang diminta (invoice pengganti).
 */
class InvoicePaymentController extends Controller
{
    public function store(Request $request, string $ulid, InvoicePaymentService $payments): JsonResponse
    {
        $invoice = Invoice::where('ulid', $ulid)->firstOrFail();

        $this->authorize('subscribe', $invoice->entity);

        $result = $payments->reopen($request->user(), $invoice);

        return response()->json(['data' => [
            'snap_token' => $result['snap_token'],
            'redirect_url' => $result['redirect_url'],
            'settled' => $result['snap_token'] === null,
            'invoice' => new InvoiceResource($result['invoice']),
        ]]);
    }
}
