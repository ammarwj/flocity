<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDiscountCodeRequest;
use App\Http\Requests\Admin\UpdateDiscountCodeRequest;
use App\Http\Resources\Admin\AdminDiscountCodeResource;
use App\Models\AuditLog;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kode diskon checkout paket (keputusan user 2026-12-23). Gate
 * `discount_codes.manage`, yang SENGAJA tidak ada di lantai role `admin`:
 * kode diskon adalah keputusan harga, jadi sesudah deploy hanya super
 * admin yang punya sampai izinnya diberikan per-anggota (pola `ads.*`).
 *
 * Tidak ada DELETE. Kode yang sudah dipakai direferensikan invoice
 * (`RESTRICT`), dan kode yang belum dipakai cukup dimatikan
 * (`is_active = false`). `code` tidak bisa diubah sesudah dibuat: ia
 * sudah dibagikan ke pembeli.
 *
 * Mengubah besar potongan tidak mengubah invoice yang sudah terbit:
 * invoice menyimpan snapshot kode dan nominal potongannya.
 */
class DiscountCodeController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        $codes = $this->withUsage(DiscountCode::query())
            ->with('plans:id,ulid,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        return AdminDiscountCodeResource::collection($codes);
    }

    public function show(Request $request, DiscountCode $discountCode): JsonResponse
    {
        $this->authorizeManage($request);

        $code = $this->withUsage(DiscountCode::whereKey($discountCode->id))
            ->with('plans:id,ulid,name')
            ->firstOrFail();

        /*
         * Pemakaian: invoice ber-kode ini, terbaru dulu. Hanya kolom
         * snapshot invoice + nama entitas, tidak ada data pembeli.
         */
        $redemptions = Invoice::where('discount_code_id', $code->id)
            ->with('entity:id,ulid,name,slug')
            ->latest('issued_at')
            ->limit(100)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'invoice' => [
                    'id' => $invoice->ulid,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'plan_name' => $invoice->plan_name_snapshot,
                    'billing_period' => $invoice->billing_period_snapshot,
                    'amount' => $invoice->amount,
                    'discount_amount' => $invoice->discount_amount,
                    'issued_at' => $invoice->issued_at,
                    'paid_at' => $invoice->paid_at,
                ],
                'entity' => $invoice->entity === null ? null : [
                    'id' => $invoice->entity->ulid,
                    'name' => $invoice->entity->name,
                    'slug' => $invoice->entity->slug,
                ],
            ]);

        return response()->json([
            'data' => (new AdminDiscountCodeResource($code))->resolve($request),
            'redemptions' => $redemptions,
        ]);
    }

    public function store(StoreDiscountCodeRequest $request)
    {
        $this->authorizeManage($request);

        $code = DB::transaction(function () use ($request): DiscountCode {
            $code = DiscountCode::create([
                'code' => $request->string('code')->toString(),
                'created_by' => $request->user()->id,
                'is_active' => $request->boolean('is_active', true),
            ] + $request->safe()->only(['description', 'type', 'value', 'billing_period', 'max_redemptions', 'starts_at', 'ends_at']));

            $code->plans()->sync($this->planIds($request->validated('plans', [])));

            AuditLog::record(
                actorId: $request->user()->id,
                actorType: 'user',
                action: 'discount_code.created',
                subjectType: 'discount_code',
                subjectId: $code->id,
                changes: $this->auditShape($code->fresh('plans')),
            );

            return $code;
        });

        return (new AdminDiscountCodeResource($this->reload($code)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateDiscountCodeRequest $request, DiscountCode $discountCode)
    {
        $this->authorizeManage($request);

        DB::transaction(function () use ($request, $discountCode): void {
            $before = $this->auditShape($discountCode->load('plans'));

            $discountCode->update($request->safe()->only([
                'description', 'type', 'value', 'billing_period', 'max_redemptions', 'starts_at', 'ends_at', 'is_active',
            ]));

            if ($request->has('plans')) {
                $discountCode->plans()->sync($this->planIds($request->validated('plans', [])));
            }

            AuditLog::record(
                actorId: $request->user()->id,
                actorType: 'user',
                action: 'discount_code.updated',
                subjectType: 'discount_code',
                subjectId: $discountCode->id,
                changes: ['before' => $before, 'after' => $this->auditShape($discountCode->fresh('plans'))],
            );
        });

        return new AdminDiscountCodeResource($this->reload($discountCode));
    }

    private function withUsage(Builder $query): Builder
    {
        return $query->withCount([
            'invoices as redeemed_count' => fn (Builder $q) => $q->where('status', 'paid')
                ->select(DB::raw('count(distinct entity_id)')),
            'invoices as held_count' => fn (Builder $q) => $q->where('status', 'pending')
                ->where('due_at', '>', now())
                ->select(DB::raw('count(distinct entity_id)')),
        ]);
    }

    private function reload(DiscountCode $code): DiscountCode
    {
        return $this->withUsage(DiscountCode::whereKey($code->id))->with('plans:id,ulid,name')->firstOrFail();
    }

    /**
     * @param  list<string>  $ulids
     * @return list<int>
     */
    private function planIds(array $ulids): array
    {
        return Plan::whereIn('ulid', $ulids)->pluck('id')->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function auditShape(DiscountCode $code): array
    {
        return [
            'code' => $code->code,
            'type' => $code->type,
            'value' => $code->value,
            'billing_period' => $code->billing_period,
            'max_redemptions' => $code->max_redemptions,
            'starts_at' => $code->starts_at?->toIso8601String(),
            'ends_at' => $code->ends_at?->toIso8601String(),
            'is_active' => $code->is_active,
            'plans' => $code->plans->pluck('name')->sort()->values()->all(),
        ];
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPlatformPermission('discount_codes.manage')) {
            abort(403, 'Tidak berhak mengelola kode diskon.');
        }
    }
}
