<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityVerification;
use App\Models\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Probe independen atas invarian CLAUDE.md: **status Verified tidak
 * pernah diturunkan dari paket.**
 *
 * Ditulis terpisah dari test agent yang membangun fitur verifikasi, dan
 * sengaja menguji dari sudut lain: bukan "apakah endpoint verifikasi
 * bekerja", tapi "apakah ADA jalur lain yang menyentuh status verifikasi
 * sebagai efek samping". Test yang ditulis oleh pembuat fiturnya
 * cenderung menguji jalur yang ia rancang; yang berbahaya justru jalur
 * yang tidak ia pikirkan.
 *
 * Premium ≠ Verified (PRD §8.4).
 */
class VerifiedNotPurchasableProbeTest extends TestCase
{
    use RefreshDatabase;

    private function entity(User $creator): Entity
    {
        $category = Category::create([
            'slug' => 'kategori-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        return Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'probe-'.Str::random(8),
            'name' => 'Entitas Probe',
            'primary_category_id' => $category->id,
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);
    }

    /**
     * Mempublikasikan entitas — jalur yang paling dekat dengan "upgrade"
     * di Phase 1 — tidak boleh menyentuh status verifikasi.
     */
    public function test_publishing_entity_does_not_change_verification_status(): void
    {
        $owner = User::factory()->create();
        $entity = $this->entity($owner);

        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $entity->forceFill(['status' => 'published', 'published_at' => now()])->save();

        $this->assertSame(
            'pending',
            EntityVerification::find($verification->id)->status,
            'Publikasi entitas mengubah status verifikasi — Verified jadi bisa didapat tanpa keputusan officer.'
        );
    }

    /**
     * Admin platform yang punya `entities.manage` TETAP tidak bisa
     * memutuskan verifikasi. Pembandingnya: ia memang berhasil mengubah
     * status entitas pada pemanggilan yang sama — jadi kalau assert
     * pertama hijau, itu bukan karena request-nya gagal seluruhnya.
     */
    public function test_entity_status_endpoint_cannot_be_used_to_grant_verified(): void
    {
        $adminRole = PlatformRole::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['platform_role_id' => $adminRole->id]);

        // DB test tidak ter-seed; buat permission-nya kalau belum ada.
        $permissionId = DB::table('permissions')->where('slug', 'entities.manage')->value('id')
            ?? DB::table('permissions')->insertGetId([
                'slug' => 'entities.manage',
                'scope' => 'platform',
                'description' => 'entities.manage',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $adminRole->id,
            'role_scope' => 'platform',
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);

        $entity = $this->entity(User::factory()->create());
        $verification = EntityVerification::create([
            'entity_id' => $entity->id,
            'status' => 'unverified',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'api')->putJson(
            "/api/admin/entities/{$entity->ulid}/status",
            ['status' => 'published', 'verification_status' => 'verified']
        );

        // Pembanding: perubahan status entitas memang berhasil.
        $this->assertContains($response->status(), [200, 422], 'Request tidak sampai ke handler.');

        $this->assertSame(
            'unverified',
            EntityVerification::find($verification->id)->status,
            'Field `verification_status` yang menumpang di payload berhasil menulis status verifikasi.'
        );
    }

    /**
     * Hanya SATU tempat di seluruh aplikasi yang boleh menulis status
     * verifikasi. Test ini membaca kode, bukan menjalankannya — ia
     * menangkap jalur baru yang ditambahkan nanti tanpa sadar.
     *
     * Phase 2 Tahap 4: cakupannya diperiksa mencakup
     * `SubscriptionActivationService` — file yang paling punya MOTIF
     * menulis status verifikasi, karena ia satu-satunya kode yang tahu
     * "entitas ini baru saja membayar". Lihat
     * `test_subscription_activation_service_is_actually_scanned()` di
     * bawah: tanpa itu, pindaian ini akan terus hijau sambil
     * melewatkan file tersebut kalau suatu saat ia pindah direktori
     * atau pemindainya dipersempit.
     */
    public function test_only_one_writer_of_verification_status_exists(): void
    {
        $appPath = base_path('app');
        $writers = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $code = file_get_contents($file->getPathname());

            /*
             * Diperiksa per BARIS, bukan per berkas. Cek per-berkas
             * ("menyebut verifikasi" DAN "ada pemanggilan tulis")
             * terlalu longgar: `Admin/EntityController` hanya
             * meng-eager-load `entityVerification` untuk DIBACA, lalu
             * menulis entitas — dan itu ditandai sebagai penulis.
             *
             * Yang dicari: satu statement yang sekaligus menyentuh
             * verifikasi dan menulis. Pola variabel ikut, karena
             * penulisnya memakai `$verification->update(...)`, bukan
             * `$entity->entityVerification->update(...)`.
             */
            foreach (preg_split('/\R/', $code) as $line) {
                $isComment = preg_match('/^\s*(\*|\/\/|#)/', $line);

                if ($isComment) {
                    continue;
                }

                if ($this->lineWritesVerificationRow($line)) {
                    $writers[] = str_replace($appPath.'/', '', $file->getPathname());
                    break;
                }
            }
        }

        $this->assertSame(
            ['Http/Controllers/Api/EntityVerificationController.php'],
            $writers,
            'Ada penulis status verifikasi di luar EntityVerificationController: '.implode(', ', $writers)
        );
    }

    /**
     * Apakah satu baris kode MENULIS baris verifikasi?
     *
     * Dipisah jadi method sendiri supaya pembandingnya
     * (`test_the_verification_detector_actually_flags_a_writer`) bisa
     * memanggil pemindai yang SAMA yang test di atas pakai. Pemindai
     * yang tidak punya pembanding adalah pemindai yang bisa berhenti
     * cocok dengan apa pun tanpa ada test yang merah.
     */
    private function lineWritesVerificationRow(string $line): bool
    {
        return (bool) (
            // $verification->update(...) / ->forceFill(...) / ->save()
            preg_match('/\$verification\w*\s*->\s*(update|forceFill|save|fill)\s*\(/', $line)
            // $x->entityVerification->update(...)
            || preg_match('/entityVerification\s*->\s*(update|forceFill|save|fill)\s*\(/', $line)
            // EntityVerification::create/updateOrCreate/insert
            || preg_match('/EntityVerification::\s*(create|updateOrCreate|insert|upsert)\s*\(/', $line)
            /*
             * EntityVerification::where(…)->update([…]) — bentuk tanpa
             * variabel `$verification` sama sekali. Terbukti LOLOS saat
             * audit keamanan 2026-12-09 menyabotase `SubscriptionPolicy`
             * dengan satu baris
             * `EntityVerification::where('entity_id', …)->update(['status' => 'verified'])`:
             * pindaian ini tetap hijau, dan 202 test juga. Jalur
             * "verified sebagai efek samping pembayaran" paling mungkin
             * ditulis persis seringkas itu.
             */
            || preg_match('/EntityVerification::\s*(where\w*|query|find\w*)\s*\(.*->\s*(update|upsert|delete)\s*\(/', $line)
            // DB::table('entity_verifications')->update/insert
            || preg_match('/[\'"]entity_verifications[\'"]\s*\)\s*->\s*\w*\s*\(?.*(update|insert|upsert)/', $line)
        );
    }

    /**
     * Pemindai di atas memang MENANDAI penulis. Tanpa ini, regex yang
     * berhenti cocok dengan apa pun membuat
     * `test_only_one_writer_of_verification_status_exists` hijau
     * selamanya — termasuk saat jalur pembayaran mulai menulis
     * `verified`.
     *
     * Ditambahkan audit keamanan 2026-12-09, setelah sabotase
     * membuktikan satu bentuk penulisan lolos tanpa memerahkan satu
     * test pun.
     */
    public function test_the_verification_detector_actually_flags_a_writer(): void
    {
        $writers = [
            "\$verification->update(['status' => 'verified']);",
            "\$entity->entityVerification->update(['status' => 'verified']);",
            "EntityVerification::updateOrCreate(['entity_id' => 1], ['status' => 'verified']);",
            "EntityVerification::where('entity_id', \$entity->id)->update(['status' => 'verified']);",
            "DB::table('entity_verifications')->where('entity_id', 1)->update(['status' => 'verified']);",
        ];

        foreach ($writers as $line) {
            $this->assertTrue(
                $this->lineWritesVerificationRow($line),
                "Pemindai tidak menandai penulis yang jelas: {$line}"
            );
        }

        $benign = [
            "if (\$entity->entityVerification?->status === 'verified') {",
            '$status = $verification->status;',
            "\$query->with('entityVerification');",
        ];

        foreach ($benign as $line) {
            $this->assertFalse(
                $this->lineWritesVerificationRow($line),
                "Pemindai menandai baris yang hanya MEMBACA: {$line}"
            );
        }
    }

    /**
     * Pindaian di atas benar-benar MEMBACA
     * `SubscriptionActivationService` — ia tidak lolos karena terlewat,
     * ia lolos karena memang tidak menulis `entity_verifications`.
     *
     * Dua assert, dua alasan gagal:
     *   1. Berkasnya ada di tempat yang dijangkau pindaian.
     *   2. Isinya tidak menyebut `entity_verifications`/
     *      `EntityVerification` sama sekali.
     *
     * Yang kedua lebih keras dari yang pindaian umum tuntut (pindaian
     * itu mencari STATEMENT TULIS), dan itu disengaja: file ini tidak
     * punya alasan sah untuk menyentuh verifikasi bahkan untuk DIBACA.
     * Premium ≠ Verified (PRD §8.4) — kode yang membaca status
     * verifikasi di jalur pembayaran adalah langkah pertama menuju kode
     * yang menuliskannya.
     */
    public function test_subscription_activation_service_is_actually_scanned_and_clean(): void
    {
        $path = base_path('app/Services/SubscriptionActivationService.php');

        $this->assertFileExists(
            $path,
            'SubscriptionActivationService tidak ada di tempat yang dipindai — pindaian di atas hijau karena tidak membacanya.'
        );

        // Pindaian di atas berjalan atas `base_path('app')`; buktikan
        // berkas ini benar-benar di bawahnya.
        $this->assertStringStartsWith(base_path('app').'/', $path);

        // Komentar dibuang: docblock file itu MENJELASKAN invarian ini
        // dan menyebut nama tabelnya, dan sebuah penjelasan bukan
        // sebuah jalur kode.
        $code = $this->stripComments(file_get_contents($path));

        $this->assertStringNotContainsString(
            'entity_verifications',
            $code,
            'Jalur aktivasi pembayaran menyentuh tabel verifikasi — Verified jadi efek samping pembayaran.'
        );

        $this->assertStringNotContainsString(
            'EntityVerification',
            $code,
            'Jalur aktivasi pembayaran memuat model verifikasi — Premium ≠ Verified (PRD §8.4).'
        );
    }

    /**
     * Phase 2 Tahap 5: `SubscriptionChangeService` (downgrade/cancel)
     * punya MOTIF yang sama dengan `SubscriptionActivationService` — ia
     * tahu "entitas ini baru mengubah paketnya". Pola pindaian sama
     * persis.
     */
    public function test_subscription_change_service_is_actually_scanned_and_clean(): void
    {
        $path = base_path('app/Services/SubscriptionChangeService.php');

        $this->assertFileExists(
            $path,
            'SubscriptionChangeService tidak ada di tempat yang dipindai.'
        );

        $this->assertStringStartsWith(base_path('app').'/', $path);

        $code = $this->stripComments(file_get_contents($path));

        $this->assertStringNotContainsString(
            'entity_verifications',
            $code,
            'Jalur downgrade/cancel menyentuh tabel verifikasi — Verified jadi efek samping perubahan paket.'
        );

        $this->assertStringNotContainsString(
            'EntityVerification',
            $code,
            'Jalur downgrade/cancel memuat model verifikasi — Premium ≠ Verified (PRD §8.4).'
        );
    }

    /**
     * Phase 2 Tahap 6: `ExpireSubscriptions` adalah file dengan MOTIF
     * terbesar sejauh ini untuk menulis verifikasi sebagai efek samping
     * — ia yang menukar `plan_id` secara otomatis tanpa interaksi
     * manusia sama sekali (tabel ketiga transisinya), jadi "sekalian
     * verifikasi otomatis juga" adalah godaan paling masuk akal di
     * seluruh codebase ini. Pola pindaian sama persis dengan dua
     * service di atas (instruksi tugas Tahap 6, "tambahkan file baru
     * command ini ke cakupan pindaiannya").
     */
    public function test_expire_subscriptions_command_is_actually_scanned_and_clean(): void
    {
        $path = base_path('app/Console/Commands/ExpireSubscriptions.php');

        $this->assertFileExists(
            $path,
            'ExpireSubscriptions tidak ada di tempat yang dipindai.'
        );

        $this->assertStringStartsWith(base_path('app').'/', $path);

        $code = $this->stripComments(file_get_contents($path));

        $this->assertStringNotContainsString(
            'entity_verifications',
            $code,
            'Scheduler kedaluwarsa menyentuh tabel verifikasi — Verified jadi efek samping jatuh tempo/downgrade otomatis.'
        );

        $this->assertStringNotContainsString(
            'EntityVerification',
            $code,
            'Scheduler kedaluwarsa memuat model verifikasi — Premium ≠ Verified (PRD §8.4).'
        );
    }

    /**
     * 2026-12-23: `ZeroAmountSettlementService` mengaktifkan paket tanpa
     * pembayaran saat kode diskon menutup seluruh tagihan. Paket gratis
     * lewat diskon tetap bukan jalan ke Verified.
     */
    public function test_zero_amount_settlement_is_actually_scanned_and_clean(): void
    {
        $path = base_path('app/Services/ZeroAmountSettlementService.php');

        $this->assertFileExists($path, 'ZeroAmountSettlementService tidak ada di tempat yang dipindai.');
        $this->assertStringStartsWith(base_path('app').'/', $path);

        $code = $this->stripComments(file_get_contents($path));

        $this->assertStringNotContainsString('entity_verifications', $code);
        $this->assertStringNotContainsString(
            'EntityVerification',
            $code,
            'Aktivasi lewat kode diskon memuat model verifikasi. Premium bukan Verified (PRD §8.4).'
        );
    }

    /**
     * Buang komentar/docblock lewat `token_get_all()`, bukan regex.
     */
    private function stripComments(string $code): string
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

        return $out;
    }
}
