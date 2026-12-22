<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD §5 `invoices`. Model penyimpan data saja — ia TIDAK punya method
 * yang menjawab "boleh dibayar?" atau "aktifkan". Penerbitan dijawab
 * `InvoiceService`, perubahan status dijawab
 * `PaymentNotificationService`, aktivasi dijawab
 * `SubscriptionActivationService`. Tiga pertanyaan, tiga penjawab, nol
 * di model ini.
 *
 * Relasi `plan()` ada untuk jejak saja (`ON DELETE SET NULL`).
 * `InvoiceResource` membaca kolom `_snapshot`, TIDAK PERNAH relasi ini
 * — invoice yang dirender lewat join ke `plans` berubah saat admin
 * menaikkan harga, dan tidak ada test yang merah (PRD §2.2 aturan 10).
 */
class Invoice extends Model
{
    use HasFactory, HasUlid;

    /**
     * Awalan nomor invoice, yang juga menjadi `order_id` Midtrans. "FC"
     * menandai asal Flocity: akun merchant Midtrans dipakai bersama
     * flo-event (CLAUDE.md "Pembayaran"), dan awalan `INV` saja bisa
     * bertabrakan dengan nomor milik flo-event. Invoice lama berawalan
     * `INV-` tetap sah; webhook mencocokkan nomor persis, bukan awalan.
     */
    public const NUMBER_PREFIX = 'FC_INV_';

    protected $fillable = [
        'ulid',
        'number',
        'entity_id',
        'user_id',
        'plan_id',
        'plan_name_snapshot',
        'billing_period_snapshot',
        'amount',
        'list_price_snapshot',
        'credit_amount',
        'credit_description_snapshot',
        'discount_code_id',
        'discount_code_snapshot',
        'discount_amount',
        'status',
        'period_start',
        'period_end',
        'issued_at',
        'due_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'list_price_snapshot' => 'integer',
            'credit_amount' => 'integer',
            'discount_amount' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
