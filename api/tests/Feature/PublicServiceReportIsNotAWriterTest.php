<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Invarian docs/phase3-progress.md Tahap 6 ("Laporan tidak pernah
 * menulis apa pun ke `public_services`") — pemindai statis atas
 * `app/Services/PublicServiceReport*` dan controller laporan
 * (`Api/PublicServiceReportController.php`,
 * `Api/Admin/PublicServiceReportController.php`). Pola sama dengan
 * `PublicServiceSinglePublisherTest`/`PaymentStatusSingleWriterTest` —
 * pelajaran Phase 2 berlaku: pemindai WAJIB punya test pembanding yang
 * membuktikan ia menangkap bentuk `Model::where(...)->update(...)`,
 * bukan hanya `$model->kolom = ...; ->save()`.
 *
 * Tidak butuh database — sengaja tanpa `RefreshDatabase`.
 */
class PublicServiceReportIsNotAWriterTest extends TestCase
{
    public function test_no_writer_of_public_service_columns_exists_in_report_files(): void
    {
        $writers = $this->scanLaporanFilesFor(fn (string $code) => $this->codeWritesPublicService($code));

        $this->assertSame(
            [],
            $writers,
            'Ada penulis kolom public_services di berkas laporan: '.implode(', ', $writers)
        );
    }

    /**
     * Pembanding: BUKTI pemindai menangkap KEDUA bentuk yang diminta
     * laporan tugas. Tanpa test ini, regex yang tidak pernah cocok
     * dengan apa pun akan membuat test di atas hijau selamanya
     * (pelajaran SubscriptionPolicy Phase 2).
     */
    public function test_the_detector_actually_flags_both_forbidden_forms(): void
    {
        $directAssignment = <<<'PHP'
        <?php
        $publicService->phone = $request->input('phone');
        $publicService->save();
        PHP;

        $this->assertTrue(
            $this->codeWritesPublicService($directAssignment),
            'Pola tidak menandai penugasan properti langsung pada PublicService diikuti save().'
        );

        $queryBuilderUpdate = <<<'PHP'
        <?php
        PublicService::where('id', $publicServiceId)->update(['phone' => $newPhone]);
        PHP;

        $this->assertTrue(
            $this->codeWritesPublicService($queryBuilderUpdate),
            'Pola tidak menandai PublicService::where(...)->update([...]).'
        );

        // Pembacaan laporan sendiri (variabel $report), BUKAN penulisan
        // PublicService — tidak boleh tertandai.
        $benignReportWrite = <<<'PHP'
        <?php
        $report->forceFill(['status' => $status, 'handled_by' => $actor->id])->save();
        PHP;

        $this->assertFalse(
            $this->codeWritesPublicService($benignReportWrite),
            'Pola menandai penulisan ke PublicServiceReport sendiri sebagai penulis PublicService.'
        );

        // Pembacaan PublicService (mencari layanan untuk dilampirkan ke
        // laporan) — BUKAN penulisan, tidak boleh tertandai.
        $benignRead = <<<'PHP'
        <?php
        $service = PublicService::published()->where('slug', $slug)->first();
        $id = $service->id;
        PHP;

        $this->assertFalse(
            $this->codeWritesPublicService($benignRead),
            'Pola menandai pembacaan PublicService sebagai penulis.'
        );
    }

    /**
     * @return array<int, string>
     */
    private function scanLaporanFilesFor(\Closure $detector): array
    {
        $appPath = base_path('app');
        $writers = [];

        $files = array_merge(
            glob($appPath.'/Services/PublicServiceReport*.php') ?: [],
            [
                $appPath.'/Http/Controllers/Api/PublicServiceReportController.php',
                $appPath.'/Http/Controllers/Api/Admin/PublicServiceReportController.php',
            ]
        );

        foreach ($files as $file) {
            if (! is_file($file)) {
                continue;
            }

            $relative = str_replace($appPath.'/', '', $file);

            if ($detector(file_get_contents($file))) {
                $writers[] = $relative;
            }
        }

        sort($writers);

        return $writers;
    }

    private function codeWritesPublicService(string $code): bool
    {
        $flat = $this->stripCommentsAndFlatten($code);

        $patterns = [
            // $publicService->kolom = ...; / $service->kolom = ...; (bukan == / => / <= / >=)
            '/\$(?:publicService|service)\s*->\s*\w+\s*(?<![=!<>])=(?!=)\s*[^=;]+;/i',
            // $publicService->update(...)/forceFill(...)/fill(...)
            '/\$(?:publicService|service)\s*->\s*(?:update|forceFill|fill)\s*\(/i',
            // PublicService::where(...)/query()/find(...)->update(...)/forceFill(...)/upsert(...)
            '/\bPublicService\s*::\s*(?:where\w*|query|find\w*)\s*\((?:(?!;).)*?->\s*(?:update|forceFill|upsert)\s*\(/is',
            // DB::table('public_services')->...->update(...)
            '/[\'"]public_services[\'"]\s*\)(?:(?!;).)*?->\s*(?:update|insert|upsert)\s*\(/is',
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
