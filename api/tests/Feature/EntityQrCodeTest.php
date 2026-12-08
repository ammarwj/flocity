<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use SimpleSoftwareIO\QrCode\Generator;
use Tests\TestCase;

/**
 * CLAUDE.md "slug profil stabil" — QR dibuat dari URL profil TERKINI
 * tiap dipanggil, tidak pernah dari slug yang dibakar permanen ke
 * dalam gambar.
 *
 * `simple-qrcode`/`bacon-qr-code` tidak expose cara "decode balik" dari
 * gambar, tapi rendering SVG-nya DETERMINISTIK untuk payload yang
 * sama (dibuktikan manual sebelum test ini ditulis) — jadi test
 * membandingkan byte SVG yang dihasilkan `EntityQrCodeService` dengan
 * byte SVG yang dibangun independen dari string URL yang BENAR.
 * Kalau service membakar URL lama atau salah menyusun path, dua byte
 * ini tidak akan sama.
 */
class EntityQrCodeTest extends TestCase
{
    use RefreshDatabase;

    private function ownerUser(Entity $entity): User
    {
        $role = EntityRole::factory()->create(['slug' => 'owner']);
        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function token(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    private function expectedSvgFor(string $url): string
    {
        return (string) (new Generator)->format('svg')->size(400)->margin(1)->generate($url);
    }

    public function test_qr_code_encodes_the_entitys_current_profile_url(): void
    {
        $category = Category::factory()->create(['slug' => 'kopi']);
        $entity = Entity::factory()->create([
            'slug' => 'warung-kopi-asli',
            'primary_category_id' => $category->id,
        ]);
        $owner = $this->ownerUser($entity);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token($owner))
            ->get("/api/entities/{$entity->ulid}/qr");

        $response->assertOk();
        $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));

        $expectedUrl = rtrim((string) config('app.frontend_url'), '/').'/kopi/warung-kopi-asli';

        // PEMBANDING: byte SVG respons vs byte SVG dari URL yang BENAR
        // secara independen — bukan hanya "status 200".
        $this->assertSame($this->expectedSvgFor($expectedUrl), $response->getContent());

        // Negatif: URL yang SALAH (slug lain) menghasilkan byte BEDA,
        // membuktikan perbandingan di atas benar-benar sensitif.
        $this->assertNotSame(
            $this->expectedSvgFor(rtrim((string) config('app.frontend_url'), '/').'/kopi/slug-lain'),
            $response->getContent()
        );
    }

    /**
     * Slug diganti langsung lewat model (di luar lingkup tugas ini:
     * endpoint update entitas dengan redirect slug lama dikerjakan
     * agent lain) -> panggilan `/qr` BERIKUTNYA mengikuti slug BARU.
     * Membuktikan service tidak nge-hardcode/cache URL lama.
     */
    public function test_qr_code_follows_slug_after_it_changes(): void
    {
        $category = Category::factory()->create(['slug' => 'kopi']);
        $entity = Entity::factory()->create([
            'slug' => 'warung-lama',
            'primary_category_id' => $category->id,
        ]);
        $owner = $this->ownerUser($entity);

        $firstResponse = $this->withHeader('Authorization', 'Bearer '.$this->token($owner))
            ->get("/api/entities/{$entity->ulid}/qr");

        $entity->update(['slug' => 'warung-baru']);

        // Lihat catatan di EntityMediaAuthorizationTest: `tymon.jwt`
        // ber-scope request, jadi token hasil parse di panggilan
        // pertama tetap ter-cache tanpa reset ini.
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        $secondResponse = $this->withHeader('Authorization', 'Bearer '.$this->token($owner))
            ->get("/api/entities/{$entity->ulid}/qr");

        $base = rtrim((string) config('app.frontend_url'), '/');

        $this->assertSame($this->expectedSvgFor("{$base}/kopi/warung-lama"), $firstResponse->getContent());
        $this->assertSame($this->expectedSvgFor("{$base}/kopi/warung-baru"), $secondResponse->getContent());

        // PEMBANDING INTI: dua respons dari endpoint yang SAMA, waktu
        // berbeda, byte-nya WAJIB beda — kalau service membakar slug
        // lama, keduanya akan identik dan test ini merah.
        $this->assertNotSame($firstResponse->getContent(), $secondResponse->getContent());
    }

    public function test_account_cannot_fetch_qr_for_another_accounts_entity(): void
    {
        $category = Category::factory()->create(['slug' => 'kopi']);
        $entityOfB = Entity::factory()->create([
            'slug' => 'milik-b',
            'primary_category_id' => $category->id,
        ]);
        $this->ownerUser($entityOfB);

        $userA = User::factory()->create();

        $this->withHeader('Authorization', 'Bearer '.$this->token($userA))
            ->get("/api/entities/{$entityOfB->ulid}/qr")
            ->assertForbidden();
    }
}
