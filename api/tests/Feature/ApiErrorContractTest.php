<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kontrak error API (docs/api-contract.md §2).
 *
 * Ditulis sesudah audit manual 2026-12-09 menemukan dua hal yang lolos
 * dari 92 test yang sudah ada — keduanya jenis bug yang tidak pernah
 * tertangkap test fitur, karena test fitur selalu mengirim token yang
 * benar dan memeriksa kode status, bukan isi pesannya:
 *
 *   1. Setiap endpoint privat membalas **500** ke pemanggil tanpa
 *      token, bukan 401. Default Laravel mengarahkan tamu ke route
 *      `login` yang tidak ada di aplikasi API-only, dan hasilnya
 *      "Route [login] not defined".
 *   2. Pesan 403 dan 404 berbahasa Inggris dari framework
 *      ("This action is unauthorized.") muncul apa adanya di
 *      antarmuka — padahal CLAUDE.md mewajibkan label dalam bahasa
 *      pengguna nonteknis.
 */
class ApiErrorContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, string>
     */
    public static function privateEndpoints(): array
    {
        return [
            ['/api/entities'],
            ['/api/auth/me'],
            ['/api/admin/users'],
            ['/api/admin/entities'],
            ['/api/admin/audit-logs'],
            ['/api/admin/verifications'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function publicEndpoints(): array
    {
        return [
            ['/api/directory'],
            ['/api/categories'],
            ['/api/regions/provinces'],
        ];
    }

    /**
     * Endpoint privat tanpa token wajib **401**, bukan 500.
     */
    #[DataProvider('privateEndpoints')]
    public function test_private_endpoint_returns_401_without_token(string $path): void
    {
        $response = $this->getJson($path);

        $this->assertSame(
            401,
            $response->status(),
            "{$path} membalas {$response->status()} tanpa token, bukan 401. ".
            'Kalau 500: redirect tamu ke route `login` yang tidak ada (lihat bootstrap/app.php).'
        );
    }

    /**
     * Tanpa header `Accept: application/json`.
     *
     * **Inilah jalur yang bug 500 sembunyi di dalamnya**, dan alasan 92
     * test sebelumnya tidak menangkapnya: `getJson()` selalu mengirim
     * `Accept: application/json`, dan dengan header itu Laravel membalas
     * 401 tanpa pernah mencoba redirect. Begitu header itu TIDAK ada —
     * yang terjadi pada klien HTTP biasa, `curl`, prefetch browser, dan
     * pemindai — middleware `Authenticate` mencoba route `login` yang
     * tidak ada dan hasilnya 500.
     *
     * Dibuktikan lewat request nyata: tanpa Accept → 500, dengan Accept
     * → 401, pada commit yang sama.
     *
     * @dataProvider privateEndpoints
     */
    #[DataProvider('privateEndpoints')]
    public function test_private_endpoint_returns_401_even_without_json_accept_header(string $path): void
    {
        $response = $this->get($path, ['Accept' => '*/*']);

        $this->assertSame(
            401,
            $response->status(),
            "{$path} membalas {$response->status()} tanpa token dan tanpa `Accept: application/json`. ".
            'Kalau 500: `redirectGuestsTo` belum dimatikan di bootstrap/app.php — aplikasi ini API-only '.
            'dan tidak punya route bernama `login`.'
        );
    }

    /**
     * Route publik WAJIB tetap terbuka tanpa token (PRD §19 poin 3–4).
     * Pasangan wajib dari test di atas: perbaikan 401 tidak boleh
     * berubah jadi "semuanya butuh login".
     */
    #[DataProvider('publicEndpoints')]
    public function test_public_endpoint_stays_open_without_token(string $path): void
    {
        $this->getJson($path)->assertOk();
    }

    /**
     * Pesan error berbahasa Indonesia, bukan kalimat framework.
     */
    public function test_401_message_is_indonesian(): void
    {
        $body = $this->getJson('/api/auth/me')->json();

        $this->assertArrayHasKey('message', $body);
        $this->assertStringNotContainsStringIgnoringCase(
            'unauthenticated',
            $body['message'],
            'Pesan 401 masih kalimat framework berbahasa Inggris.'
        );
        $this->assertStringNotContainsStringIgnoringCase('route [login]', $body['message']);
    }

    public function test_403_message_is_indonesian_and_hides_internals(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'name' => 'Entitas',
            'primary_category_id' => $category->id,
            'status' => 'draft',
            'created_by' => $owner->id,
        ]);

        $response = $this->actingAs($outsider, 'api')->getJson("/api/entities/{$entity->ulid}");

        $response->assertStatus(403);
        $body = $response->json();

        $this->assertStringNotContainsStringIgnoringCase(
            'this action is unauthorized',
            $body['message'] ?? '',
            'Pesan 403 masih kalimat framework berbahasa Inggris.'
        );

        // Internal tidak pernah ikut di response, bahkan saat error.
        foreach (['exception', 'file', 'line', 'trace'] as $internal) {
            $this->assertArrayNotHasKey(
                $internal,
                $body,
                "Response 403 membocorkan `{$internal}` — periksa APP_DEBUG di lingkungan ini."
            );
        }
    }

    public function test_404_message_is_indonesian(): void
    {
        $response = $this->getJson('/api/entities/tidak-pernah-ada-xyz/public');

        $response->assertStatus(404);
        $this->assertStringNotContainsStringIgnoringCase(
            'no query results',
            $response->json('message') ?? '',
            'Pesan 404 membocorkan kalimat Eloquent.'
        );
    }

    /**
     * 403 untuk "bukan anggota" dan "izin kurang" wajib **identik**.
     * Keduanya fakta berbeda tentang data orang lain; membedakannya
     * lewat pesan error adalah kebocoran yang pelan.
     */
    public function test_403_does_not_distinguish_non_member_from_insufficient_permission(): void
    {
        $owner = User::factory()->create();

        $category = Category::create([
            'slug' => 'kat-'.Str::random(8),
            'name' => 'Kategori',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $entity = Entity::create([
            'ulid' => (string) Str::ulid(),
            'slug' => 'ent-'.Str::random(8),
            'name' => 'Entitas',
            'primary_category_id' => $category->id,
            'status' => 'draft',
            'created_by' => $owner->id,
        ]);

        // Anggota tanpa izin: dibuat lewat jalur anggota, tanpa permission.
        $role = EntityRole::factory()->create(['slug' => 'operator']);
        $member = User::factory()->create();
        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $member->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        /*
         * Aksinya PUT, bukan GET. `EntityPolicy::view` sengaja berbasis
         * keanggotaan — anggota memang boleh melihat entitasnya, jadi
         * GET oleh anggota tanpa izin membalas 200 dan itu benar.
         * Yang dibandingkan di sini adalah aksi yang DITOLAK untuk
         * keduanya, supaya pesannya bisa dibandingkan.
         */
        $noPermission = $this->actingAs($member, 'api')
            ->putJson("/api/entities/{$entity->ulid}", ['name' => 'Coba Ubah']);

        $nonMember = $this->actingAs(User::factory()->create(), 'api')
            ->putJson("/api/entities/{$entity->ulid}", ['name' => 'Coba Ubah']);

        $this->assertSame(403, $nonMember->status());
        $this->assertSame(403, $noPermission->status());
        $this->assertSame(
            $nonMember->json('message'),
            $noPermission->json('message'),
            'Pesan 403 membedakan "bukan anggota" dari "izin kurang" — itu membocorkan keadaan data orang lain.'
        );
    }
}
