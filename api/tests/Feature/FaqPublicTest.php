<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /api/faqs` — publik, tanpa token (PRD §8.7, §19 poin 3).
 *
 * Setiap test di sini memakai MINIMAL DUA baris. Test satu baris akan
 * hijau walau urutan tidak pernah diterapkan dan walau bentuk daftar
 * berubah mulai baris kedua (CLAUDE.md Phase 4: `::collection()` pernah
 * mengirim kunci koleksi sebagai argumen kedua dan membocorkan bentuk
 * detail dari baris 1 ke atas).
 */
class FaqPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_sees_published_faqs_and_drafts_do_not_leak(): void
    {
        Faq::factory()->create(['question' => 'Apakah gratis?', 'sort_order' => 1]);
        Faq::factory()->create(['question' => 'Bisa banyak entitas?', 'sort_order' => 2]);
        Faq::factory()->draft()->create(['question' => 'Draft yang belum disetujui?']);

        $response = $this->getJson('/api/faqs')->assertOk();

        $questions = array_column($response->json('data'), 'question');

        $this->assertContains('Apakah gratis?', $questions);
        $this->assertContains('Bisa banyak entitas?', $questions);
        $this->assertNotContains('Draft yang belum disetujui?', $questions);
        $this->assertCount(2, $questions);
    }

    /**
     * Pembanding yang penting: anonim vs ber-token. Badan response harus
     * IDENTIK — kalau suatu hari guard global terpasang sembarangan,
     * yang pertama akan 401 sementara yang kedua tetap 200, dan test
     * satu subjek tidak akan menunjukkannya (CLAUDE.md §19 poin 3–4).
     */
    public function test_token_holder_and_anonymous_get_identical_body(): void
    {
        Faq::factory()->create(['question' => 'Pertama?', 'sort_order' => 1]);
        Faq::factory()->create(['question' => 'Kedua?', 'sort_order' => 2]);

        $anonymous = $this->getJson('/api/faqs')->assertOk();
        $authenticated = $this->actingAs(User::factory()->create())->getJson('/api/faqs')->assertOk();

        $this->assertSame($anonymous->json('data'), $authenticated->json('data'));
    }

    public function test_faqs_are_returned_in_sort_order_not_insertion_order(): void
    {
        Faq::factory()->create(['question' => 'Ketiga?', 'sort_order' => 30]);
        Faq::factory()->create(['question' => 'Pertama?', 'sort_order' => 10]);
        Faq::factory()->create(['question' => 'Kedua?', 'sort_order' => 20]);

        $questions = array_column($this->getJson('/api/faqs')->assertOk()->json('data'), 'question');

        $this->assertSame(['Pertama?', 'Kedua?', 'Ketiga?'], $questions);
    }

    /**
     * Bentuk kontrak publik, diperiksa pada DUA baris. `id` BIGINT tidak
     * pernah bocor (PRD §9.2); `sort_order`/`is_published` sengaja tidak
     * diterbitkan supaya tidak ada pembaca kedua yang mengurutkan atau
     * menyaring ulang di klien.
     */
    public function test_public_shape_is_the_same_on_every_row_and_hides_internal_columns(): void
    {
        Faq::factory()->create(['sort_order' => 1]);
        Faq::factory()->create(['sort_order' => 2]);

        $rows = $this->getJson('/api/faqs')->assertOk()->json('data');

        $this->assertCount(2, $rows);

        foreach ($rows as $index => $row) {
            $this->assertSame(
                ['ulid', 'question', 'answer'],
                array_keys($row),
                "Bentuk baris indeks {$index} berbeda dari kontrak publik."
            );
        }
    }
}
