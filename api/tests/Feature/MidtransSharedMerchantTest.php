<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\PlatformRole;
use App\Models\User;
use App\Services\MidtransSnapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Midtrans\Config as MidtransConfig;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Akun merchant Midtrans dipakai BERSAMA flo-event, dan URL notifikasi +
 * Finish Redirect URL di dashboard milik flo-event. Dua hal yang menjaga
 * Flocity dari keduanya: header `X-Override-Notification` dan
 * `callbacks.finish` di tiap transaksi.
 */
class MidtransSharedMerchantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://flocity.id']);
        MidtransConfig::$curlOptions = [];
        MidtransConfig::$overrideNotifUrl = null;
        MidtransConfig::$appendNotifUrl = null;
    }

    protected function tearDown(): void
    {
        MidtransConfig::$curlOptions = [];
        MidtransConfig::$overrideNotifUrl = null;

        parent::tearDown();
    }

    public function test_notification_url_is_never_empty_and_points_at_flocity_webhook(): void
    {
        $url = (string) config('midtrans.notification_url');

        $this->assertNotSame('', $url);
        $this->assertStringEndsWith('/api/webhooks/midtrans', $url);
        $this->assertTrue(app('router')->getRoutes()->match(
            request()->create('/api/webhooks/midtrans', 'POST')
        )->uri() === 'api/webhooks/midtrans');
    }

    public function test_every_request_overrides_dashboard_notification_url_without_piling_up_headers(): void
    {
        config(['midtrans.notification_url' => 'https://api.flocity.id/api/webhooks/midtrans']);

        // Header basi dari transaksi sebelumnya di proses yang sama, persis
        // yang `ApiRequestor` tinggalkan di static `$curlOptions`.
        MidtransConfig::$curlOptions = [CURLOPT_HTTPHEADER => ['X-Override-Notification: https://stale.test']];
        MidtransConfig::$appendNotifUrl = 'https://floevent.id/api/webhooks/midtrans';

        $route = new ReflectionMethod(MidtransSnapService::class, 'routeNotificationsHere');
        $route->invoke(app(MidtransSnapService::class));

        $this->assertSame('https://api.flocity.id/api/webhooks/midtrans', MidtransConfig::$overrideNotifUrl);
        $this->assertNull(MidtransConfig::$appendNotifUrl, 'Append mengirim salinan ke URL dashboard milik flo-event.');
        $this->assertSame([], MidtransConfig::$curlOptions);
    }

    public function test_finish_url_follows_super_admin_setting_for_the_same_invoice(): void
    {
        $invoice = Invoice::factory()->create();
        $invoice->load('entity');
        $snap = app(MidtransSnapService::class);

        $before = $snap->params($invoice)['callbacks']['finish'];
        $this->assertSame(
            "https://flocity.id/dashboard/entitas/{$invoice->entity->ulid}/langganan/selesai?invoice={$invoice->ulid}",
            $before
        );

        $role = PlatformRole::firstOrCreate(['slug' => 'super_admin'], ['name' => 'super_admin']);
        $super = User::factory()->create(['platform_role_id' => $role->id]);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($super))
            ->putJson('/api/admin/settings/payment', ['finish_url' => 'https://flocity.id/tagihan/{entity}/{invoice}'])
            ->assertOk();

        $after = $snap->params($invoice)['callbacks']['finish'];
        $this->assertSame("https://flocity.id/tagihan/{$invoice->entity->ulid}/{$invoice->ulid}", $after);
        $this->assertNotSame($before, $after);

        // Nominal & order id tidak ikut berubah karena setelan ini.
        $params = $snap->params($invoice);
        $this->assertSame($invoice->number, $params['transaction_details']['order_id']);
        $this->assertSame($invoice->amount, $params['transaction_details']['gross_amount']);
    }
}
