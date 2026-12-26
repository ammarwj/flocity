<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Invarian Tahap 7 yang ditegakkan dengan memindai kode. Pelajaran
 * project ini (dua kali): pemindai statis yang hanya hijau karena tidak
 * ada apa-apa tidak membuktikan apa-apa. Maka SETIAP pemindai di sini
 * punya test pembanding yang membuktikan detektornya menangkap contoh
 * pelanggaran, dan tidak menandai bacaan/komentar yang sah.
 */
class AdvertisementStaticInvariantsTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_WRITER = 'Services/AdvertisementPublishingService.php';

    // ---- penulis tunggal `advertisements.status` ----

    public function test_only_the_publishing_service_writes_advertisement_status(): void
    {
        $writers = $this->scanApp(fn (string $code) => $this->writesAdStatus($code));

        $this->assertSame([self::STATUS_WRITER], $writers, 'Penulis status iklan di luar AdvertisementPublishingService: '.implode(', ', $writers));
    }

    public function test_status_detector_catches_every_write_form_and_ignores_reads_and_comments(): void
    {
        $writes = [
            '$ad->status = "active";',
            '$ad->forceFill(["status" => "active"])->save();',
            '$advertisement->update(["status" => "active"]);',
            'Advertisement::where("id", 1)->update(["status" => "active"]);',
            'Advertisement::query()->whereKey(1)->update(["status" => "active"]);',
            'DB::table("advertisements")->where("id", 1)->update(["status" => "active"]);',
            'Advertisement::create(["title" => "x", "status" => "active"]);',
            'DB::statement("UPDATE advertisements SET status = \'active\' WHERE id = 1");',
        ];

        foreach ($writes as $sample) {
            $this->assertTrue($this->writesAdStatus("<?php\nuse App\\Models\\Advertisement;\n".$sample), "tidak ditandai: {$sample}");
        }

        $benign = [
            '$x = $ad->status;',
            'if ($ad->status === "active") {}',
            "return ['status' => \$this->status];",
            'Advertisement::where("status", "active")->get();',
            '// $ad->status = "active";',
            '/** $ad->forceFill(["status" => "active"]) */',
        ];

        foreach ($benign as $sample) {
            $this->assertFalse($this->writesAdStatus("<?php\nuse App\\Models\\Advertisement;\n".$sample), "salah tandai: {$sample}");
        }
    }

    // ---- nol jalur uang ----

    public function test_ad_module_never_touches_invoice_payment_or_midtrans(): void
    {
        $offenders = [];

        foreach ($this->adModuleFiles() as $relative => $code) {
            if ($hit = $this->moneyTokens($code)) {
                $offenders[$relative] = $hit;
            }
        }

        $this->assertGreaterThanOrEqual(12, count($this->adModuleFiles()), 'daftar berkas modul iklan terlalu pendek; pemindai tidak memindai apa-apa');
        $this->assertSame([], $offenders, 'Modul iklan menyentuh jalur uang: '.json_encode($offenders));
    }

    public function test_money_detector_catches_calls_and_ignores_prose(): void
    {
        foreach ([
            'new MidtransSnapService();',
            'app(InvoiceService::class)->create();',
            'Invoice::create([]);',
            '$p = new \\App\\Models\\Payment();',
            'use App\\Models\\Invoice;',
            '\\Midtrans\\Snap::getSnapToken([]);',
        ] as $sample) {
            $this->assertNotSame([], $this->moneyTokens("<?php\n".$sample), "tidak ditandai: {$sample}");
        }

        foreach ([
            '// Midtrans tidak tersentuh modul ini',
            '/** Nol Invoice, nol Payment. */',
            '$advertisement = 1;',
        ] as $sample) {
            $this->assertSame([], $this->moneyTokens("<?php\n".$sample), "salah tandai: {$sample}");
        }
    }

    /**
     * Skema, bukan hanya kode: tabel iklan tidak punya kolom penagihan
     * (keputusan user 2026-12-10). Dibandingkan dengan tabel yang SAH
     * punya kolom serupa supaya cek ini tidak hijau karena salah nama.
     */
    public function test_ad_tables_have_no_billing_columns_while_invoices_table_does(): void
    {
        $columns = fn (string $table) => DB::table('information_schema.columns')
            ->where('table_name', $table)->pluck('column_name')->all();

        $forbidden = ['price', 'amount', 'billing_period', 'invoice_id', 'paid_until', 'paid_at', 'payment_id', 'order_id', 'currency'];

        $this->assertNotSame([], $columns('advertisements'));

        foreach (['advertisers', 'advertisements', 'advertisement_stats'] as $table) {
            $this->assertSame([], array_values(array_intersect($forbidden, $columns($table))), "{$table} punya kolom penagihan");
        }

        // pembanding: tabel yang memang bertagihan memuat kolom-kolom itu
        $this->assertNotSame([], array_intersect($forbidden, $columns('invoices')));

        $statusCheck = DB::selectOne("SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = 'advertisements_status_check'");
        $this->assertStringNotContainsString('unpaid', $statusCheck->def);
    }

    // ---- nol before() di policy iklan ----

    public function test_ad_policies_have_no_before_hook_and_never_compare_role_slugs(): void
    {
        foreach (['Policies/AdvertisementPolicy.php', 'Policies/AdvertiserPolicy.php'] as $relative) {
            $code = file_get_contents(base_path('app/'.$relative));

            $this->assertFalse($this->declaresBefore($code), "{$relative} punya before()");
            $this->assertFalse($this->comparesRoleSlug($code), "{$relative} membandingkan slug role");
            $this->assertStringContainsString('hasPlatformPermission', $code);
        }
    }

    public function test_before_and_role_slug_detectors_catch_violations(): void
    {
        $this->assertTrue($this->declaresBefore('<?php class P { public function before($u) { return true; } }'));
        $this->assertTrue($this->declaresBefore('<?php class P { public function before(User $u, string $a): ?bool { return null; } }'));
        $this->assertFalse($this->declaresBefore('<?php class P { public function beforeHours() {} /* function before() */ }'));

        $this->assertTrue($this->comparesRoleSlug('<?php if ($user->platformRole->slug === "super_admin") {}'));
        $this->assertTrue($this->comparesRoleSlug('<?php return $role->slug == "admin";'));
        $this->assertFalse($this->comparesRoleSlug('<?php return $user->hasPlatformPermission("ads.manage");'));
    }

    // ---- label ----

    public function test_the_word_sponsor_is_written_in_exactly_one_place_and_resources_use_it(): void
    {
        $literal = $this->scanApp(fn (string $code) => $this->hasStringLiteral($code, 'Sponsor'));
        $this->assertSame(['Models/Advertisement.php'], $literal);

        foreach (['Http/Resources/Ads/PublicAdResource.php', 'Http/Resources/Ads/AdvertisementResource.php'] as $relative) {
            $this->assertStringContainsString('Advertisement::LABEL', file_get_contents(base_path('app/'.$relative)));
        }

        // pembanding detektor
        $this->assertTrue($this->hasStringLiteral("<?php const A = 'Sponsor';", 'Sponsor'));
        $this->assertFalse($this->hasStringLiteral("<?php // 'Sponsor'\n\$x = 1;", 'Sponsor'));
    }

    /**
     * Semua rute yang mengirim iklan didaftar. Rute baru yang menyerialkan
     * iklan harus MENAMBAH baris di sini, dan itu saat yang tepat untuk
     * bertanya "apakah ia membawa label?".
     */
    public function test_ad_route_inventory_is_exactly_the_reviewed_list(): void
    {
        $actual = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/ads') || str_contains($r->uri(), 'advertis'))
            ->flatMap(fn ($r) => collect($r->methods())->reject(fn ($m) => in_array($m, ['HEAD'], true))->map(fn ($m) => $m.' '.$r->uri()))
            ->sort()->values()->all();

        $expected = [
            'DELETE api/admin/advertisements/{advertisement}',
            'DELETE api/admin/advertisers/{advertiser}',
            'DELETE api/entities/{ulid}/advertisements/{adUlid}',
            'GET api/ads',
            'GET api/ads/{ulid}/click',
            'GET api/admin/advertisements',
            'GET api/admin/advertisements/{advertisement}',
            'GET api/admin/advertisements/{advertisement}/stats',
            'GET api/admin/advertisers',
            'GET api/admin/advertisers/{advertiser}',
            'POST api/ads/{ulid}/impression',
            'POST api/admin/advertisements',
            'POST api/admin/advertisements/{advertisement}/image',
            'POST api/admin/advertisements/{advertisement}/pause',
            'POST api/admin/advertisements/{advertisement}/publish',
            'POST api/admin/advertisements/{advertisement}/reject',
            'POST api/admin/advertisers',
            'GET api/entities/{ulid}/advertisements',
            'POST api/entities/{ulid}/advertisements',
            'POST api/entities/{ulid}/advertisements/{adUlid}',
            'PUT api/admin/advertisements/{advertisement}',
            'PUT api/admin/advertisers/{advertiser}',
        ];
        sort($expected);

        $this->assertSame($expected, $actual);
    }

    // ---- direktori & pencarian tidak menyisipkan iklan ----

    public function test_no_directory_or_search_code_references_ads(): void
    {
        $offenders = [];

        foreach (['Http/Controllers/Api/DirectoryController.php', 'Http/Controllers/Api/PublicServiceController.php', 'Support/TsQuery.php', 'Support/PublicServiceQuery.php'] as $relative) {
            if ($this->mentionsAds(file_get_contents(base_path('app/'.$relative)))) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders);

        $this->assertTrue($this->mentionsAds('<?php use App\\Support\\AdSlotResolver; $x = app(AdSlotResolver::class);'));
        $this->assertTrue($this->mentionsAds('<?php Advertisement::live()->get();'));
        $this->assertFalse($this->mentionsAds('<?php // iklan Advertisement'."\n".'$x = 1;'));
    }

    // ---- helper ----

    /**
     * @return array<string, string>
     */
    private function adModuleFiles(): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(base_path('app').'/', '', $file->getPathname());

            if (preg_match('#(Advertis|AdController|AdSlot|PublicAdResource|SafeAdTargetUrl|/Ads/)#', $relative)) {
                $files[$relative] = file_get_contents($file->getPathname());
            }
        }

        foreach (glob(base_path('database/migrations/*_create_advertis*')) as $migration) {
            $files['migrations/'.basename($migration)] = file_get_contents($migration);
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function moneyTokens(string $code): array
    {
        $hits = [];

        foreach (token_get_all($code) as $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)) {
                continue;
            }

            if (preg_match('/\b(Invoice\w*|Payment\w*|Midtrans\w*|SnapService)\b/', $token[1], $m)) {
                $hits[] = $m[1];
            }
        }

        return array_values(array_unique($hits));
    }

    private function writesAdStatus(string $code): bool
    {
        $flat = $this->flatten($code);

        if (! preg_match('/\bAdvertisement\b|[\'"]advertisements[\'"]|\bFROM advertisements|UPDATE advertisements|\$ad\b|\$advertisement\b/i', $flat)) {
            return false;
        }

        $patterns = [
            '/\$\w*(?:ad|advertisement)\w*\s*->\s*status\s*=(?!=)/i',
            '/\b(?:update|forceFill|fill|create|insert|upsert|updateOrCreate|firstOrCreate)\s*\((?:(?!\)\s*;).)*?[\'"]status[\'"]\s*=>/',
            '/UPDATE\s+advertisements\s+SET\s+(?:\w+\s*=\s*[^,]+,\s*)*status\s*=/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $flat)) {
                return true;
            }
        }

        return false;
    }

    private function declaresBefore(string $code): bool
    {
        return (bool) preg_match('/function\s+before\s*\(/', $this->flatten($code));
    }

    private function comparesRoleSlug(string $code): bool
    {
        return (bool) preg_match('/->\s*slug\s*(?:===|==|!==|!=)|in_array\([^)]*->\s*slug/', $this->flatten($code));
    }

    private function hasStringLiteral(string $code, string $needle): bool
    {
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && trim($token[1], '\'"') === $needle) {
                return true;
            }
        }

        return false;
    }

    private function mentionsAds(string $code): bool
    {
        return (bool) preg_match('/\b(AdSlotResolver|Advertisement\w*|Advertiser\w*)\b/', $this->flatten($code));
    }

    /**
     * @return list<string>
     */
    private function scanApp(\Closure $detector): array
    {
        $hits = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && $detector(file_get_contents($file->getPathname()))) {
                $hits[] = str_replace(base_path('app').'/', '', $file->getPathname());
            }
        }

        sort($hits);

        return $hits;
    }

    private function flatten(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                $out .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];
            } else {
                $out .= $token;
            }
        }

        return preg_replace('/\s+/', ' ', $out);
    }
}
