<?php

namespace Tests\Feature;

use App\Models\PublicService;
use App\Models\PublicServiceCategory;
use App\Models\User;
use App\Services\PublicServicePublishingService;
use App\Services\PublicServiceVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Invarian CLAUDE.md/docs/phase3-progress.md §0.1: **satu-satunya
 * penulis `is_published` adalah `PublicServicePublishingService`**,
 * dan **satu-satunya penulis `last_verified_at`+`verified_by` adalah
 * `PublicServiceVerificationService`**.
 *
 * Pola pemindai sama persis dengan `PaymentStatusSingleWriterTest`
 * (Phase 2) — pelajaran yang sama berlaku: pemindai yang hanya
 * mengenal bentuk `$model->is_published = …; ->save()` dilewati bentuk
 * `PublicService::where(…)->update([...])`. Pemindai ini WAJIB punya
 * test yang membuktikan ia menangkap KEDUA bentuk.
 */
class PublicServiceSinglePublisherTest extends TestCase
{
    use RefreshDatabase;

    private const ALLOWED_IS_PUBLISHED_WRITERS = [
        'Services/PublicServicePublishingService.php',
    ];

    /**
     * Pemindai statis — jalan atas kode SUNGGUHAN di `api/app/`.
     */
    public function test_only_one_writer_of_is_published_exists(): void
    {
        $writers = $this->scanAppFor(fn (string $code) => $this->codeWritesIsPublished($code));

        $this->assertSame(
            self::ALLOWED_IS_PUBLISHED_WRITERS,
            $writers,
            'Ada penulis is_published di luar PublicServicePublishingService: '.implode(', ', $writers)
        );
    }

    /**
     * Pembanding yang membuat pemindai di atas bermakna: BUKTI ia
     * menangkap kedua bentuk penulisan yang diminta laporan tugas —
     * `$service->is_published = true; $service->save();` DAN
     * `PublicService::where(...)->update(['is_published' => true])`.
     *
     * Tanpa test ini, regex yang tidak pernah cocok dengan apa pun
     * akan membuat test di atas hijau selamanya.
     */
    public function test_the_is_published_detector_actually_flags_both_forms(): void
    {
        $directAssignment = <<<'PHP'
        <?php
        $service->is_published = true;
        $service->save();
        PHP;

        $this->assertTrue(
            $this->codeWritesIsPublished($directAssignment),
            'Pola tidak menandai penugasan properti langsung diikuti save().'
        );

        $queryBuilderUpdate = <<<'PHP'
        <?php
        PublicService::where('id', $id)->update(['is_published' => true]);
        PHP;

        $this->assertTrue(
            $this->codeWritesIsPublished($queryBuilderUpdate),
            'Pola tidak menandai PublicService::where(...)->update([...]) — bentuk yang lolos di SubscriptionPolicy Phase 2.'
        );

        $forceFillLegit = <<<'PHP'
        <?php
        $service->forceFill(['is_published' => true])->save();
        PHP;

        $this->assertTrue(
            $this->codeWritesIsPublished($forceFillLegit),
            'Pola tidak menandai forceFill() yang menulis is_published.'
        );

        // Pembacaan, BUKAN penulisan — tidak boleh tertandai.
        $benign = [
            '        if ($service->is_published) {',
            '        $this->assertTrue($service->is_published);',
            '        $published = $service->is_published;',
        ];

        foreach ($benign as $sample) {
            $this->assertFalse(
                $this->codeWritesIsPublished("<?php\n".$sample),
                "Pola menandai baris yang sah sebagai penulis: {$sample}"
            );
        }

        $docblock = <<<'PHP'
        <?php
        /**
         * Satu-satunya penulis $service->is_published = true adalah
         * PublicServicePublishingService.
         */
        class Contoh {}
        PHP;

        $this->assertFalse(
            $this->codeWritesIsPublished($docblock),
            'Docblock yang membicarakan invarian ini ditandai sebagai kode penulis.'
        );
    }

    /**
     * Dua subjek, satu perbedaan: publish tanpa `source`/
     * `last_verified_at` → `ValidationException` ber-field; publish
     * dengan keduanya terisi → `is_published` jadi true.
     */
    public function test_publish_requires_source_and_verification_vs_eligible_service_gets_published(): void
    {
        $actor = User::factory()->create();

        $ineligible = $this->createService();
        $eligible = $this->createService(['source' => 'Dinas Kesehatan']);
        $eligible->forceFill(['last_verified_at' => now()])->save(); // last_verified_at bukan fillable (§0.1), diisi manual untuk setup test.

        $service = app(PublicServicePublishingService::class);

        try {
            $service->publish($ineligible, $actor);
            $this->fail('Publish seharusnya ditolak untuk layanan tanpa source/last_verified_at.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('source', $e->errors());
            $this->assertArrayHasKey('last_verified_at', $e->errors());
        }

        $this->assertFalse($ineligible->fresh()->is_published);

        $service->publish($eligible, $actor);
        $this->assertTrue($eligible->fresh()->is_published);
    }

    /**
     * Verifikasi oleh aktor X, lalu payload yang mencoba memberi
     * `verified_by` lain tidak punya cara melakukannya — dibuktikan
     * lewat SIGNATURE method `verify()`, bukan hanya nilai akhirnya:
     * method itu TIDAK MENERIMA parameter `verified_by` sama sekali.
     */
    public function test_verified_by_always_comes_from_the_authenticated_actor_not_a_parameter(): void
    {
        $reflection = new \ReflectionMethod(PublicServiceVerificationService::class, 'verify');
        $parameterNames = array_map(fn ($p) => $p->getName(), $reflection->getParameters());

        $this->assertSame(
            ['service'],
            $parameterNames,
            'verify() menerima parameter selain layanan yang diverifikasi — ini membuka jalan verified_by dipalsukan lewat payload.'
        );

        $actorX = User::factory()->create();
        $service = $this->createService();

        Auth::login($actorX);
        app(PublicServiceVerificationService::class)->verify($service);
        Auth::logout();

        $service->refresh();
        $this->assertSame($actorX->id, $service->verified_by);
        $this->assertNotNull($service->last_verified_at);

        // Pembanding: baris yang sama, aktor lain memverifikasi ULANG —
        // verified_by berubah ikut aktor yang login, bukan yang pertama.
        $actorY = User::factory()->create();
        Auth::login($actorY);
        app(PublicServiceVerificationService::class)->verify($service);
        Auth::logout();

        $service->refresh();
        $this->assertSame($actorY->id, $service->verified_by);
    }

    /**
     * Mass assignment: `verified_by`/`is_published`/`last_verified_at`
     * TIDAK fillable, jadi `PublicService::create()`/`update()` dengan
     * ketiganya menumpang di payload tidak boleh menuliskannya.
     */
    public function test_mass_assignment_cannot_set_is_published_or_verified_by(): void
    {
        $otherUser = User::factory()->create();
        $service = $this->createService();

        $service->update([
            'is_published' => true,
            'verified_by' => $otherUser->id,
            'last_verified_at' => now(),
            'name' => 'Nama Baru',
        ]);

        $service->refresh();

        $this->assertFalse($service->is_published);
        $this->assertNull($service->verified_by);
        $this->assertNull($service->last_verified_at);
        $this->assertSame('Nama Baru', $service->name); // field yang sah tetap tertulis.
    }

    private function createService(array $attributes = []): PublicService
    {
        $category = PublicServiceCategory::create([
            'slug' => 'kategori-'.uniqid(),
            'name' => 'Kategori Probe',
            'sort_order' => 0,
        ]);

        return PublicService::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Layanan Probe '.uniqid(),
            'slug' => 'layanan-probe-'.uniqid(),
            'phone' => '0800000000',
        ], $attributes));
    }

    /**
     * @return array<int, string>
     */
    private function scanAppFor(\Closure $detector): array
    {
        $appPath = base_path('app');
        $writers = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace($appPath.'/', '', $file->getPathname());

            if ($detector(file_get_contents($file->getPathname()))) {
                $writers[] = $relative;
            }
        }

        sort($writers);

        return $writers;
    }

    private function codeWritesIsPublished(string $code): bool
    {
        $flat = $this->stripCommentsAndFlatten($code);

        $patterns = [
            // $service->update([...'is_published' => ...]) / forceFill / fill
            '/\$\w*service\w*\s*->\s*(?:update|forceFill|fill)\s*\((?:(?!\)\s*;).)*?[\'"]is_published[\'"]\s*=>\s*(\S+?)\s*[,\]]/i',
            // PublicService::create/updateOrCreate/insert/upsert([... is_published => ...])
            '/\bPublicService\s*::\s*(?:create|updateOrCreate|insert|upsert)\s*\((?:(?!\)\s*;).)*?[\'"]is_published[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            // PublicService::where(...)->update([... is_published => ...]) — TANPA variabel $service.
            '/\bPublicService\s*::\s*(?:where\w*|query|find\w*)\s*\((?:(?!;).)*?->\s*(?:update|upsert)\s*\((?:(?!;).)*?[\'"]is_published[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            // DB::table('public_services')->...->update([... is_published => ...])
            '/[\'"]public_services[\'"]\s*\)(?:(?!;).)*?->\s*(?:update|insert|upsert)\s*\((?:(?!;).)*?[\'"]is_published[\'"]\s*=>\s*(\S+?)\s*[,\]]/',
            // Penugasan properti langsung: $service->is_published = ...;
            '/\$\w*service\w*\s*->\s*is_published\s*=\s*([^=;]+?)\s*;/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $flat)) {
                return true;
            }
        }

        return false;
    }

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
}
