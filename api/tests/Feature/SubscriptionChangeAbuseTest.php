<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityMemberPermission;
use App\Models\EntityRole;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Audit keamanan Tahap 5 (`security`, 2026-12-09) — penyalahgunaan
 * endpoint langganan oleh pengelola yang MEMANG berhak, plus isolasi
 * granular per-izin.
 *
 * Pola sejajar `SubscriptionCheckoutAbuseTest`:
 * `SubscriptionChangeTest` menguji gerbangnya (403 vs 200), test di sini
 * menguji apa yang bisa dilakukan SESUDAH lolos gerbang. Keduanya
 * ditemukan lewat serangan HTTP nyata terhadap container dev.
 */
class SubscriptionChangeAbuseTest extends TestCase
{
    use RefreshDatabase;

    private function subscriptionPermission(): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => 'entity.subscription.manage'],
            ['scope' => 'entity', 'description' => 'Kelola langganan']
        );
    }

    private function roleWithSubscriptionPermission(string $slug): EntityRole
    {
        $role = EntityRole::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'role_scope' => 'entity',
            'permission_id' => $this->subscriptionPermission()->id,
            'created_at' => now(),
        ]);

        return $role;
    }

    private function ownerFor(Entity $entity): User
    {
        $user = User::factory()->create();

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $this->roleWithSubscriptionPermission('owner')->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    /**
     * Operator = role TANPA `entity.subscription.manage` di lantainya.
     * `$grant` menirukan owner yang memberi izin itu satu per satu lewat
     * `entity_member_permissions` — jalur yang `PermissionSeeder` sebut
     * sebagai satu-satunya cara operator mendapatkannya.
     */
    private function operatorFor(Entity $entity, bool $grant): User
    {
        $role = EntityRole::firstOrCreate(['slug' => 'operator'], ['name' => 'Operator']);

        $user = User::factory()->create();

        $member = EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $user->id,
            'entity_role_id' => $role->id,
            'accepted_at' => now(),
        ]);

        if ($grant) {
            EntityMemberPermission::create([
                'entity_member_id' => $member->id,
                'permission_id' => $this->subscriptionPermission()->id,
                'effect' => 'grant',
            ]);
        }

        return $user;
    }

    private function requestAs(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        $request = $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user));

        return match ($method) {
            'GET' => $request->getJson($uri),
            'POST' => $request->postJson($uri, $data),
            'DELETE' => $request->deleteJson($uri),
            default => throw new \InvalidArgumentException("Metode tidak didukung: {$method}"),
        };
    }

    private function subscribedEntity(Plan $plan): Entity
    {
        $entity = Entity::factory()->create();

        Subscription::create([
            'entity_id' => $entity->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'billing_period' => 'monthly',
            'started_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $entity;
    }

    /**
     * POST/DELETE DOWNGRADE PUNYA RATE LIMIT.
     *
     * Ditemukan lewat serangan nyata terhadap container dev: **35 POST
     * dalam 1 detik → 35× 200**, 35 baris `subscription_history` dan 35
     * baris `audit_logs`, nol 429.
     *
     * Catatan backend "cukup throttle default aplikasi" tidak berlaku:
     * `bootstrap/app.php` TIDAK memasang `throttle:api` ke grup `api`,
     * jadi tanpa `throttle:` eksplisit di route-nya tidak ada batas apa
     * pun. Yang dibanjiri adalah dua tabel yang justru harus bisa
     * dibaca saat insiden — dan `subscription_history` adalah data yang
     * Tahap 7 tampilkan ke user sendiri.
     *
     * Pembanding di test yang sama: request pertama tetap 200. Limit
     * yang memblokir semuanya bukan limit, itu endpoint mati.
     */
    public function test_downgrade_is_rate_limited_per_account(): void
    {
        $plan = Plan::factory()->create();
        $target = Plan::factory()->create();
        $entity = $this->subscribedEntity($plan);
        $owner = $this->ownerFor($entity);

        $uri = "/api/entities/{$entity->ulid}/subscription/downgrade";

        $first = $this->requestAs($owner, 'POST', $uri, ['plan' => $target->ulid]);
        $first->assertOk();

        $statuses = [$first->status()];

        for ($i = 0; $i < 20; $i++) {
            $statuses[] = $this->requestAs($owner, 'POST', $uri, ['plan' => $target->ulid])->status();
        }

        $this->assertContains(
            429,
            $statuses,
            'POST .../subscription/downgrade tidak pernah membalas 429: satu akun bisa membanjiri subscription_history dan audit_logs.'
        );

        $this->assertLessThan(
            21,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Rate limit tidak menahan penulisan subscription_history.'
        );
    }

    /**
     * DELETE punya limit sendiri — ia penulis `audit_logs` juga (pada
     * jalur yang BENAR-BENAR membatalkan sesuatu), dan limit POST tidak
     * menutupinya: keduanya `throttle` terpisah per-route.
     */
    public function test_cancel_downgrade_is_rate_limited_per_account(): void
    {
        $plan = Plan::factory()->create();
        $entity = $this->subscribedEntity($plan);
        $owner = $this->ownerFor($entity);

        $uri = "/api/entities/{$entity->ulid}/subscription/downgrade";

        $first = $this->requestAs($owner, 'DELETE', $uri);
        $first->assertOk();

        $statuses = [$first->status()];

        for ($i = 0; $i < 20; $i++) {
            $statuses[] = $this->requestAs($owner, 'DELETE', $uri)->status();
        }

        $this->assertContains(
            429,
            $statuses,
            'DELETE .../subscription/downgrade tidak pernah membalas 429.'
        );
    }

    /**
     * IZIN GRANULAR, bukan "anggota atau bukan".
     *
     * Tiga subjek pada entitas yang SAMA, endpoint yang SAMA:
     * bukan-anggota → 403, operator TANPA izin → 403, operator DENGAN
     * izin per-anggota → 200. Pembanding owner ada di
     * `SubscriptionChangeTest`.
     *
     * Operator tanpa izin adalah subjek yang paling mudah terlewat: ia
     * anggota sah entitas itu, jadi gate yang hanya bertanya
     * "anggota?" akan meloloskannya untuk membelanjakan uang entitas.
     * Diverifikasi lewat HTTP nyata di container dev sebelum ditulis
     * sebagai test.
     */
    public function test_member_without_the_subscription_permission_is_forbidden_while_granted_member_is_allowed(): void
    {
        $plan = Plan::factory()->create();
        $target = Plan::factory()->create();
        $entity = $this->subscribedEntity($plan);

        // Pastikan lantai role `owner` memang punya permission-nya,
        // supaya `operator` di bawah benar-benar berbeda karena IZIN,
        // bukan karena permission-nya belum ada di tabel sama sekali.
        $this->ownerFor($entity);

        $stranger = User::factory()->create();
        $operatorTanpaIzin = $this->operatorFor($entity, grant: false);
        $operatorDenganIzin = $this->operatorFor($entity, grant: true);

        $get = "/api/entities/{$entity->ulid}/subscription";
        $downgrade = "/api/entities/{$entity->ulid}/subscription/downgrade";

        foreach ([$stranger, $operatorTanpaIzin] as $label => $user) {
            $this->requestAs($user, 'GET', $get)->assertForbidden();
            $this->requestAs($user, 'POST', $downgrade, ['plan' => $target->ulid])->assertForbidden();
            $this->requestAs($user, 'DELETE', $downgrade)->assertForbidden();
        }

        // PEMBANDING: anggota ber-role IDENTIK dengan yang di atas,
        // bedanya hanya satu baris `entity_member_permissions`.
        $this->requestAs($operatorDenganIzin, 'GET', $get)->assertOk();
        $this->requestAs($operatorDenganIzin, 'POST', $downgrade, ['plan' => $target->ulid])->assertOk();
        $this->requestAs($operatorDenganIzin, 'DELETE', $downgrade)->assertOk();

        // Operator yang ditolak tidak boleh meninggalkan jejak tulis.
        $this->assertSame(
            1,
            DB::table('subscription_history')->where('entity_id', $entity->id)->count(),
            'Hanya satu POST yang seharusnya berhasil (operator dengan izin).'
        );
    }

    /**
     * FIELD ASING DI BODY TIDAK MENEMBUS KE `subscriptions`.
     *
     * `Subscription::$fillable` berisi `plan_id`, `status`, `ends_at`,
     * `billing_period` — semua kolom yang kalau bisa ditulis klien
     * berarti langganan Premium abadi gratis. `scheduleDowngrade()`
     * memakai `forceFill(['scheduled_plan_id' => ...])` dengan array
     * literal, jadi body request tidak pernah menyentuhnya; test ini
     * yang menjaga agar itu tidak berubah jadi `forceFill($request->all())`
     * atau `fill()` diam-diam.
     *
     * Diverifikasi lewat HTTP nyata: semua field asing diabaikan, 200.
     */
    public function test_foreign_fields_in_the_downgrade_body_never_reach_the_subscription_row(): void
    {
        $plan = Plan::factory()->create();
        $target = Plan::factory()->create();
        $lain = Plan::factory()->create();
        $entity = $this->subscribedEntity($plan);
        $owner = $this->ownerFor($entity);

        $subscription = Subscription::where('entity_id', $entity->id)->firstOrFail();
        $sebelum = $subscription->only([
            'ulid', 'entity_id', 'plan_id', 'status', 'billing_period', 'started_at', 'ends_at', 'cancelled_at',
        ]);

        $this->requestAs($owner, 'POST', "/api/entities/{$entity->ulid}/subscription/downgrade", [
            'plan' => $target->ulid,
            'plan_id' => $lain->id,
            'scheduled_plan_id' => $lain->id,
            'status' => 'cancelled',
            'billing_period' => 'yearly',
            'started_at' => '2000-01-01T00:00:00Z',
            'ends_at' => '2099-01-01T00:00:00Z',
            'cancelled_at' => '2026-01-01T00:00:00Z',
            'entity_id' => 999999,
            'ulid' => 'DIBAJAK',
        ])->assertOk();

        $sesudah = $subscription->refresh()->only([
            'ulid', 'entity_id', 'plan_id', 'status', 'billing_period', 'started_at', 'ends_at', 'cancelled_at',
        ]);

        $this->assertEquals(
            $sebelum,
            $sesudah,
            'Field asing di body POST downgrade menembus ke baris subscriptions.'
        );

        // Satu-satunya kolom yang BOLEH berubah, dan nilainya dari
        // `plan` yang tervalidasi — bukan dari `scheduled_plan_id` di body.
        $this->assertSame($target->id, $subscription->scheduled_plan_id);
    }

    /**
     * PAKET YANG SUDAH DIMATIKAN ADMIN TIDAK BISA DIJADIKAN TUJUAN.
     *
     * `Rule::exists(...)->where('is_active', true)` di
     * `StoreDowngradeRequest` adalah satu-satunya yang menjaga ini —
     * `SubscriptionChangeService` tidak memeriksa `is_active` sama
     * sekali, jadi baris aturan itu hilang berarti entitas bisa
     * dijadwalkan turun ke paket yang tidak ada lagi di daftar harga,
     * dan Tahap 6 akan benar-benar memindahkannya ke situ.
     *
     * Pembandingnya paket aktif pada endpoint yang sama → 200.
     */
    public function test_inactive_plan_cannot_be_scheduled_as_the_downgrade_target(): void
    {
        $plan = Plan::factory()->create();
        $mati = Plan::factory()->create(['is_active' => false]);
        $hidup = Plan::factory()->create(['is_active' => true]);

        $entity = $this->subscribedEntity($plan);
        $owner = $this->ownerFor($entity);

        $uri = "/api/entities/{$entity->ulid}/subscription/downgrade";

        $this->requestAs($owner, 'POST', $uri, ['plan' => $mati->ulid])->assertStatus(422);

        $this->assertNull(
            Subscription::where('entity_id', $entity->id)->firstOrFail()->scheduled_plan_id,
            'Paket non-aktif tertulis sebagai scheduled_plan_id.'
        );

        $this->assertSame(
            0,
            AuditLog::where('action', 'subscription.downgrade_scheduled')->count(),
            'Downgrade yang ditolak 422 tetap menulis audit log.'
        );

        // PEMBANDING.
        $this->requestAs($owner, 'POST', $uri, ['plan' => $hidup->ulid])->assertOk();
    }

    /**
     * RESPONSE LANGGANAN TIDAK MEMBOCORKAN HARGA, EMAIL, ATAU KOLOM
     * INTERNAL.
     *
     * `SubscriptionResource` memetakan paket jadi `{slug, name}` saja.
     * Serializer yang mengembalikan seluruh model `Plan` akan ikut
     * membawa `price_monthly`/`price_yearly` dan primary key
     * auto-increment — yang pertama membuat harga paket lain terbaca
     * dari dashboard entitas mana pun, yang kedua melanggan CLAUDE.md
     * "jangan bocorkan primary key auto-increment".
     */
    public function test_subscription_response_leaks_no_prices_ids_or_internal_columns(): void
    {
        $plan = Plan::factory()->create(['price_monthly' => 123456, 'price_yearly' => 1234560]);
        $entity = $this->subscribedEntity($plan);
        $owner = $this->ownerFor($entity);

        $response = $this->requestAs($owner, 'GET', "/api/entities/{$entity->ulid}/subscription");

        $response->assertOk();

        $body = $response->getContent();

        foreach (['123456', '1234560', 'price_monthly', 'price_yearly', 'plan_id', 'entity_id', $owner->email] as $bocor) {
            $this->assertStringNotContainsString(
                (string) $bocor,
                $body,
                "Response langganan membocorkan `{$bocor}`."
            );
        }

        $response->assertJsonStructure([
            'data' => ['plan' => ['slug', 'name'], 'gallery_limit', 'started_at', 'ends_at', 'status', 'scheduled_plan'],
        ]);

        $this->assertSame(
            ['plan', 'gallery_limit', 'started_at', 'ends_at', 'status', 'scheduled_plan'],
            array_keys($response->json('data')),
            'Bentuk SubscriptionResource bertambah kolom tanpa ditinjau.'
        );
    }

    /**
     * FIELD `gallery` TIDAK PERNAH SAMPAI KE ANONIM UNTUK ENTITAS
     * NON-PUBLISHED.
     *
     * Field baru di `EntityPublicResource` adalah permukaan baru: ia
     * memuat URL R2 tiap foto. `DirectoryController` menjaga ini lewat
     * scope `published()` di `index()` DAN `show()` — dua jalur, dua
     * assert, karena satu jalur yang lupa cukup untuk membocorkan galeri
     * draft.
     *
     * Pembandingnya entitas published dengan foto yang sama → galeri
     * tampil. Test yang hanya meng-assert 404 pada draft akan hijau
     * walau galeri published juga kosong karena alasan salah.
     */
    public function test_gallery_field_never_reaches_anonymous_visitors_for_unpublished_entities(): void
    {
        $draft = Entity::factory()->create(['status' => 'draft', 'published_at' => null]);
        $published = Entity::factory()->create(['status' => 'published', 'published_at' => now()]);

        $this->getJson("/api/entities/{$draft->slug}/public")->assertNotFound();

        $directory = $this->getJson('/api/directory');
        $directory->assertOk();

        $this->assertStringNotContainsString(
            $draft->slug,
            $directory->getContent(),
            'Entitas draft muncul di direktori publik.'
        );

        // PEMBANDING: entitas published pada endpoint yang sama punya
        // field `gallery` — jadi 404 di atas bukan kebetulan karena
        // field-nya tidak pernah dirender untuk siapa pun.
        $this->getJson("/api/entities/{$published->slug}/public")
            ->assertOk()
            ->assertJsonStructure(['data' => ['gallery']]);
    }
}
