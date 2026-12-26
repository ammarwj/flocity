<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ERD §5 `payments`. Keadaan TERKINI satu percobaan bayar; notifikasi
 * mentahnya hidup di `payment_webhooks`.
 *
 * `raw_response` ada di `$fillable` karena `PaymentNotificationService`
 * menuliskannya, TAPI ia tidak pernah ikut ke response API — tidak ada
 * Resource yang menyebutnya, dan tidak ada controller yang mengembalikan
 * model ini apa adanya (docs/api-contract.md §5).
 */
class Payment extends Model
{
    use HasFactory, HasUlid;

    protected $fillable = [
        'ulid',
        'invoice_id',
        'gateway',
        'gateway_order_id',
        'gateway_transaction_id',
        'payment_type',
        'amount',
        'status',
        'fraud_status',
        'paid_at',
        'raw_response',
    ];

    /** `payment_type` Midtrans → nama yang dikenali pembeli. */
    private const TYPE_LABELS = [
        'bank_transfer' => 'Transfer bank (virtual account)',
        'echannel' => 'Mandiri Bill Payment',
        'permata' => 'Transfer bank (virtual account)',
        'qris' => 'QRIS',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'credit_card' => 'Kartu kredit',
    ];

    /** `null` = metode belum dipilih. */
    public static function typeLabel(?string $type): ?string
    {
        return $type ? (self::TYPE_LABELS[$type] ?? 'Pembayaran online') : null;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
