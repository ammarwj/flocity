<?php

namespace App\Http\Requests\Subscription;

use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Checkout langganan satu entitas (docs/phase2-progress.md Tahap 4).
 *
 * Paket dirujuk lewat `ulid`, BUKAN primary key auto-increment
 * (CLAUDE.md "jangan bocorkan auto-increment id di URL publik" — dan
 * body request adalah permukaan yang sama). `exists` juga menyaring
 * `is_active`: paket yang admin matikan tidak boleh bisa dibeli hanya
 * karena klien masih menyimpan ulid-nya dari halaman harga yang lama.
 *
 * Nominal TIDAK PERNAH datang dari sini. Tidak ada field `amount`,
 * `price`, maupun `gross_amount` — harga dibaca `InvoiceService` dari
 * `plans` saat penerbitan. Field harga di body checkout adalah cara
 * paling langsung untuk membeli paket Premium seharga seribu rupiah.
 */
class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate sesungguhnya: SubscriptionPolicy::subscribe(), dicek di controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan' => [
                'required',
                'string',
                Rule::exists('plans', 'ulid')->where('is_active', true),
            ],
            'billing_period' => ['required', 'string', 'in:monthly,yearly'],
            // Kode diskon (2026-12-23). Hanya teks kode; nominal potongan
            // tetap dihitung server dari baris `discount_codes`.
            'discount_code' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plan.required' => 'Pilih paket yang ingin dibeli.',
            'plan.exists' => 'Paket yang dipilih tidak tersedia.',
            'billing_period.required' => 'Pilih periode pembayaran.',
            'billing_period.in' => 'Periode pembayaran harus bulanan atau tahunan.',
            'discount_code.string' => 'Kode diskon tidak ditemukan atau sudah tidak berlaku.',
            'discount_code.max' => 'Kode diskon tidak ditemukan atau sudah tidak berlaku.',
        ];
    }

    /**
     * Paket bernominal NOL (atau periode yang harganya belum diisi
     * admin) tidak bisa di-checkout.
     *
     * Ditemukan audit keamanan 2026-12-09 lewat serangan nyata: checkout
     * paket gratis membalas **500** berisi pesan mentah SDK Midtrans
     * (`gross_amount must be greater than or equal to 0.01`) plus stack
     * trace berisi path `vendor/`, dan meninggalkan invoice `pending`
     * bernominal 0 yang tidak akan pernah bisa dibayar. Keadaan yang
     * sama bisa dibuat admin tanpa melanggar apa pun: `price_yearly`
     * nullable, jadi paket berbayar bulanan bisa belum punya harga
     * tahunan.
     *
     * Ditolak lewat NOMINAL, bukan lewat nama/slug paket — nama paket
     * tidak pernah ada di dalam kode (CLAUDE.md "tidak ada nama paket di
     * dalam kode"). Konsekuensinya benar dengan sendirinya: paket Free
     * memang tidak dibeli, ia keadaan default.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $plan = Plan::where('ulid', (string) $this->input('plan'))->first();

                if ($plan === null) {
                    return;
                }

                $amount = $this->input('billing_period') === 'yearly'
                    ? $plan->price_yearly
                    : $plan->price_monthly;

                if ((int) ($amount ?? 0) <= 0) {
                    $validator->errors()->add(
                        'billing_period',
                        'Paket ini tidak memerlukan pembayaran untuk periode tersebut.'
                    );
                }
            },
        ];
    }
}
