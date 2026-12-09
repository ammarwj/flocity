<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PaymentNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Audit keamanan Tahap 4 (`security`, 2026-12-09) — bentuk payload yang
 * Midtrans tidak akan pernah kirim, tapi penyerang bisa.
 *
 * `MidtransWebhookTest` menguji notifikasi yang BENTUKNYA benar: setiap
 * field string, setiap tipe seperti yang Midtrans kirim. Test di sini
 * menguji yang lain — field bertipe array/objek, dan dua proses yang
 * memproses notifikasi berbeda untuk satu invoice secara bersamaan.
 * Keduanya ditemukan lewat serangan HTTP nyata terhadap container dev,
 * bukan lewat membaca kode.
 */
class MidtransWebhookHostileInputTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('midtrans.server_key', self::SERVER_KEY);
        config()->set('queue.default', 'sync');
    }

    /**
     * @return array{0: Invoice, 1: Entity}
     */
    private function pendingInvoice(int $amount = 20000): array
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
            'billing_period_snapshot' => 'monthly',
            'amount' => $amount,
            'status' => 'pending',
        ]);

        Payment::factory()->forInvoice($invoice)->create();

        return [$invoice, $entity];
    }

    /**
     * Field notifikasi yang datang sebagai ARRAY, bukan string.
     *
     * Ditemukan lewat serangan nyata: `{"order_id":["x"], …}` membalas
     * **500** dengan `"Array to string conversion"` plus seluruh stack
     * trace berisi path absolut aplikasi dan daftar middleware
     * (`APP_DEBUG=true` di dev). Lima field dicoba satu per satu —
     * masing-masing adalah satu `(string)` cast di controller.
     *
     * Yang benar: 422 "tidak dikenali", sama seperti payload tanpa
     * `order_id`, dan TANPA menyimpan baris. Satu request berisi array
     * bukan notifikasi Midtrans dalam bentuk apa pun.
     *
     * Pembandingnya ada di `MidtransWebhookTest`: payload yang
     * BENTUKNYA benar tetap diproses — jadi kalau test ini hijau, itu
     * bukan karena controller menolak semua hal.
     */
    public function test_array_valued_fields_are_rejected_as_unrecognizable_not_500(): void
    {
        [$invoice] = $this->pendingInvoice();

        $fields = ['order_id', 'status_code', 'gross_amount', 'transaction_status', 'signature_key'];

        foreach ($fields as $field) {
            $payload = [
                'order_id' => $invoice->number,
                'status_code' => '200',
                'gross_amount' => '20000.00',
                'transaction_status' => 'settlement',
                'signature_key' => str_repeat('a', 128),
            ];

            $payload[$field] = ['nested' => 'array'];

            $response = $this->postJson('/api/webhooks/midtrans', $payload);

            $this->assertSame(
                422,
                $response->status(),
                "Field `{$field}` bertipe array tidak ditolak 422 (status: {$response->status()})."
            );

            $this->assertStringNotContainsString(
                'Array to string conversion',
                $response->getContent(),
                "Balasan untuk `{$field}` bertipe array membocorkan error internal PHP."
            );
        }

        // Tidak satu pun baris tersimpan: payload bertipe salah tidak
        // punya kunci idempotensi yang bisa dipercaya.
        $this->assertSame(0, PaymentWebhook::count(), 'Payload bertipe salah tersimpan ke payment_webhooks.');

        // Invoice tidak tersentuh.
        $this->assertSame('pending', $invoice->fresh()->status);
    }

    /**
     * Objek JSON bersarang di `order_id` juga tidak boleh jadi 500.
     * Bentuk yang sama dengan di atas, tapi lewat `postJson` dengan
     * objek, bukan list — PHP memetakan keduanya ke array, dan yang
     * dibuktikan di sini adalah penolakannya tidak bergantung pada
     * bentuk arraynya.
     */
    public function test_nested_object_payload_is_rejected_without_500(): void
    {
        $response = $this->postJson('/api/webhooks/midtrans', [
            'order_id' => ['a' => ['b' => 'c']],
            'status_code' => '200',
            'gross_amount' => '1.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'x',
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, PaymentWebhook::count());
    }

    /**
     * Payload raksasa tidak disimpan.
     *
     * Baris bertanda tangan TIDAK VALID memang disimpan dengan sengaja
     * (jejak audit, ERD §5) — dan itu berarti tabel `payment_webhooks`
     * bisa ditulis siapa pun di internet, 60 baris per menit. Terbukti
     * lewat serangan nyata 2026-12-09: satu request 2 MB tersimpan utuh
     * ke `jsonb`.
     *
     * Notifikasi Midtrans sungguhan ~1 KB, jadi batas 64 KB tidak
     * menyentuh jalur yang sah. Pembandingnya: payload normal di test
     * lain tetap tersimpan.
     */
    public function test_oversized_payload_is_rejected_and_not_stored(): void
    {
        $response = $this->postJson('/api/webhooks/midtrans', [
            'order_id' => 'BESAR-1',
            'status_code' => '200',
            'gross_amount' => '1.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'x',
            'sampah' => str_repeat('A', 200_000),
        ]);

        $response->assertStatus(422);

        $this->assertSame(
            0,
            PaymentWebhook::where('order_id', 'BESAR-1')->count(),
            'Payload 200 KB tersimpan ke payment_webhooks — tabel jejak audit bisa diisi siapa saja sampai disk penuh.'
        );
    }

    /**
     * DUA NOTIFIKASI BERBEDA UNTUK SATU INVOICE, DIPROSES BERSAMAAN.
     *
     * `capture` dan `settlement` untuk order yang sama adalah dua baris
     * `payment_webhooks` yang SAH — kunci idempotensinya
     * (`gateway, order_id, transaction_status`) memang berbeda, jadi
     * keduanya tersimpan dan dua job ter-dispatch. Itu benar.
     *
     * Yang TIDAK benar: kedua job memetakan status ke `paid`, dan guard
     * "invoice sudah final" dibaca dengan `SELECT` tanpa lock. Dua
     * proses yang membaca `status = 'pending'` bersamaan sama-sama lolos
     * guard, dan hasilnya DUA aktivasi serta DUA baris
     * `subscription_history` untuk satu pembayaran.
     *
     * Dibuktikan di container dev dengan dua proses PHP nyata yang
     * disinkronkan lewat file barrier: `subscription_history` naik dua
     * baris untuk satu invoice.
     *
     * Test ini tidak bisa menjalankan dua proses (satu koneksi, satu
     * transaction `RefreshDatabase`), jadi ia mereproduksi keadaan yang
     * SAMA dari arah lain: panggil service dua kali dengan baris
     * webhook berbeda, dengan invoice yang dibaca kedua pemanggilan
     * masih `pending` — persis apa yang dua proses paralel lihat. Tanpa
     * lock baris, pemanggilan kedua akan mengaktifkan ulang.
     */
    public function test_two_distinct_notifications_for_one_invoice_activate_only_once(): void
    {
        [$invoice, $entity] = $this->pendingInvoice();

        $rows = [];

        foreach (['capture', 'settlement'] as $status) {
            $rows[] = PaymentWebhook::create([
                'gateway' => 'midtrans',
                'order_id' => $invoice->number,
                'transaction_status' => $status,
                'signature_key' => str_repeat('b', 128),
                'payload' => [
                    'order_id' => $invoice->number,
                    'status_code' => '200',
                    'gross_amount' => number_format($invoice->amount, 2, '.', ''),
                    'transaction_status' => $status,
                    'fraud_status' => 'accept',
                ],
            ]);
        }

        $service = app(PaymentNotificationService::class);

        // Kedua pemanggilan memakai instance `Invoice` yang dibaca
        // SEBELUM pemanggilan pertama menulis — itulah yang dua proses
        // paralel punya, dan itulah yang guard tanpa lock lewatkan.
        foreach ($rows as $row) {
            $service->handle((array) $row->payload, $row->id);
        }

        $this->assertSame(
            1,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Satu pembayaran menghasilkan lebih dari satu baris subscription_history.'
        );

        $this->assertSame(
            1,
            Subscription::where('entity_id', $entity->id)->count(),
            'Lebih dari satu baris subscriptions untuk satu entitas.'
        );

        $this->assertSame(
            1,
            Payment::where('gateway_order_id', $invoice->number)->count(),
            'Satu order menghasilkan lebih dari satu baris payments.'
        );
    }

    /**
     * BARIS INVOICE BENAR-BENAR DI-LOCK sebelum statusnya diputuskan.
     *
     * Test di atas (`…activate_only_once`) TIDAK mengikat lock-nya, dan
     * itu dibuktikan dengan sabotase: `lockForUpdate()` bisa dihapus
     * total dan ia tetap hijau, karena dalam SATU proses pemanggilan
     * kedua membaca invoice yang sudah `paid` dari database dan berhenti
     * di guard tanpa-lock di `handle()`. Yang lock ini cegah hanya
     * terjadi dengan DUA koneksi, dan PHPUnit (`RefreshDatabase`, satu
     * transaction) tidak bisa membuatnya.
     *
     * Jadi lock diikat lewat PERILAKUNYA, bukan lewat akibatnya: query
     * yang dijalankan harus berisi `SELECT … FOR UPDATE` atas
     * `invoices`. Satu assert, satu alasan gagal — dan sabotase
     * `lockForUpdate()` memerahkan tepat test ini.
     *
     * Bukti bahwa akibatnya memang ada: dua proses PHP nyata di
     * container dev, disinkronkan lewat file barrier, menghasilkan DUA
     * baris `subscription_history` sebelum lock ini dan SATU sesudahnya
     * (audit keamanan 2026-12-09).
     */
    public function test_invoice_row_is_locked_before_its_status_is_decided(): void
    {
        [$invoice] = $this->pendingInvoice();

        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        app(PaymentNotificationService::class)->handle([
            'order_id' => $invoice->number,
            'status_code' => '200',
            'gross_amount' => number_format($invoice->amount, 2, '.', ''),
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ]);

        $locking = array_values(array_filter(
            $queries,
            fn (string $sql): bool => str_contains($sql, 'for update')
                && str_contains($sql, '"invoices"')
        ));

        $this->assertNotEmpty(
            $locking,
            'Status invoice diputuskan tanpa `SELECT … FOR UPDATE` — dua worker queue yang memproses '
            .'`capture` dan `settlement` untuk satu order akan sama-sama melihat `pending` dan mengaktifkan dua kali.'
        );

        // Pembanding: pembayarannya memang diproses, jadi assert di atas
        // bukan hijau karena `handle()` berhenti lebih awal.
        $this->assertSame('paid', $invoice->fresh()->status);
    }
}
