<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\User;
use App\Services\MidtransSnapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Audit keamanan Tahap 4 (`security`, 2026-12-09) — penyalahgunaan
 * endpoint checkout oleh pengelola yang MEMANG berhak.
 *
 * `SubscriptionCheckoutTest` menguji gerbangnya (403 vs 201). Test di
 * sini menguji apa yang bisa dilakukan SESUDAH lolos gerbang: memanggil
 * endpoint berulang-ulang, dan membeli paket bernominal nol. Keduanya
 * ditemukan lewat serangan HTTP nyata terhadap container dev.
 */
class SubscriptionCheckoutAbuseTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSnap(): void
    {
        $this->mock(MidtransSnapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('token')->andReturn([
                'snap_token' => 'snap-token-palsu',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/palsu',
            ]);
        });
    }

    private function ownerFor(Entity $entity): User
    {
        $permission = Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );

        $role = EntityRole::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $permission->id,
            'created_at' => now(),
        ]);

        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    private function checkout(User $user, Entity $entity, Plan $plan, string $period = 'monthly'): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->postJson("/api/entities/{$entity->ulid}/checkout", [
                'plan' => $plan->ulid,
                'billing_period' => $period,
            ]);
    }

    /**
     * CHECKOUT PUNYA RATE LIMIT.
     *
     * Ditemukan lewat serangan nyata: 25 request berurutan dari satu
     * owner menghasilkan **25 invoice `pending` dan 25 transaksi Snap**,
     * semuanya 201. Tiap request adalah satu HTTP keluar ke Midtrans dan
     * satu baris permanen di `invoices` — jadi endpoint ini adalah
     * penguat beban ke gateway pembayaran kita sendiri, dan tabel
     * tagihan yang bisa dipenuhi satu akun.
     *
     * PRD §11.2 mewajibkan rate limiting; `CLAUDE.md` menyebut login,
     * reset, formulir, dan pencarian — checkout menyentuh uang dan
     * memanggil pihak ketiga, jadi ia lebih berhak punya limit daripada
     * pencarian.
     *
     * Pembanding di test yang sama: request pertama tetap 201. Limit yang
     * memblokir semuanya bukan limit, itu endpoint mati.
     */
    public function test_checkout_is_rate_limited_per_account(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000, 'price_yearly' => 200000]);
        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $first = $this->checkout($owner, $entity, $plan);
        $first->assertCreated();

        $statuses = [$first->status()];

        for ($i = 0; $i < 20; $i++) {
            $statuses[] = $this->checkout($owner, $entity, $plan)->status();
        }

        $this->assertContains(
            429,
            $statuses,
            '21 checkout berturut dari satu akun semuanya lolos — tiap satu adalah invoice permanen '
            .'dan satu transaksi Snap di Midtrans (PRD §11.2 rate limiting).'
        );
    }

    /**
     * PAKET BERNOMINAL NOL TIDAK BISA DI-CHECKOUT.
     *
     * Ditemukan lewat serangan nyata: checkout paket `free` (harga 0)
     * membalas **500** dengan pesan mentah dari SDK Midtrans
     * (`transaction_details.gross_amount must be greater than or equal
     * to 0.01`) plus stack trace berisi path absolut `vendor/`, dan
     * MENINGGALKAN satu invoice `pending` bernominal 0 yang tidak akan
     * pernah bisa dibayar.
     *
     * Paket Free bukan sesuatu yang dibeli (CLAUDE.md "Paket & batas
     * fitur": profil dasar gratis selamanya) — dan penolakannya harus
     * datang dari NOMINAL, bukan dari nama paket, karena nama paket
     * tidak boleh ada di dalam kode.
     *
     * Pembandingnya di test yang sama: paket berbayar tetap 201.
     */
    public function test_zero_amount_plan_cannot_be_checked_out_and_leaves_no_invoice(): void
    {
        $this->fakeSnap();

        $gratis = Plan::factory()->create(['price_monthly' => 0, 'price_yearly' => 0]);
        $berbayar = Plan::factory()->create(['price_monthly' => 20000, 'price_yearly' => 200000]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $response = $this->checkout($owner, $entity, $gratis);

        $this->assertSame(
            422,
            $response->status(),
            "Checkout paket bernominal 0 tidak ditolak 422 (status: {$response->status()})."
        );

        $this->assertStringNotContainsString(
            'Midtrans',
            $response->getContent(),
            'Balasan checkout membocorkan pesan internal SDK pembayaran.'
        );

        $this->assertSame(
            0,
            Invoice::count(),
            'Checkout yang ditolak meninggalkan invoice pending bernominal 0 yang tidak bisa dibayar.'
        );

        $this->assertSame(0, Payment::count());

        // PEMBANDING: paket berbayar pada endpoint yang sama → 201.
        $this->checkout($owner, $entity, $berbayar)->assertCreated();
        $this->assertSame(1, Invoice::count());
    }

    /**
     * Periode yang harganya belum diisi admin (`price_yearly` NULL)
     * juga ditolak 422, bukan jadi invoice nol rupiah.
     *
     * Kolom `price_yearly` memang nullable di schema, jadi keadaan ini
     * bisa dibuat admin lewat dashboard Tahap 3 tanpa melanggar apa pun
     * — dan `InvoiceService` menerjemahkan NULL jadi `0`.
     */
    public function test_period_without_a_price_is_rejected(): void
    {
        $this->fakeSnap();

        $plan = Plan::factory()->create(['price_monthly' => 20000, 'price_yearly' => null]);

        $entity = Entity::factory()->create();
        $owner = $this->ownerFor($entity);

        $this->checkout($owner, $entity, $plan, 'yearly')->assertStatus(422);
        $this->assertSame(0, Invoice::count());

        // PEMBANDING: periode bulanan paket yang sama punya harga → 201.
        $this->checkout($owner, $entity, $plan, 'monthly')->assertCreated();
    }
}
