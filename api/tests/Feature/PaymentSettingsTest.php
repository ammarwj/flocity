<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PlatformRole;
use App\Models\User;
use App\Support\MidtransFinishUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * `GET/PUT /api/admin/settings/payment` — finish URL Snap yang bisa
 * diubah super admin tanpa deploy (`MidtransFinishUrl`).
 *
 * Tiap penolakan diuji dengan MEMBANDINGKAN nilai yang selamat sesudahnya:
 * assert 422/403 saja lolos di build yang menulis dulu baru menolak.
 */
class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/settings/payment';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://flocity.id']);
    }

    private function platformUser(string $slug): User
    {
        $role = PlatformRole::firstOrCreate(['slug' => $slug], ['name' => $slug]);

        return User::factory()->create(['platform_role_id' => $role->id]);
    }

    private function putSettings(User $user, mixed $finishUrl): TestResponse
    {
        // Guard JWT menyimpan user request pertama selama satu test;
        // tanpa ini aktor kedua dinilai sebagai aktor pertama.
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->putJson(self::URL, ['finish_url' => $finishUrl]);
    }

    public function test_only_super_admin_can_read_or_write_and_a_refused_write_changes_nothing(): void
    {
        $super = $this->platformUser('super_admin');
        $admin = $this->platformUser('admin');
        $citizen = User::factory()->create();

        $custom = 'https://flocity.id/tagihan/{invoice}';

        $this->putSettings($admin, 'https://flocity.id/admin-was-here/{invoice}')->assertForbidden();
        $this->putSettings($citizen, 'https://flocity.id/citizen-was-here/{invoice}')->assertForbidden();
        $this->assertNull(MidtransFinishUrl::override());

        $this->putSettings($super, $custom)->assertOk()->assertJsonPath('data.finish_url', $custom);

        $this->putSettings($admin, 'https://flocity.id/admin-was-here/{invoice}')->assertForbidden();
        $this->assertSame($custom, MidtransFinishUrl::override());

        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($admin))
            ->getJson(self::URL)->assertForbidden();
    }

    public function test_rejected_urls_leave_the_previous_override_in_place(): void
    {
        $super = $this->platformUser('super_admin');
        $good = 'https://flocity.id/dashboard/entitas/{entity}/langganan/selesai?invoice={invoice}&src=snap';

        $this->putSettings($super, $good)->assertOk();

        foreach ([
            'https://floevent.id/selesai?invoice={invoice}',       // domain lain
            'https://flocity.id.evil.test/x?invoice={invoice}',    // akhiran palsu
            'https://flocity.id@evil.test/x',                      // userinfo
            'javascript:alert(1)//flocity.id',                     // skema
            'https://flocity.id/x?invoice={invoce}',               // salah ketik placeholder
            'https://flocity.id/x y',                              // spasi
        ] as $bad) {
            $this->putSettings($super, $bad)->assertStatus(422)->assertJsonValidationErrors('finish_url');
            $this->assertSame($good, MidtransFinishUrl::override(), "Nilai lama hilang sesudah menolak: {$bad}");
        }

        // Subdomain Flocity sah.
        $this->putSettings($super, 'https://app.flocity.id/selesai/{invoice}')->assertOk();
    }

    public function test_saving_the_default_deletes_the_row_while_a_real_change_keeps_one(): void
    {
        $super = $this->platformUser('super_admin');

        $this->putSettings($super, MidtransFinishUrl::defaultTemplate())->assertOk()
            ->assertJsonPath('data.finish_url', null)
            ->assertJsonPath('data.effective_finish_url', MidtransFinishUrl::defaultTemplate());
        $this->assertDatabaseMissing('platform_settings', ['key' => 'midtrans_finish_url']);

        $this->putSettings($super, 'https://flocity.id/bayar/{invoice}')->assertOk()
            ->assertJsonPath('data.effective_finish_url', 'https://flocity.id/bayar/{invoice}');
        $this->assertDatabaseHas('platform_settings', ['key' => 'midtrans_finish_url', 'updated_by' => $super->id]);

        // Kosong = kembali ke default, bukan "tanpa finish URL".
        $this->putSettings($super, '   ')->assertOk()
            ->assertJsonPath('data.effective_finish_url', MidtransFinishUrl::defaultTemplate());
        $this->assertDatabaseMissing('platform_settings', ['key' => 'midtrans_finish_url']);
    }

    public function test_audit_log_records_actor_for_a_change_and_nothing_for_a_same_value_save(): void
    {
        $super = $this->platformUser('super_admin');
        $custom = 'https://flocity.id/bayar/{invoice}';

        $this->putSettings($super, $custom)->assertOk();
        $this->putSettings($super, $custom)->assertOk();

        $logs = AuditLog::where('action', 'platform_setting.updated')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($super->id, $logs[0]->actor_id);
        $this->assertSame($custom, $logs[0]->changes['to']);
        $this->assertSame(MidtransFinishUrl::defaultTemplate(), $logs[0]->changes['from']);

        $this->putSettings($super, null)->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'platform_setting.updated')->count());
    }

    public function test_finish_url_key_is_required_in_the_payload(): void
    {
        $super = $this->platformUser('super_admin');
        $this->putSettings($super, 'https://flocity.id/bayar/{invoice}')->assertOk();

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($super))
            ->putJson(self::URL, [])
            ->assertStatus(422);

        $this->assertSame('https://flocity.id/bayar/{invoice}', MidtransFinishUrl::override());
    }
}
