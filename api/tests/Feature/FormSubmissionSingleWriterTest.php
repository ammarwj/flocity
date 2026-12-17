<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Invarian Tahap 5: `FormSubmissionService` adalah penulis (INSERT) dan
 * penghapus (DELETE) TUNGGAL `form_submissions` (§0.5, §0.0f). Pemindai
 * statis atas `api/app/` — dan, pelajaran Phase 2 yang berulang,
 * pemindainya WAJIB punya test yang membuktikan ia menangkap SETIAP
 * bentuk penulisan, bukan hanya test yang hijau saat tidak ada penulis:
 * `$model->save()`, `FormSubmission::create/insert`, query builder
 * `FormSubmission::where(...)->delete()`, `DB::table('form_submissions')`,
 * dan relasi `$form->submissions()->delete()`/`->create()`.
 *
 * Satu pengecualian disengaja: `EntityFormService::delete()` memanggil
 * `$form->submissions()->exists()` — hanya MEMBACA, dan tidak ditandai.
 */
class FormSubmissionSingleWriterTest extends TestCase
{
    private const ALLOWED_WRITERS = [
        'Services/FormSubmissionService.php',
    ];

    public function test_only_the_service_writes_or_deletes_form_submissions(): void
    {
        $writers = $this->scanAppFor(fn (string $code) => $this->codeMutatesSubmissions($code));

        $this->assertSame(
            self::ALLOWED_WRITERS,
            $writers,
            'Ada penulis/penghapus form_submissions di luar FormSubmissionService: '.implode(', ', $writers)
        );
    }

    public function test_the_detector_actually_flags_every_form_of_mutation(): void
    {
        $mutations = [
            'new + save' => '$s = new FormSubmission; $s->forceFill([]); $s->save();',
            'create statis' => 'FormSubmission::create(["form_id" => 1]);',
            'forceCreate' => 'FormSubmission::forceCreate(["form_id" => 1]);',
            'insert statis' => 'FormSubmission::insert([["form_id" => 1]]);',
            'where delete' => 'FormSubmission::where("id", 1)->delete();',
            'whereKey delete' => 'FormSubmission::whereKey($id)->delete();',
            'whereIn delete' => 'FormSubmission::whereIn("ulid", $u)->delete();',
            'query delete' => 'FormSubmission::query()->delete();',
            'truncate' => 'FormSubmission::truncate();',
            'destroy' => 'FormSubmission::destroy($ids);',
            'model delete' => '$submission->delete();',
            'DB::table delete' => 'DB::table("form_submissions")->where("id", 1)->delete();',
            'DB::table insert' => "DB::table('form_submissions')->insert([]);",
            'DB::table truncate' => "DB::table('form_submissions')->truncate();",
            'relasi delete' => '$form->submissions()->delete();',
            'relasi create' => '$form->submissions()->create([]);',
            'relasi where delete' => '$form->submissions()->where("id", 1)->delete();',
            'raw sql' => 'DB::statement("DELETE FROM form_submissions WHERE id = 1");',
            'raw sql insert' => 'DB::insert("insert into form_submissions (ulid) values (?)", [1]);',
        ];

        foreach ($mutations as $label => $snippet) {
            $this->assertTrue(
                $this->codeMutatesSubmissions("<?php\n".$snippet),
                "Pemindai LOLOS bentuk '{$label}': {$snippet}"
            );
        }
    }

    public function test_the_detector_does_not_flag_reads_comments_or_unrelated_models(): void
    {
        $benign = [
            'exists' => '$has = $form->submissions()->exists();',
            'count' => '$n = $form->submissions()->count();',
            'where get' => 'FormSubmission::where("form_id", 1)->get();',
            'paginate' => 'FormSubmission::where("form_id", 1)->orderByDesc("id")->paginate(20);',
            'first' => 'FormSubmission::where("ulid", $u)->with("form")->firstOrFail();',
            'model lain delete' => '$article->delete();',
            'form delete' => '$form->delete();',
            'tabel lain' => 'DB::table("entity_forms")->where("id", 1)->delete();',
        ];

        foreach ($benign as $label => $snippet) {
            $this->assertFalse(
                $this->codeMutatesSubmissions("<?php\n".$snippet),
                "Pemindai menandai bentuk sah '{$label}': {$snippet}"
            );
        }

        $comment = "<?php\n/** FormSubmission::where('id', 1)->delete(); DB::table('form_submissions')->delete(); */\nclass X {}";
        $this->assertFalse($this->codeMutatesSubmissions($comment), 'Docblock ditandai sebagai kode penulis.');
    }

    private function codeMutatesSubmissions(string $code): bool
    {
        $flat = $this->stripCommentsAndFlatten($code);

        $patterns = [
            // Model statis: tulis/hapus apa pun.
            '/\bFormSubmission\s*::\s*(?:create|forceCreate|insert|insertOrIgnore|upsert|updateOrCreate|firstOrCreate|truncate|destroy)\s*\(/',
            // Query builder atas model lalu delete/update/insert.
            '/\bFormSubmission\s*::\s*(?:where\w*|query|find\w*|whereKey|whereIn|withTrashed)\s*\((?:(?!;).)*?->\s*(?:delete|update|forceDelete|insert|upsert)\s*\(/',
            // Instans yang dibuat lalu disimpan.
            '/new\s+FormSubmission\b(?:(?!;).)*;(?:(?!\bclass\b).)*?->\s*(?:save|saveOrFail)\s*\(/',
            // Model hasil query dihapus: variabel bernama submission.
            '/\$\w*submission\w*\s*->\s*(?:delete|forceDelete|update|save|fill|forceFill)\s*\(/i',
            // Query builder mentah.
            '/DB\s*::\s*table\s*\(\s*[\'"]form_submissions[\'"]\s*\)(?:(?!;).)*?->\s*(?:delete|insert|insertGetId|update|upsert|truncate|insertOrIgnore)\s*\(/',
            // Relasi.
            '/->\s*submissions\s*\(\s*\)(?:(?!;).)*?->\s*(?:delete|create|update|insert|forceDelete|save|createMany|saveMany)\s*\(/',
            // SQL mentah.
            '/DB\s*::\s*(?:statement|insert|delete|update|unprepared)\s*\([^;]*\bform_submissions\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $flat)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function scanAppFor(\Closure $detector): array
    {
        $appPath = base_path('app');
        $writers = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath)) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            if ($detector(file_get_contents($file->getPathname()))) {
                $writers[] = str_replace($appPath.'/', '', $file->getPathname());
            }
        }

        sort($writers);

        return $writers;
    }

    private function stripCommentsAndFlatten(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                $out .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];

                continue;
            }

            $out .= $token;
        }

        return preg_replace('/\s+/', ' ', $out);
    }
}
