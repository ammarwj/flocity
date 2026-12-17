<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pemindai statis untuk penulis tunggal tabel analitik (Phase 4 Tahap 6),
 * dengan test yang membuktikan pemindainya SENDIRI menangkap penulis —
 * pelajaran Phase 2: pemindai yang hanya hijau saat tidak ada penulis
 * bukan bukti apa-apa.
 */
class ProfileEventSingleWriterTest extends TestCase
{
    /**
     * @return list<string> path relatif berkas yang menulis ke $table di luar $allowed
     */
    private function violators(string $dir, string $table, array $allowed): array
    {
        $model = $table === 'daily_analytics'
            ? '|DailyAnalytic::(create|insert|upsert|updateOrCreate|query\\(\\)->(update|delete))'
            : '';
        $write = '/(DB::table\(\s*[\'"]'.$table.'[\'"]\s*\)|INSERT\s+INTO\s+'.$table.'\b|UPDATE\s+'.$table.'\b|DELETE\s+FROM\s+'.$table.'\b'.$model.'|TRUNCATE\s+'.$table.')/i';
        $found = [];

        foreach (File::allFiles($dir) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace(base_path().'/', '', $file->getPathname());
            if (in_array($relative, $allowed, true)) {
                continue;
            }
            if (preg_match($write, File::get($file->getPathname()))) {
                $found[] = $relative;
            }
        }

        return $found;
    }

    private function withoutComments(string $php): string
    {
        $out = '';
        foreach (token_get_all($php) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    public function test_only_the_event_service_touches_profile_events(): void
    {
        $this->assertSame([], $this->violators(app_path(), 'profile_events', [
            // Agregator hanya MEMBACA (SELECT) dan partisi hanya DDL — keduanya
            // tidak lolos allowlist karena regex hanya menangkap penulisan.
            'app/Services/ProfileEventService.php',
        ]));
    }

    public function test_only_the_aggregator_writes_daily_analytics(): void
    {
        $this->assertSame([], $this->violators(app_path(), 'daily_analytics', [
            'app/Services/DailyAnalyticsAggregator.php',
        ]));
    }

    public function test_the_scanner_does_catch_a_rogue_writer(): void
    {
        $dir = sys_get_temp_dir().'/scan-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/Rogue.php', "<?php\nDB::table('profile_events')->insert([]);\n");
        file_put_contents($dir.'/Rogue2.php', "<?php\nDB::statement('DELETE FROM profile_events');\n");
        file_put_contents($dir.'/Rogue3.php', "<?php\nDB::table(\"daily_analytics\")->update([]);\n");
        file_put_contents($dir.'/Rogue4.php', "<?php\n\\App\\Models\\DailyAnalytic::create([]);\n");
        file_put_contents($dir.'/Clean.php', "<?php\n// nothing\n");

        $this->assertCount(2, $this->violators($dir, 'profile_events', []));
        $this->assertCount(2, $this->violators($dir, 'daily_analytics', []));

        File::deleteDirectory($dir);
    }

    public function test_no_controller_or_resource_references_profile_events(): void
    {
        foreach ([app_path('Http/Controllers'), app_path('Http/Resources')] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $this->assertStringNotContainsString(
                    'profile_events',
                    $this->withoutComments(File::get($file->getPathname())),
                    "{$file->getFilename()} tidak boleh menyentuh profile_events — dashboard membaca daily_analytics.",
                );
            }
        }
    }
}
