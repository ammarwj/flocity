<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Invarian CLAUDE.md: **pembayaran berhasil hanya karena webhook
 * terverifikasi.** Satu-satunya penulis status pembayaran adalah
 * `PaymentNotificationService` (docs/phase2-progress.md §0.5).
 *
 * Test ini MEMBACA KODE, bukan menjalankannya — pola yang sama dengan
 * `VerifiedNotPurchasableProbeTest::test_only_one_writer_of_verification_status_exists`,
 * dan pola itu sudah terbukti menangkap sesuatu di Phase 1. Yang
 * ditangkap di sini adalah jalur BARU yang ditambahkan nanti tanpa
 * sadar: endpoint admin "tandai sudah bayar", halaman sukses yang
 * menulis sendiri, atau job rekonsiliasi yang menebak.
 *
 * Tidak butuh database — sengaja tanpa `RefreshDatabase`.
 */
class PaymentStatusSingleWriterTest extends TestCase
{
    /**
     * Berkas yang BOLEH menulis status pembayaran. Daftar ini bukan
     * konfigurasi yang bisa dilonggarkan sambil lewat: menambah nama di
     * sini adalah keputusan arsitektur, dan ia harus bisa dijelaskan di
     * review.
     */
    private const ALLOWED_WRITERS = [
        'Services/PaymentNotificationService.php',
        /*
         * Keputusan user 2026-12-23: kode diskon yang menutup SELURUH
         * tagihan mengaktifkan paket tanpa Midtrans. Penulis kedua yang
         * disengaja, hanya untuk invoice bernominal 0 ber-kode diskon
         * (lihat docblock-nya); bukan jalur "tandai sudah bayar" untuk
         * uang yang belum terlihat.
         */
        'Services/ZeroAmountSettlementService.php',
    ];

    /**
     * Diperiksa per STATEMENT, bukan per baris.
     *
     * Per-baris TIDAK cukup, dan itu dibuktikan saat test ini ditulis:
     * penulis sesungguhnya memakai array multi-baris
     * (`$invoice->update([` … `'status' => $status,` … `]);`), jadi
     * pemindai per-baris melaporkan NOL penulis dan assert-nya hijau
     * karena alasan yang salah. Pemindai yang tidak pernah cocok dengan
     * apa pun adalah pemindai yang akan melewatkan endpoint admin
     * "tandai sudah bayar" yang ditambahkan enam bulan dari sekarang.
     *
     * Per-berkas juga tidak cukup — terlalu longgar: `InvoiceService`
     * menyebut `invoices` dan memanggil `create()`, dan itu sah.
     */
    public function test_only_one_writer_of_paid_payment_status_exists(): void
    {
        $appPath = base_path('app');
        $writers = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace($appPath.'/', '', $file->getPathname());

            if ($this->codeWritesFinalPaymentStatus(file_get_contents($file->getPathname()))) {
                $writers[] = $relative;
            }
        }

        sort($writers);

        $this->assertSame(
            self::ALLOWED_WRITERS,
            $writers,
            'Ada penulis status pembayaran di luar PaymentNotificationService: '.implode(', ', $writers)
        );
    }

    /**
     * Apakah kode ini punya STATEMENT yang menulis `status` ke
     * `invoices`/`payments`?
     *
     * Yang dicari: pemanggilan tulis pada `$invoice`/`$payment`/
     * `Invoice::`/`Payment::`/`DB::table('invoices'|'payments')` yang
     * ARGUMEN-nya menyebut `status`. Argumen multi-baris ikut.
     *
     * Dicocokkan ke penulisan `status` secara umum, bukan hanya ke
     * literal `'paid'`: endpoint yang menulis `$request->status` tanpa
     * literal apa pun adalah justru bentuk paling berbahaya, dan
     * pemindai yang hanya mencari `'paid'` akan melewatkannya.
     * `InvoiceService` dan controller checkout lolos karena keduanya
     * menulis lewat `Invoice::create()`/`Payment::create()` dengan
     * `'status' => 'pending'` — dan itu sengaja TIDAK dikecualikan di
     * pola, melainkan diakui di daftar `ALLOWED_WRITERS` kalau
     * tertangkap, supaya pengecualiannya terlihat di review.
     */
    private function codeWritesFinalPaymentStatus(string $code): bool
    {
        $flat = $this->stripCommentsAndFlatten($code);

        $patterns = [
            // $invoice->update([... 'status' => <nilai> ]) / ->forceFill / ->fill
            '/\$(?:invoice|payment)\w*\s*->\s*(?:update|forceFill|fill)\s*\((?:(?!\)\s*;).)*?[\'"]status[\'"]\s*=>\s*(\S+?)\s*[,\]]/i',
            // Invoice::create([... 'status' => <nilai>]) / Payment::updateOrCreate(...)
            '/\b(?:Invoice|Payment)\s*::\s*(?:create|updateOrCreate|insert|upsert)\s*\((?:(?!\)\s*;).)*?[\'"]status[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            /*
             * Invoice::where(…)->update([... 'status' => <nilai>]) —
             * TANPA variabel `$invoice` di mana pun.
             *
             * Bentuk ini LOLOS dari ketiga pola lain, dan itu dibuktikan
             * saat audit keamanan 2026-12-09 menyabotase
             * `SubscriptionPolicy::subscribe()` dengan satu baris
             * `Invoice::where('entity_id', $entity->id)->update(['status' => 'paid'])`:
             * seluruh 202 test tetap HIJAU. Pemindai yang tidak menangkap
             * cara paling ringkas menulis status adalah pemindai yang
             * memberi rasa aman tanpa menjaga apa pun.
             */
            '/\b(?:Invoice|Payment)\s*::\s*(?:where\w*|query|find\w*)\s*\((?:(?!;).)*?->\s*(?:update|upsert)\s*\((?:(?!;).)*?[\'"]status[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            // DB::table('invoices')->...->update([... 'status' => <nilai>])
            '/[\'"](?:invoices|payments)[\'"]\s*\)(?:(?!;).)*?->\s*(?:update|insert|upsert)\s*\((?:(?!;).)*?[\'"]status[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            /*
             * Literal `'paid'`/`'refunded'` lewat penerima APA PUN. Dua
             * nilai itu hanya dipakai status pembayaran di aplikasi ini
             * (langganan memakai active/grace/expired), jadi nama
             * variabel tidak boleh jadi jalan keluar. Ditambahkan
             * 2026-12-23: `$locked->update(['status' => 'paid'])` lolos
             * dari semua pola di atas karena variabelnya tidak bernama
             * `$invoice`.
             */
            '/(?:->|::)\s*(?:update|forceFill|fill|create|updateOrCreate|insert|upsert)\s*\((?:(?!;).)*?[\'"]status[\'"]\s*=>\s*([\'"](?:paid|refunded)[\'"])/',
            // Penugasan properti langsung: $invoice->status = <nilai>
            '/\$(?:invoice|payment)\w*\s*->\s*status\s*=\s*([^=;]+?)\s*;/i',
        ];

        foreach ($patterns as $pattern) {
            if (! preg_match_all($pattern, $flat, $matches)) {
                continue;
            }

            foreach ($matches[1] as $value) {
                /*
                 * `'pending'` LITERAL tidak dihitung sebagai penulis
                 * status pembayaran: itu keadaan AWAL yang
                 * `InvoiceService` dan controller checkout sah
                 * menuliskannya, bukan keputusan bahwa uang sudah masuk.
                 *
                 * Apa pun yang LAIN dihitung — termasuk variabel
                 * (`$status`, `$request->status`). Variabel adalah
                 * justru bentuk paling berbahaya, karena endpoint admin
                 * "tandai sudah bayar" akan terlihat seperti itu, dan
                 * pemindai yang hanya mencari literal `'paid'` akan
                 * melewatkannya.
                 */
                if (trim($value, '\'"') !== 'pending' || ! preg_match('/^[\'"]/', $value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Buang komentar/docblock lewat `token_get_all()` — bukan regex —
     * supaya docblock yang MENJELASKAN invarian ini (dan ada di banyak
     * berkas, termasuk migration dan model) tidak ikut ditandai sebagai
     * kode. Lalu ratakan baris baru jadi spasi, supaya satu statement
     * multi-baris bisa dicocokkan satu regex.
     */
    private function stripCommentsAndFlatten(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= ' ';

                    continue;
                }

                $out .= $token[1];

                continue;
            }

            $out .= $token;
        }

        return preg_replace('/\s+/', ' ', $out);
    }

    /**
     * Pembanding yang membuat test di atas bermakna: polanya memang
     * MENANDAI kode yang menulis status final.
     *
     * Tanpa test ini, regex yang tidak pernah cocok dengan apa pun akan
     * membuat test di atas hijau selamanya — termasuk saat seseorang
     * menambahkan endpoint admin "tandai sudah bayar".
     */
    public function test_the_detector_actually_flags_a_writer(): void
    {
        $samples = [
            "        \$invoice->update(['status' => 'paid']);",
            "        \$payment->update(['status' => 'failed', 'paid_at' => null]);",
            "        Invoice::create(['status' => 'paid']);",
            "        DB::table('invoices')->where('id', 1)->update(['status' => 'paid']);",
            "        \$invoice->status = 'paid';",
            /*
             * Bentuk yang versi pertama pemindai ini LEWATKAN, terbukti
             * lewat sabotase nyata: satu baris di sebuah Policy yang
             * tidak pernah menyebut `$invoice`.
             */
            "        Invoice::where('entity_id', \$entity->id)->update(['status' => 'paid']);",
            "        Payment::whereKey(1)->update(['status' => \$status]);",
            // Penerima yang tidak bernama $invoice/$payment (2026-12-23).
            "        \$locked->update(['status' => 'paid', 'paid_at' => now()]);",
            "        \$row->forceFill(['status' => 'refunded'])->save();",
        ];

        foreach ($samples as $sample) {
            $this->assertTrue(
                $this->codeWritesFinalPaymentStatus("<?php\n".$sample),
                "Pola tidak menandai penulis yang jelas: {$sample}"
            );
        }

        /*
         * Bentuk MULTI-BARIS — ini yang paling penting di sini.
         * Pemindai per-baris versi pertama test ini melaporkan NOL
         * penulis justru karena penulis sesungguhnya berbentuk seperti
         * ini, dan assert-nya hijau karena alasan yang salah.
         */
        $multiline = <<<'PHP'
        <?php
        $invoice->update([
            'status' => $status,
            'paid_at' => $paidAt,
        ]);
        PHP;

        $this->assertTrue(
            $this->codeWritesFinalPaymentStatus($multiline),
            'Pola tidak menandai penulisan status berbentuk array multi-baris.'
        );

        // Variabel (tanpa literal apa pun) WAJIB ikut tertandai — itu
        // bentuk yang endpoint admin "tandai sudah bayar" akan punya.
        $this->assertTrue(
            $this->codeWritesFinalPaymentStatus(
                "<?php\n\$invoice->update(['status' => \$request->status]);"
            ),
            'Penulisan status dari variabel tidak tertandai.'
        );

        // Dan TIDAK menandai PEMBACAAN status, penulisan `'pending'`
        // awal, maupun docblock yang membicarakannya.
        $benign = [
            "        if (\$invoice->status === 'paid') {",
            "        \$this->assertSame('paid', \$invoice->status);",
            '        $paid = $invoice->status;',
            "        \$invoice = Invoice::create(['status' => 'pending', 'amount' => 1]);",
        ];

        foreach ($benign as $sample) {
            $this->assertFalse(
                $this->codeWritesFinalPaymentStatus("<?php\n".$sample),
                "Pola menandai baris yang sah sebagai penulis: {$sample}"
            );
        }

        $docblock = <<<'PHP'
        <?php
        /**
         * Satu-satunya penulis $invoice->status = 'paid' adalah
         * PaymentNotificationService.
         */
        class Contoh {}
        PHP;

        $this->assertFalse(
            $this->codeWritesFinalPaymentStatus($docblock),
            'Docblock yang membicarakan invarian ini ditandai sebagai kode penulis.'
        );
    }

    /**
     * `SubscriptionActivationService` adalah satu-satunya penulis
     * `subscriptions`/`subscription_history` di konteks PEMBAYARAN.
     * Pembandingnya `VerifiedNotPurchasableProbeTest` (verifikasi); ini
     * sumbu yang lain.
     *
     * Phase 2 Tahap 5: `SubscriptionChangeService` ikut masuk daftar yang
     * diizinkan — ia SATU-SATUNYA penulis perubahan paket DI LUAR
     * konteks pembayaran (downgrade/cancel terjadwal, tanpa invoice/Snap
     * sama sekali, lihat docblock-nya). Dua class, dua konteks berbeda,
     * keduanya tetap satu-satunya di konteks masing-masing — bukan dua
     * pembaca satu aturan yang sama.
     *
     * Phase 2 Tahap 6: `ExpireSubscriptions` ikut masuk daftar —
     * konteks SCHEDULER (grace/expired/penerapan `scheduled_plan_id`),
     * konteks ketiga yang berbeda lagi dari pembayaran dan
     * downgrade/cancel manual.
     */
    public function test_only_one_writer_of_subscription_rows_in_payment_context(): void
    {
        $appPath = base_path('app');
        $writers = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace($appPath.'/', '', $file->getPathname());
            $code = file_get_contents($file->getPathname());

            foreach (preg_split('/\R/', $code) as $line) {
                if (preg_match('/^\s*(\*|\/\/|#)/', $line)) {
                    continue;
                }

                $writes =
                    preg_match('/Subscription::\s*(create|updateOrCreate|insert|upsert)\s*\(/', $line)
                    || preg_match('/\$subscription\w*\s*->\s*(update|forceFill|save|fill)\s*\(/i', $line)
                    || preg_match('/[\'"]subscription_history[\'"]\s*\)\s*->.*(insert|update|upsert)/', $line)
                    || preg_match('/[\'"]subscriptions[\'"]\s*\)\s*->.*(insert|update|upsert)/', $line);

                if ($writes) {
                    $writers[] = $relative;
                    break;
                }
            }
        }

        sort($writers);

        $this->assertSame(
            [
                'Console/Commands/ExpireSubscriptions.php',
                'Services/SubscriptionActivationService.php',
                'Services/SubscriptionChangeService.php',
            ],
            $writers,
            'Ada penulis langganan di luar daftar yang diizinkan: '.implode(', ', $writers)
        );
    }
}
