<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsAdFixtures;
use Tests\TestCase;

/**
 * Form admin mengirim jam WIB beroffset (`+07:00`). Yang dibandingkan
 * SAAT-nya sebelum dan sesudah disimpan, bukan "PUT membalas 200":
 * offset yang hilang tetap membalas 200 sambil memajukan jadwal 7 jam.
 */
class WibScheduleRoundTripTest extends TestCase
{
    use BuildsAdFixtures, RefreshDatabase;

    public function test_saving_an_ad_repeatedly_without_touching_the_schedule_keeps_the_same_instant(): void
    {
        $this->fakeR2();
        $admin = $this->platformUser(['ads.manage']);
        $ad = $this->ad(['status' => 'draft']);
        $url = "/api/admin/advertisements/{$ad->ulid}";

        $payload = ['starts_at' => '2026-12-06T07:03:00+07:00', 'ends_at' => '2027-01-02T07:03:00+07:00'];

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($admin)->putJson($url, $payload)->assertOk();
            $ad->refresh();

            $this->assertSame('2026-12-06T00:03:00+00:00', $ad->starts_at->toIso8601String());
            $this->assertSame('2027-01-02T00:03:00+00:00', $ad->ends_at->toIso8601String());

            // Seperti form: baca nilai tersimpan, kirim balik sebagai WIB.
            $payload = [
                'starts_at' => $ad->starts_at->copy()->setTimezone('Asia/Jakarta')->toIso8601String(),
                'ends_at' => $ad->ends_at->copy()->setTimezone('Asia/Jakarta')->toIso8601String(),
            ];
        }
    }

    public function test_discount_code_window_stores_wib_and_utc_input_as_the_same_instant(): void
    {
        $wib = new DiscountCode(['starts_at' => '2026-12-06T07:03:00+07:00', 'ends_at' => null]);
        $utc = new DiscountCode(['starts_at' => Carbon::parse('2026-12-06T00:03:00Z'), 'ends_at' => null]);

        $this->assertSame('2026-12-06T00:03:00+00:00', $wib->starts_at->toIso8601String());
        $this->assertTrue($wib->starts_at->equalTo($utc->starts_at));
        $this->assertNull($wib->ends_at);
    }
}
