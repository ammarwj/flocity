<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $invoice = Invoice::factory();

        return [
            'invoice_id' => $invoice,
            'gateway' => 'midtrans',
            // Dioverride di hampir setiap test — `gateway_order_id`
            // WAJIB sama dengan `invoices.number` supaya webhook
            // menemukan barisnya. Lihat `forInvoice()`.
            'gateway_order_id' => 'TEST-ORDER-'.fake()->unique()->numerify('##########'),
            'gateway_transaction_id' => null,
            'payment_type' => null,
            'amount' => 20000,
            'status' => 'pending',
            'fraud_status' => null,
            'paid_at' => null,
            'raw_response' => null,
        ];
    }

    /**
     * Pasangkan ke invoice tertentu, dengan `gateway_order_id` dan
     * `amount` yang KONSISTEN dengan invoice itu — keadaan yang jalur
     * checkout sungguhan hasilkan.
     */
    public function forInvoice(Invoice $invoice): static
    {
        return $this->state(fn () => [
            'invoice_id' => $invoice->id,
            'gateway_order_id' => $invoice->number,
            'amount' => $invoice->amount,
        ]);
    }
}
