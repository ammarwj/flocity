<?php

namespace Tests\Feature;

use App\Http\Resources\InvoiceResource;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityVerification;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PaymentNotificationService;
use App\Services\PlanConfigurationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 2 Tahap 4b — `POST /api/webhooks/midtrans` lewat HTTP NYATA.
 *
 * Queue dipaksa `sync` di `setUp()` supaya `ProcessPaymentWebhook`
 * berjalan di dalam request dan hasil akhirnya bisa diobservasi tanpa
 * worker.
 *
 * Dipaksa di sini, BUKAN diandalkan dari `phpunit.xml`: variabel
 * `QUEUE_CONNECTION` yang di-set di `docker-compose.yml` MENIMPA blok
 * `<php>` phpunit (env nyata menang atas `<env>` yang tidak
 * `force="true"`), jadi `composer test` di dalam container berjalan
 * dengan `queue.default = database` — job masuk tabel `jobs` dan tidak
 * pernah dijalankan. Temuan ini dilaporkan terpisah; test ini tidak
 * menunggu perbaikannya.
 *
 * Konsekuensinya yang diakui: test ini TIDAK membuktikan job-nya
 * benar-benar ter-dispatch ke queue di production, hanya bahwa ia
 * dipanggil. Satu test terpisah
 * (`test_valid_signature_dispatches_the_processing_job`) memakai
 * `Queue::fake()` untuk menutup celah itu.
 *
 * Pasangan pembanding wajib (docs/phase2-progress.md Tahap 4):
 * notifikasi kembar, tanda tangan valid vs rusak vs valid-untuk-invoice-
 * lain, tiga status Midtrans, `gross_amount` lebih kecil, snapshot.
 */
class MidtransWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA';

    protected function setUp(): void
    {
        parent::setUp();

        // Kunci UJI, bukan kredensial. Tidak ada `MIDTRANS_SERVER_KEY`
        // sungguhan di repo, seeder, maupun test (CLAUDE.md "Keamanan").
        config()->set('midtrans.server_key', self::SERVER_KEY);

        // Lihat docblock class: env container menimpa `phpunit.xml`,
        // jadi `sync` dipaksa di sini.
        config()->set('queue.default', 'sync');
    }

    /**
     * Invoice + payment dalam keadaan yang jalur checkout sungguhan
     * hasilkan: `gateway_order_id` = `invoices.number`, keduanya
     * `pending`.
     *
     * @return array{0: Invoice, 1: Plan, 2: Entity}
     */
    private function pendingInvoice(int $amount = 20000, string $period = 'monthly'): array
    {
        $plan = Plan::factory()->create([
            'name' => 'Paket Uji Berbayar',
            'price_monthly' => $amount,
            'price_yearly' => $amount * 10,
        ]);

        $entity = Entity::factory()->create();

        $invoice = Invoice::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'billing_period_snapshot' => $period,
            'amount' => $amount,
            'status' => 'pending',
        ]);

        Payment::factory()->forInvoice($invoice)->create();

        return [$invoice, $plan, $entity];
    }

    /**
     * Payload Midtrans dengan tanda tangan yang BENAR, dihitung dengan
     * rumus resmi dari nilai-nilai di payload itu sendiri.
     *
     * `gross_amount` dibentuk sebagai `"20000.00"` — PERSIS format yang
     * Midtrans kirim, termasuk desimalnya, karena itu yang masuk hash.
     *
     * @return array<string, mixed>
     */
    private function payload(
        string $orderId,
        string $transactionStatus,
        int $amount,
        ?string $fraudStatus = 'accept',
        string $statusCode = '200',
    ): array {
        $grossAmount = number_format($amount, 2, '.', '');

        $payload = [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => $transactionStatus,
            'transaction_id' => 'trx-'.substr(md5($orderId.$transactionStatus), 0, 16),
            'payment_type' => 'bank_transfer',
            'signature_key' => hash('sha512', $orderId.$statusCode.$grossAmount.self::SERVER_KEY),
        ];

        if ($fraudStatus !== null) {
            $payload['fraud_status'] = $fraudStatus;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function notify(array $payload): TestResponse
    {
        return $this->postJson('/api/webhooks/midtrans', $payload);
    }

    // ---------------------------------------------------------------
    // Idempotensi
    // ---------------------------------------------------------------

    /**
     * NOTIFIKASI KEMBAR (pasangan pembanding utama): kirim notifikasi
     * yang SAMA dua kali → satu aktivasi, satu baris `payments`, satu
     * baris `subscription_history`. Mengirim sekali akan hijau walau
     * idempotensinya tidak ada sama sekali.
     */
    public function test_duplicate_notification_produces_one_activation_one_payment_one_history_row(): void
    {
        [$invoice, $plan, $entity] = $this->pendingInvoice();

        $payload = $this->payload($invoice->number, 'settlement', $invoice->amount);

        $this->notify($payload)->assertOk();
        // Kedua: 200 juga — Midtrans yang menerima 500 akan mengirim
        // lagi, selamanya.
        $this->notify($payload)->assertOk();

        $this->assertSame(1, PaymentWebhook::where('gateway', 'midtrans')->count());
        $this->assertSame(1, Payment::where('gateway_order_id', $invoice->number)->count());
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());
        $this->assertSame(
            1,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Notifikasi kembar menghasilkan dua baris riwayat — idempotensi tidak jalan.'
        );

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame($plan->id, Subscription::where('entity_id', $entity->id)->first()->plan_id);
    }

    /**
     * Variasi yang constraint-nya TIDAK tangkap sendiri: `capture` lalu
     * `settlement` untuk order yang sama (perilaku normal Midtrans untuk
     * kartu). Dua baris `payment_webhooks` berbeda — `transaction_status`
     * beda — jadi idempotensi di sini datang dari "invoice sudah final",
     * bukan dari unique constraint.
     */
    public function test_capture_then_settlement_for_same_order_activates_only_once(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'capture', $invoice->amount, 'accept'))->assertOk();
        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        // Dua baris jejak (benar — keduanya notifikasi berbeda).
        $this->assertSame(2, PaymentWebhook::where('gateway', 'midtrans')->count());

        // Satu aktivasi, satu riwayat.
        $this->assertSame(
            1,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'capture lalu settlement menghasilkan dua aktivasi.'
        );
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());
    }

    /**
     * "Race" dua request untuk notifikasi yang sama.
     *
     * KETERBATASAN YANG DIAKUI: PHPUnit + `RefreshDatabase` berjalan
     * satu proses, satu koneksi, dalam satu transaction — ia TIDAK bisa
     * benar-benar menjalankan dua request bersamaan. Yang test ini
     * buktikan: kalau baris pertama sudah ada, request kedua tidak
     * melempar 500 dan tidak menulis apa pun lagi — yaitu perilaku yang
     * harus terjadi ketika yang kalah balapan sampai ke `INSERT`.
     *
     * Yang hanya bisa dibuktikan dua proses nyata (penyerang paralel
     * sungguhan) diserahkan ke audit `security` dengan dua klien HTTP;
     * dicatat di docs/phase2-progress.md sebagai belum diuji.
     *
     * Yang menegakkan kebenarannya di production bukan test ini,
     * melainkan `UNIQUE (gateway, order_id, transaction_status)` di
     * database — dan itu yang di-assert di sini secara langsung.
     */
    public function test_unique_constraint_is_what_enforces_idempotency_not_an_application_if(): void
    {
        [$invoice] = $this->pendingInvoice();

        $payload = $this->payload($invoice->number, 'settlement', $invoice->amount);
        $this->notify($payload)->assertOk();

        // `INSERT` langsung, melewati controller sepenuhnya: constraint
        // itu sendiri yang menolak, bukan `if` di aplikasi.
        $violated = false;
        try {
            DB::table('payment_webhooks')->insert([
                'gateway' => 'midtrans',
                'order_id' => $invoice->number,
                'transaction_status' => 'settlement',
                'signature_key' => 'apa-saja',
                'payload' => json_encode($payload),
                'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            $violated = $e->getCode() === '23505';
        }

        $this->assertTrue(
            $violated,
            'UNIQUE (gateway, order_id, transaction_status) tidak ada — idempotensi bergantung pada `if` aplikasi yang bisa dilewati balapan.'
        );
    }

    // ---------------------------------------------------------------
    // Tanda tangan
    // ---------------------------------------------------------------

    /**
     * Tanda tangan VALID vs DIRUSAK SATU KARAKTER. Hanya menguji yang
     * valid akan hijau walau verifier selalu `return true`.
     */
    public function test_tampered_signature_is_rejected_while_valid_one_is_processed(): void
    {
        [$invoiceA] = $this->pendingInvoice();
        [$invoiceB] = $this->pendingInvoice();

        $tampered = $this->payload($invoiceA->number, 'settlement', $invoiceA->amount);
        // Satu karakter diubah.
        $tampered['signature_key'][0] = $tampered['signature_key'][0] === 'a' ? 'b' : 'a';

        $rejected = $this->notify($tampered);
        $rejected->assertStatus(403);
        $this->assertNotSame(200, $rejected->status(), 'Tanda tangan palsu dibalas 200.');

        // Invoice A TIDAK tersentuh, langganan TIDAK aktif.
        $this->assertSame('pending', $invoiceA->fresh()->status);
        $this->assertSame(0, Subscription::count());

        // Jejak audit TETAP tersimpan — tapi di `gateway` terpisah
        // supaya ia tidak menempati kunci idempotensi jalur yang sah.
        $this->assertSame(1, PaymentWebhook::where('gateway', 'midtrans_unverified')->count());
        $this->assertSame(0, PaymentWebhook::where('gateway', 'midtrans')->count());

        // PEMBANDING: tanda tangan yang BENAR pada invoice lain diproses.
        $this->notify($this->payload($invoiceB->number, 'settlement', $invoiceB->amount))->assertOk();
        $this->assertSame('paid', $invoiceB->fresh()->status);
    }

    /**
     * Tanda tangan yang VALID untuk invoice LAIN (ganti `order_id` saja)
     * → ditolak. Varian ketiga yang §0.6 wajibkan: hash mencakup
     * `order_id`, jadi memindahkan tanda tangan antar-order tidak bisa.
     */
    public function test_signature_valid_for_another_invoice_is_rejected(): void
    {
        [$invoiceA] = $this->pendingInvoice(20000);
        [$invoiceB] = $this->pendingInvoice(20000);

        // Tanda tangan dihitung untuk invoice A, tapi `order_id`
        // ditukar ke invoice B. Nominalnya SAMA, jadi yang membedakan
        // hanya `order_id` di dalam hash.
        $forged = $this->payload($invoiceA->number, 'settlement', 20000);
        $forged['order_id'] = $invoiceB->number;

        $this->notify($forged)->assertStatus(403);

        $this->assertSame('pending', $invoiceA->fresh()->status);
        $this->assertSame('pending', $invoiceB->fresh()->status);
        $this->assertSame(0, Subscription::count());
    }

    /**
     * Notifikasi palsu yang tiba LEBIH DULU tidak boleh memblokir
     * notifikasi SAH yang menyusul untuk order + status yang sama.
     *
     * Ini alasan baris tak terverifikasi disimpan dengan `gateway`
     * terpisah: kalau ia menempati kunci `UNIQUE (gateway, order_id,
     * transaction_status)` milik `midtrans`, penyerang hanya perlu
     * mengirim satu payload karangan lebih dulu untuk membuat pelanggan
     * membayar tanpa pernah mendapat langganannya.
     */
    public function test_forged_notification_arriving_first_does_not_block_the_genuine_one(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $forged = $this->payload($invoice->number, 'settlement', $invoice->amount);
        $forged['signature_key'] = str_repeat('0', 128);

        $this->notify($forged)->assertStatus(403);

        // Notifikasi SAH untuk order + status yang sama, sesudahnya.
        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());
    }

    /**
     * `signature_key` yang hilang sama sekali → ditolak, bukan
     * diloloskan. Pola bug yang SUDAH terjadi di Phase 1 pada header
     * `Origin` yang hilang (CLAUDE.md).
     */
    public function test_missing_signature_key_is_rejected(): void
    {
        [$invoice] = $this->pendingInvoice();

        $payload = $this->payload($invoice->number, 'settlement', $invoice->amount);
        unset($payload['signature_key']);

        $this->notify($payload)->assertStatus(403);
        $this->assertSame('pending', $invoice->fresh()->status);
    }

    /**
     * Lingkungan TANPA `MIDTRANS_SERVER_KEY` menolak semua notifikasi,
     * bukan menerima semuanya — kunci kosong berarti penyerang bisa
     * menghitung tanda tangannya sendiri.
     */
    public function test_empty_server_key_rejects_everything(): void
    {
        [$invoice] = $this->pendingInvoice();
        $payload = $this->payload($invoice->number, 'settlement', $invoice->amount);

        config()->set('midtrans.server_key', '');

        $this->notify($payload)->assertStatus(403);
        $this->assertSame('pending', $invoice->fresh()->status);
    }

    // ---------------------------------------------------------------
    // Pemetaan status — tiga status, tiga hasil berbeda
    // ---------------------------------------------------------------

    public function test_settlement_activates_subscription(): void
    {
        [$invoice, $plan, $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);

        $subscription = Subscription::where('entity_id', $entity->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('monthly', $subscription->billing_period);

        $payment = Payment::where('gateway_order_id', $invoice->number)->firstOrFail();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('bank_transfer', $payment->payment_type);
        // Payload penuh tersimpan untuk audit.
        $this->assertSame('settlement', $payment->raw_response['transaction_status']);
    }

    /**
     * Awalan nomor pindah dari `INV-` ke `FC_INV_` (merchant dipakai
     * bersama flo-event). Pembanding: invoice LAMA berawalan `INV-` yang
     * masih pending saat rilis tetap harus lunas lewat webhook, sama
     * seperti invoice baru. Kalau suatu hari webhook menyaring awalan,
     * test ini yang merah, bukan pembeli yang uangnya tertahan.
     */
    public function test_legacy_inv_number_and_new_fc_inv_number_both_settle(): void
    {
        [$legacy, , $legacyEntity] = $this->pendingInvoice();
        $legacy->update(['number' => 'INV-202612-LEGACY0001']);
        Payment::where('invoice_id', $legacy->id)->update(['gateway_order_id' => 'INV-202612-LEGACY0001']);

        [$current, , $currentEntity] = $this->pendingInvoice();
        $current->update(['number' => Invoice::NUMBER_PREFIX.'202612_CURRENT001']);
        Payment::where('invoice_id', $current->id)->update(['gateway_order_id' => $current->number]);

        $this->notify($this->payload($legacy->number, 'settlement', $legacy->amount))->assertOk();
        $this->notify($this->payload($current->number, 'settlement', $current->amount))->assertOk();

        $this->assertSame('paid', $legacy->fresh()->status);
        $this->assertSame('paid', $current->fresh()->status);
        $this->assertSame(1, Subscription::where('entity_id', $legacyEntity->id)->count());
        $this->assertSame(1, Subscription::where('entity_id', $currentEntity->id)->count());
    }

    /**
     * `capture` + `fraud_status = 'challenge'` → TIDAK aktif, menunggu.
     * Menguji `settlement` saja akan hijau walau pemetaan statusnya
     * `else { activate(); }`.
     */
    public function test_capture_with_fraud_challenge_does_not_activate(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'capture', $invoice->amount, 'challenge'))->assertOk();

        $this->assertSame('pending', $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(
            0,
            Subscription::where('entity_id', $entity->id)->count(),
            'capture + fraud challenge mengaktifkan langganan.'
        );

        $payment = Payment::where('gateway_order_id', $invoice->number)->firstOrFail();
        $this->assertSame('pending', $payment->status);
        // Fakta "sedang ditinjau fraud" hidup di kolomnya sendiri.
        $this->assertSame('challenge', $payment->fraud_status);
    }

    public function test_expire_marks_invoice_expired_and_does_not_activate(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'expire', $invoice->amount, null))->assertOk();

        $this->assertSame('expired', $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, Subscription::where('entity_id', $entity->id)->count());
        $this->assertSame('expired', Payment::where('gateway_order_id', $invoice->number)->first()->status);
    }

    public function test_deny_and_cancel_map_to_failed(): void
    {
        [$denied] = $this->pendingInvoice();
        [$cancelled] = $this->pendingInvoice();

        $this->notify($this->payload($denied->number, 'deny', $denied->amount, 'deny'))->assertOk();
        $this->notify($this->payload($cancelled->number, 'cancel', $cancelled->amount, null))->assertOk();

        $this->assertSame('failed', $denied->fresh()->status);
        $this->assertSame('failed', $cancelled->fresh()->status);
        $this->assertSame(0, Subscription::count());
    }

    public function test_pending_stays_pending_and_refund_maps_to_refunded(): void
    {
        [$pending] = $this->pendingInvoice();
        [$refunded] = $this->pendingInvoice();

        $this->notify($this->payload($pending->number, 'pending', $pending->amount, null))->assertOk();
        $this->assertSame('pending', $pending->fresh()->status);

        $this->notify($this->payload($refunded->number, 'refund', $refunded->amount, null))->assertOk();
        $this->assertSame('refunded', $refunded->fresh()->status);
        // Refund tidak memicu apa pun lain — alur refund sengaja tidak
        // dikerjakan Phase 2 (ERD §14 poin 7).
        $this->assertSame(0, Subscription::count());
    }

    /**
     * Status yang TIDAK dikenal tidak ditelan diam-diam DAN tidak
     * mengubah status apa pun. `else { activate(); }` akan membuat test
     * ini merah.
     */
    public function test_unknown_transaction_status_changes_nothing(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'status_karangan', $invoice->amount, null))->assertOk();

        $this->assertSame('pending', $invoice->fresh()->status);
        $this->assertSame(0, Subscription::where('entity_id', $entity->id)->count());
        $this->assertSame('pending', Payment::where('gateway_order_id', $invoice->number)->first()->status);

        // Barisnya TETAP tersimpan sebagai jejak.
        $this->assertSame(1, PaymentWebhook::where('gateway', 'midtrans')->count());
    }

    // ---------------------------------------------------------------
    // Nominal: payload tidak pernah jadi sumber angka
    // ---------------------------------------------------------------

    /**
     * KEBIJAKAN (laporan Tahap 4): `gross_amount` lebih KECIL dari
     * `invoices.amount` → DITOLAK, status `failed`, langganan TIDAK
     * aktif, dan selisihnya tercatat.
     *
     * Yang TIDAK boleh, dan itu inti test ini: aktivasi memakai angka
     * payload.
     */
    public function test_gross_amount_smaller_than_invoice_is_rejected_and_logged(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice(100000);

        // Tanda tangan VALID untuk nominal 1000 — penyerang yang punya
        // server key tidak diasumsikan; ini mensimulasikan order yang
        // dibuat di luar jalur checkout kita.
        $this->notify($this->payload($invoice->number, 'settlement', 1000))->assertOk();

        $this->assertSame('failed', $invoice->fresh()->status);
        $this->assertSame(
            0,
            Subscription::where('entity_id', $entity->id)->count(),
            'Pembayaran kurang bayar mengaktifkan langganan.'
        );

        // `payments.amount` TETAP nominal invoice — tidak pernah
        // ditimpa angka payload.
        $payment = Payment::where('gateway_order_id', $invoice->number)->firstOrFail();
        $this->assertSame(100000, $payment->amount);

        // Selisih tercatat di audit log.
        $log = AuditLog::where('action', 'payment.failed')->firstOrFail();
        $this->assertSame('gross_amount_kurang_dari_invoice', $log->changes['rejected_reason']);
        $this->assertSame(1000, $log->changes['payload_amount']);
        $this->assertSame(100000, $log->changes['invoice_amount']);
    }

    /**
     * `gross_amount` dengan desimal `"20000.00"` yang SAH diterima —
     * pembanding test di atas. Kalau verifier meng-cast `gross_amount`
     * ke int sebelum menghitung hash, test ini merah sementara test
     * "ditolak" tetap hijau.
     */
    public function test_decimal_gross_amount_string_is_hashed_verbatim(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice(20000);

        $payload = $this->payload($invoice->number, 'settlement', 20000);
        $this->assertSame('20000.00', $payload['gross_amount'], 'Payload uji tidak lagi memakai format desimal Midtrans.');

        $this->notify($payload)->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());
    }

    /**
     * Paket & nominal yang diaktifkan berasal dari INVOICE, bukan dari
     * payload. Payload menumpangkan `plan_id`/`amount` karangan ke paket
     * mahal; yang aktif tetap paket invoice.
     */
    public function test_plan_and_amount_come_from_invoice_not_payload(): void
    {
        [$invoice, $plan, $entity] = $this->pendingInvoice(20000);
        $expensive = Plan::factory()->create(['name' => 'Paket Mahal', 'price_monthly' => 999000]);

        $payload = $this->payload($invoice->number, 'settlement', 20000);
        $payload['plan_id'] = $expensive->id;
        $payload['plan_name'] = $expensive->name;
        $payload['amount'] = 999000;

        $this->notify($payload)->assertOk();

        $subscription = Subscription::where('entity_id', $entity->id)->firstOrFail();
        $this->assertSame($plan->id, $subscription->plan_id, 'Paket yang diaktifkan datang dari payload.');
        $this->assertSame(20000, $invoice->fresh()->amount);
        $this->assertSame('Paket Uji Berbayar', $invoice->fresh()->plan_name_snapshot);
    }

    /**
     * `order_id` yang TIDAK kita kenal (tanda tangan valid, invoice
     * karangan) → 200, tidak ada yang dibuat. Balasan 200 disengaja: ini
     * bukan serangan, dan 500 akan membuat Midtrans mengirim lagi
     * selamanya.
     */
    public function test_unknown_order_id_creates_nothing(): void
    {
        $this->notify($this->payload('INV-999999-TIDAKADA', 'settlement', 20000))->assertOk();

        $this->assertSame(0, Payment::count());
        $this->assertSame(0, Subscription::count());
        $this->assertSame(1, PaymentWebhook::where('gateway', 'midtrans')->count());
    }

    /**
     * Payload tanpa `order_id`/`transaction_status` sama sekali → 422,
     * dan TIDAK disimpan (tanpa kunci idempotensi, barisnya hanya akan
     * jadi tempat sampah yang bisa diisi siapa saja dari internet).
     */
    public function test_unrecognizable_payload_is_rejected_without_being_stored(): void
    {
        $this->notify(['halo' => 'dunia'])->assertStatus(422);

        $this->assertSame(0, PaymentWebhook::count());
    }

    // ---------------------------------------------------------------
    // Snapshot & audit
    // ---------------------------------------------------------------

    /**
     * SNAPSHOT (PRD §2.2 aturan 10): bayar, lalu ubah `price_monthly`
     * paket lewat endpoint admin Tahap 3, lalu render ulang invoice lama
     * → `amount` dan nama paket TIDAK berubah. Invoice yang dirender
     * lewat join akan ikut berubah tanpa ada test lain yang merah.
     */
    public function test_changing_plan_price_after_payment_does_not_change_the_paid_invoice(): void
    {
        [$invoice, $plan] = $this->pendingInvoice(50000);

        $this->notify($this->payload($invoice->number, 'settlement', 50000))->assertOk();
        $this->assertSame('paid', $invoice->fresh()->status);

        // Admin menaikkan harga paket lewat service yang endpoint admin
        // Tahap 3 pakai (satu-satunya penulis `plans`).
        app(PlanConfigurationService::class)->updatePlan(
            User::factory()->create(),
            $plan,
            ['price_monthly' => 500000, 'name' => 'Paket Berganti Nama']
        );

        $rendered = (new InvoiceResource($invoice->fresh()))
            ->toArray(request());

        $this->assertSame(50000, $rendered['amount'], 'Nominal invoice lama berubah saat harga paket naik.');
        $this->assertSame('Paket Uji Berbayar', $rendered['plan_name'], 'Nama paket di invoice lama ikut berganti.');
    }

    /**
     * Audit log pembayaran WAJIB beraktor (`system`, karena webhook) —
     * log tanpa aktor tidak berguna saat insiden (CLAUDE.md).
     */
    public function test_payment_and_activation_are_audited_as_system_actor(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $paymentLog = AuditLog::where('action', 'payment.paid')->firstOrFail();
        $this->assertNull($paymentLog->actor_id);
        $this->assertSame('system', $paymentLog->actor_type);
        $this->assertSame('invoice', $paymentLog->subject_type);
        $this->assertSame($invoice->id, $paymentLog->subject_id);

        $activationLog = AuditLog::where('action', 'subscription.activated')->firstOrFail();
        $this->assertSame('system', $activationLog->actor_type);
        $this->assertSame($entity->id, $activationLog->subject_id);
    }

    /**
     * `payment_webhooks.processed_at` terisi sesudah diproses. Baris
     * ber-`processed_at` NULL yang bertahan adalah alarm, bukan keadaan
     * normal.
     */
    public function test_processed_at_is_stamped_after_processing(): void
    {
        [$invoice] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $this->assertNotNull(PaymentWebhook::where('gateway', 'midtrans')->firstOrFail()->processed_at);

        // Tanda tangan tidak valid: TIDAK diproses, jadi TIDAK
        // ber-`processed_at`.
        [$other] = $this->pendingInvoice();
        $forged = $this->payload($other->number, 'settlement', $other->amount);
        $forged['signature_key'] = str_repeat('f', 128);
        $this->notify($forged)->assertStatus(403);

        $this->assertNull(
            PaymentWebhook::where('gateway', 'midtrans_unverified')->firstOrFail()->processed_at
        );
    }

    /**
     * Pemrosesan benar-benar didelegasikan ke QUEUE, bukan dijalankan
     * sinkron di controller. `QUEUE_CONNECTION=sync` di test membuat
     * seluruh test lain di file ini tidak bisa membedakan keduanya —
     * ini yang menutup celah itu.
     */
    public function test_valid_signature_dispatches_the_processing_job(): void
    {
        Queue::fake();

        [$invoice] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        Queue::assertPushed(ProcessPaymentWebhook::class);

        // Tanda tangan palsu TIDAK dispatch apa pun.
        $forged = $this->payload($invoice->number, 'capture', $invoice->amount);
        $forged['signature_key'] = str_repeat('e', 128);
        $this->notify($forged)->assertStatus(403);

        Queue::assertPushed(ProcessPaymentWebhook::class, 1);
    }

    /**
     * Job yang di-RETRY queue sesudah barisnya diproses tidak menulis
     * aktivasi kedua.
     */
    public function test_retried_job_does_not_activate_twice(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $webhook = PaymentWebhook::where('gateway', 'midtrans')->firstOrFail();

        // Jalankan job-nya lagi, persis seperti queue me-retry.
        app(ProcessPaymentWebhook::class, ['webhookId' => $webhook->id])
            ->handle(app(PaymentNotificationService::class));

        $this->assertSame(
            1,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Job yang di-retry menulis baris riwayat kedua.'
        );
    }

    /**
     * Job TIDAK memanggil service lagi untuk baris yang sudah
     * ber-`processed_at`.
     *
     * TEMUAN yang membuat test ini ada: mengosongkan guard
     * `processed_at` di `ProcessPaymentWebhook` TIDAK memerahkan satu
     * test pun (sabotase dijalankan 2026-12-09, 201 test tetap hijau).
     * Penyebabnya lapis kedua di `PaymentNotificationService` (invoice
     * yang sudah final tidak ditulis ulang) menyerap akibatnya, jadi
     * hasil akhirnya benar sementara guard pertamanya bisa dihapus tanpa
     * ada yang tahu.
     *
     * Dua lapis itu memang disengaja, dan keduanya perlu: baris webhook
     * bisa ber-`processed_at` NULL justru ketika transaction sebelumnya
     * gagal di tengah (di situ lapis kedua yang bekerja), dan invoice
     * bisa belum final ketika notifikasi `pending` di-retry (di situ
     * lapis pertama yang bekerja). Test ini mengikat lapis PERTAMA
     * secara langsung, lewat perilakunya — "tidak memanggil" — bukan
     * lewat akibat yang lapis kedua juga hasilkan.
     */
    public function test_job_skips_already_processed_rows_without_calling_the_service(): void
    {
        [$invoice] = $this->pendingInvoice();

        // Notifikasi `pending`: diproses, TAPI invoice-nya tidak jadi
        // final — jadi lapis kedua TIDAK akan menghentikan apa pun di
        // sini, dan satu-satunya yang bisa adalah guard `processed_at`.
        $this->notify($this->payload($invoice->number, 'pending', $invoice->amount, null))->assertOk();

        $webhook = PaymentWebhook::where('gateway', 'midtrans')->firstOrFail();
        $this->assertNotNull($webhook->processed_at);
        $this->assertSame('pending', $invoice->fresh()->status);

        $spy = \Mockery::mock(PaymentNotificationService::class);
        $spy->shouldNotReceive('handle');

        (new ProcessPaymentWebhook($webhook->id))->handle($spy);

        // PEMBANDING: baris yang BELUM diproses memang diteruskan ke
        // service. Tanpa ini, assert di atas hijau walau job-nya tidak
        // pernah memanggil apa pun dalam keadaan apa pun.
        $fresh = PaymentWebhook::create([
            'gateway' => 'midtrans',
            'order_id' => $invoice->number,
            'transaction_status' => 'settlement',
            'signature_key' => 'apa-saja',
            'payload' => $this->payload($invoice->number, 'settlement', $invoice->amount),
        ]);

        $called = \Mockery::mock(PaymentNotificationService::class);
        $called->shouldReceive('handle')->once();

        (new ProcessPaymentWebhook($fresh->id))->handle($called);
    }

    /**
     * Pembayaran TIDAK PERNAH mengubah status verifikasi (PRD §8.4).
     * Premium ≠ Verified — pembandingnya ada di
     * `VerifiedNotPurchasableProbeTest`; di sini diuji lewat jalur
     * pembayaran sungguhan.
     */
    public function test_payment_does_not_change_verification_status(): void
    {
        [$invoice, , $entity] = $this->pendingInvoice();

        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'unverified',
            'submitted_at' => now(),
        ]);

        $payload = $this->payload($invoice->number, 'settlement', $invoice->amount);
        // Field verifikasi yang menumpang di payload.
        $payload['verification_status'] = 'verified';

        $this->notify($payload)->assertOk();

        // PEMBANDING: pembayarannya memang berhasil.
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());

        $this->assertSame(
            'unverified',
            $verification->fresh()->status,
            'Pembayaran mengubah status verifikasi — Verified jadi bisa dibeli.'
        );
    }

    /**
     * `renewal` vs `upgrade` di `subscription_history.reason`: paket
     * SAMA → `renewal`, paket BEDA → `upgrade`. Menguji satu arah akan
     * hijau walau keduanya dicatat sama.
     */
    public function test_history_reason_distinguishes_renewal_from_plan_change(): void
    {
        [$first, $plan, $entity] = $this->pendingInvoice(20000);

        $this->notify($this->payload($first->number, 'settlement', 20000))->assertOk();

        $rows = DB::table('subscription_history')->where('entity_id', $entity->id)->get();
        $this->assertCount(1, $rows);
        // Langganan pertama: belum ada paket sebelumnya.
        $this->assertSame('upgrade', $rows[0]->reason);
        $this->assertNull($rows[0]->from_plan_id);

        // Bayar lagi paket YANG SAMA → renewal.
        $renewal = Invoice::factory()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'amount' => 20000,
            'status' => 'pending',
        ]);
        Payment::factory()->forInvoice($renewal)->create();

        $this->notify($this->payload($renewal->number, 'settlement', 20000))->assertOk();

        $reasons = DB::table('subscription_history')
            ->where('entity_id', $entity->id)
            ->orderBy('id')
            ->pluck('reason')
            ->all();

        $this->assertSame(['upgrade', 'renewal'], $reasons);

        // Satu baris `subscriptions` sepanjang waktu — riwayatnya di
        // tabel history, bukan baris tambahan.
        $this->assertSame(1, Subscription::where('entity_id', $entity->id)->count());
    }

    /**
     * Aktivasi membersihkan `scheduled_plan_id`. Tanpa ini, pelanggan
     * yang menjadwalkan turun paket lalu membayar paket lain tetap
     * diturunkan saat periode berakhir — ia membayar, lalu kehilangan
     * (docs/phase2-progress.md Tahap 5).
     */
    public function test_activation_clears_scheduled_downgrade(): void
    {
        [$invoice, $plan, $entity] = $this->pendingInvoice();
        $cheaper = Plan::factory()->create(['price_monthly' => 1]);

        Subscription::factory()->active()->create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'scheduled_plan_id' => $cheaper->id,
        ]);

        $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount))->assertOk();

        $this->assertNull(
            Subscription::where('entity_id', $entity->id)->firstOrFail()->scheduled_plan_id,
            'Downgrade terjadwal tetap hidup sesudah pembayaran baru — pelanggan membayar lalu kehilangan.'
        );
    }

    /**
     * Rute webhook PUBLIK: dapat diakses tanpa token. Pembandingnya ada
     * di `PublicRouteNoGuardTest`.
     */
    public function test_webhook_route_requires_no_token(): void
    {
        [$invoice] = $this->pendingInvoice();

        // Tanpa header `Authorization` sama sekali.
        $response = $this->notify($this->payload($invoice->number, 'settlement', $invoice->amount));

        $response->assertOk();
        $this->assertNotSame(401, $response->status());
    }
}
