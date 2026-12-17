<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityArticle;
use App\Models\User;
use App\Services\EntityArticlePublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Invarian docs/phase4-progress.md §0.4: **satu-satunya penulis
 * `status`/`published_at` artikel adalah `EntityArticlePublishingService`**.
 *
 * Pola pemindai sama persis dengan `PublicServiceSinglePublisherTest`
 * (Phase 3) — pelajaran yang sama berlaku: pemindai yang hanya
 * mengenal bentuk `$article->status = …; ->save()` dilewati bentuk
 * `EntityArticle::where(…)->update([...])`. Pemindai ini WAJIB punya
 * test yang membuktikan ia menangkap KEDUA bentuk, untuk KEDUA kolom.
 */
class ArticleSinglePublisherTest extends TestCase
{
    use RefreshDatabase;

    private const ALLOWED_WRITERS = [
        'Services/EntityArticlePublishingService.php',
    ];

    public function test_only_one_writer_of_status_exists(): void
    {
        $writers = $this->scanAppFor(fn (string $code) => $this->codeWritesField($code, 'status'));

        $this->assertSame(
            self::ALLOWED_WRITERS,
            $writers,
            'Ada penulis status artikel di luar EntityArticlePublishingService: '.implode(', ', $writers)
        );
    }

    public function test_only_one_writer_of_published_at_exists(): void
    {
        $writers = $this->scanAppFor(fn (string $code) => $this->codeWritesField($code, 'published_at'));

        $this->assertSame(
            self::ALLOWED_WRITERS,
            $writers,
            'Ada penulis published_at artikel di luar EntityArticlePublishingService: '.implode(', ', $writers)
        );
    }

    /**
     * Pembanding yang membuat pemindai di atas bermakna: bukti ia
     * menangkap kedua bentuk penulisan — `$article->status = ...;
     * $article->save();` DAN `EntityArticle::where(...)->update([...])`
     * — pelajaran Phase 2: bentuk kedua ini yang lolos di
     * `SubscriptionPolicy` sementara 202 test hijau.
     */
    public function test_the_status_detector_actually_flags_both_forms(): void
    {
        $directAssignment = <<<'PHP'
        <?php
        $article->status = 'published';
        $article->save();
        PHP;

        $this->assertTrue(
            $this->codeWritesField($directAssignment, 'status'),
            'Pola tidak menandai penugasan properti langsung diikuti save().'
        );

        $queryBuilderUpdate = <<<'PHP'
        <?php
        EntityArticle::where('id', $id)->update(['status' => 'published']);
        PHP;

        $this->assertTrue(
            $this->codeWritesField($queryBuilderUpdate, 'status'),
            'Pola tidak menandai EntityArticle::where(...)->update([...]) — bentuk yang lolos di SubscriptionPolicy Phase 2.'
        );

        $forceFillLegit = <<<'PHP'
        <?php
        $article->forceFill(['status' => 'published'])->save();
        PHP;

        $this->assertTrue(
            $this->codeWritesField($forceFillLegit, 'status'),
            'Pola tidak menandai forceFill() yang menulis status.'
        );

        $benign = [
            '        if ($article->status === "published") {',
            '        $this->assertSame("draft", $article->status);',
            '        $status = $article->status;',
        ];

        foreach ($benign as $sample) {
            $this->assertFalse(
                $this->codeWritesField("<?php\n".$sample, 'status'),
                "Pola menandai baris yang sah sebagai penulis: {$sample}"
            );
        }

        $docblock = <<<'PHP'
        <?php
        /**
         * Satu-satunya penulis $article->status = 'published' adalah
         * EntityArticlePublishingService.
         */
        class Contoh {}
        PHP;

        $this->assertFalse(
            $this->codeWritesField($docblock, 'status'),
            'Docblock yang membicarakan invarian ini ditandai sebagai kode penulis.'
        );
    }

    public function test_the_published_at_detector_actually_flags_both_forms(): void
    {
        $directAssignment = <<<'PHP'
        <?php
        $article->published_at = now();
        $article->save();
        PHP;

        $this->assertTrue($this->codeWritesField($directAssignment, 'published_at'));

        $queryBuilderUpdate = <<<'PHP'
        <?php
        EntityArticle::where('id', $id)->update(['published_at' => now()]);
        PHP;

        $this->assertTrue($this->codeWritesField($queryBuilderUpdate, 'published_at'));

        $benign = '        $when = $article->published_at;';
        $this->assertFalse($this->codeWritesField("<?php\n".$benign, 'published_at'));
    }

    /**
     * Dua subjek, satu perbedaan: `publish()` menulis status+tanggal;
     * `unpublish()` mengembalikannya — dan KEDUANYA lewat service yang
     * sama, satu-satunya penulis.
     */
    public function test_publish_then_unpublish_are_both_written_by_the_single_service(): void
    {
        $actor = User::factory()->create();
        $article = $this->createArticle();

        $service = app(EntityArticlePublishingService::class);

        $service->publish($article, $actor);
        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);

        $service->unpublish($article, $actor);
        $article->refresh();
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);
    }

    /**
     * Mass assignment: `status`/`published_at`/`slug` tidak fillable,
     * jadi `EntityArticle::create()`/`update()` dengan ketiganya
     * menumpang di payload tidak boleh menuliskannya.
     */
    public function test_mass_assignment_cannot_set_status_published_at_or_slug(): void
    {
        $article = $this->createArticle();

        $article->update([
            'status' => 'published',
            'published_at' => now(),
            'slug' => 'slug-dipaksa',
            'title' => 'Judul Baru',
        ]);

        $article->refresh();

        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);
        $this->assertNotSame('slug-dipaksa', $article->slug);
        $this->assertSame('Judul Baru', $article->title); // field yang sah tetap tertulis.
    }

    private function createArticle(array $attributes = []): EntityArticle
    {
        $user = User::factory()->create();
        $category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'name' => 'Entitas Artikel',
            'primary_category_id' => $category->id,
            'status' => 'published',
            'published_at' => now(),
            'created_by' => $user->id,
        ]);

        // forceCreate(): `entity_id`/`slug`/`created_by` SENGAJA bukan
        // fillable di model (§0.4) — di test ini perlu diisi langsung
        // untuk menyiapkan data, beda dari `EntityArticleController`
        // yang TIDAK PERNAH memakai forceCreate/forceFill untuk
        // kolom-kolom itu dari payload klien.
        return EntityArticle::forceCreate(array_merge([
            'entity_id' => $entity->id,
            'slug' => 'artikel-'.Str::random(8),
            'title' => 'Judul Probe',
            'body' => '<p>Isi probe.</p>',
            'created_by' => $user->id,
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

    private function codeWritesField(string $code, string $field): bool
    {
        $flat = $this->stripCommentsAndFlatten($code);
        $f = preg_quote($field, '/');

        $patterns = [
            "/\\\$\\w*article\\w*\\s*->\\s*(?:update|forceFill|fill)\\s*\\((?:(?!\\)\\s*;).)*?['\"]{$f}['\"]\\s*=>\\s*(\\S+?)\\s*[,\\]]/i",
            "/\\bEntityArticle\\s*::\\s*(?:create|updateOrCreate|insert|upsert)\\s*\\((?:(?!\\)\\s*;).)*?['\"]{$f}['\"]\\s*=>\\s*(\\S+?)\\s*[,\\]]/",
            "/\\bEntityArticle\\s*::\\s*(?:where\\w*|query|find\\w*)\\s*\\((?:(?!;).)*?->\\s*(?:update|upsert)\\s*\\((?:(?!;).)*?['\"]{$f}['\"]\\s*=>\\s*(\\S+?)\\s*[,\\]]/",
            "/['\"]entity_articles['\"]\\s*\\)(?:(?!;).)*?->\\s*(?:update|insert|upsert)\\s*\\((?:(?!;).)*?['\"]{$f}['\"]\\s*=>\\s*(\\S+?)\\s*[,\\]]/",
            "/\\\$\\w*article\\w*\\s*->\\s*{$f}\\s*=\\s*([^=;]+?)\\s*;/i",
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
