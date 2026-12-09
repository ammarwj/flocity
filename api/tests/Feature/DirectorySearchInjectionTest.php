<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasangan: istilah pencarian NORMAL vs istilah berisi simbol operator
 * `tsquery` pada `GET /api/directory` — keduanya WAJIB 200, yang pertama
 * menemukan, yang kedua kosong. Test istilah normal saja akan hijau walau
 * sanitasi `to_tsquery` tidak ada sama sekali.
 *
 * Terbukti lewat HTTP nyata 2026-12-09: `?q='` membalas 500 dengan SQL
 * mentah di body (`APP_DEBUG=true`), karena sanitasi lama memakai daftar
 * HITAM karakter yang melewatkan `'` dan `<`.
 */
class DirectorySearchInjectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::factory()->create(['slug' => 'uji-kategori', 'is_active' => true]);

        Entity::factory()->create([
            'name' => 'Warung Kopi Sinar',
            'slug' => 'warung-kopi-sinar',
            'primary_category_id' => $category->id,
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function test_normal_term_finds_the_entity(): void
    {
        $this->getJson('/api/directory?q=Warung')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_operator_symbols_never_reach_tsquery(): void
    {
        $hostileTerms = [
            "'",
            "''",
            '<->',
            '<',
            "' OR 1=1--",
            'zzz:*&|!()',
        ];

        foreach ($hostileTerms as $term) {
            $this->getJson('/api/directory?q='.urlencode($term))
                ->assertOk()
                ->assertJsonPath('meta.total', 0);
        }
    }
}
