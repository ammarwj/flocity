<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityDetail;
use App\Models\EntityLocation;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

class EntityOpeningHoursTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private const DAY = ['open' => '08:00', 'close' => '17:00'];

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        $this->entity = $this->makeEntity();
    }

    private function save(User $user, mixed $hours)
    {
        return $this->actingAs($user, 'api')->putJson("/api/entities/{$this->entity->ulid}/hours", ['operating_hours' => $hours]);
    }

    private function locate(string $code): void
    {
        $province = Province::firstOrCreate(['code' => $code], ['name' => "Provinsi {$code}"]);
        EntityLocation::updateOrCreate(['entity_id' => $this->entity->id], ['province_id' => $province->id]);
    }

    /** Status pada waktu UTC tertentu. 2026-12-28 = Senin. */
    private function statusAt(string $utc): ?array
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));

        return $this->getJson("/api/entities/{$this->entity->slug}/public")->assertOk()->json('data.opening_hours.status');
    }

    public function test_a_free_entity_can_save_and_clear_its_hours_without_touching_other_details(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');
        EntityDetail::create(['entity_id' => $this->entity->id, 'description_long' => 'tetap']);

        $this->save($owner, ['mon' => self::DAY])->assertOk()
            ->assertJsonPath('data.operating_hours.mon', self::DAY)->assertJsonPath('data.operating_hours.sun', null);
        $this->getJson("/api/entities/{$this->entity->slug}/public")->assertJsonPath('data.opening_hours.hours.mon', self::DAY);
        $this->getJson("/api/entities/{$this->entity->ulid}")->assertJsonPath('data.operating_hours.mon', self::DAY);

        // Semua hari tutup = belum diisi, bukan "tutup selamanya".
        $this->save($owner, ['mon' => null])->assertOk()->assertJsonPath('data.operating_hours', null);
        $this->getJson("/api/entities/{$this->entity->slug}/public")->assertJsonPath('data.opening_hours', null);
        $this->assertSame('tetap', EntityDetail::sole()->description_long);
    }

    public function test_only_members_who_may_edit_the_profile_can_change_it(): void
    {
        $denied = $this->memberOf($this->entity, 'operator', denies: ['entity.profile.manage']);
        $granted = $this->memberOf($this->entity, 'operator', grants: ['entity.profile.manage']);
        $outsider = $this->memberOf($this->makeEntity(), 'owner');

        $this->save($denied, ['mon' => self::DAY])->assertForbidden();
        $this->save($outsider, ['mon' => self::DAY])->assertForbidden();
        $this->assertSame(0, EntityDetail::count());
        $this->save($granted, ['mon' => self::DAY])->assertOk();
    }

    public function test_malformed_hours_are_refused_never_500(): void
    {
        $owner = $this->memberOf($this->entity, 'owner');

        foreach ([
            'teks', ['senin' => self::DAY], ['mon' => 'x'], ['mon' => []], ['mon' => ['open' => '08:00']],
            ['mon' => ['open' => '8 pagi', 'close' => '17:00']], ['mon' => ['open' => ['a'], 'close' => '17:00']],
            ['mon' => ['open' => '25:00', 'close' => '26:00']], ['mon' => ['open' => '08:00', 'close' => '08:00']],
            ['mon' => self::DAY + ['x' => 1]],
        ] as $case => $hours) {
            $this->assertSame(422, $this->save($owner, $hours)->status(), "Kasus {$case}");
        }
        $this->actingAs($owner, 'api')->putJson("/api/entities/{$this->entity->ulid}/hours", [])->assertUnprocessable();
        $this->assertSame(0, EntityDetail::count());
    }

    public function test_open_now_follows_the_entitys_own_time_zone(): void
    {
        $this->save($this->memberOf($this->entity, 'owner'), ['mon' => self::DAY])->assertOk();

        // Senin 00.30 UTC = 07.30 WIB, 08.30 WITA, 09.30 WIT.
        $this->assertNull($this->statusAt('2026-12-28 00:30'), 'Tanpa provinsi, zonanya tidak ditebak.');
        foreach (['31' => false, '61' => false, '53' => true, '64' => true, '81' => true, '96' => true] as $code => $open) {
            $this->locate((string) $code);
            $this->assertSame($open, $this->statusAt('2026-12-28 00:30')['is_open'], "Provinsi {$code}");
        }
    }

    public function test_status_says_when_it_opens_or_closes_next(): void
    {
        $this->locate('31');
        $owner = $this->memberOf($this->entity, 'owner');
        $this->save($owner, ['mon' => self::DAY, 'wed' => self::DAY])->assertOk();

        $this->assertEquals(['is_open' => true, 'closes_at' => '17:00'], $this->statusAt('2026-12-28 01:00'));
        $opens = fn (int $days, string $on) => ['is_open' => false, 'opens_at' => '08:00', 'opens_in_days' => $days, 'opens_on' => $on];
        $this->assertEquals($opens(0, 'mon'), $this->statusAt('2026-12-28 00:59'));
        // Pukul 17.00 tepat sudah tutup.
        $this->assertEquals($opens(2, 'wed'), $this->statusAt('2026-12-28 10:00'));
        $this->assertEquals($opens(1, 'wed'), $this->statusAt('2026-12-29 03:00'));

        $this->save($owner, ['mon' => self::DAY])->assertOk();
        $this->assertEquals($opens(7, 'mon'), $this->statusAt('2026-12-28 10:00'));

        $this->save($owner, ['always_open' => true, 'mon' => self::DAY])->assertOk()->assertJsonPath('data.operating_hours', ['always_open' => true]);
        $this->assertEquals(['is_open' => true, 'closes_at' => null], $this->statusAt('2026-12-29 20:00'));
    }

    public function test_hours_past_midnight_stay_open_into_the_next_day(): void
    {
        $this->locate('31');
        $this->save($this->memberOf($this->entity, 'owner'), ['mon' => ['open' => '18:00', 'close' => '02:00']])->assertOk();

        $this->assertTrue($this->statusAt('2026-12-28 16:00')['is_open']); // Senin 23.00
        $this->assertTrue($this->statusAt('2026-12-28 18:30')['is_open']); // Selasa 01.30
        $this->assertFalse($this->statusAt('2026-12-28 19:00')['is_open']); // Selasa 02.00
        $this->assertFalse($this->statusAt('2026-12-27 18:30')['is_open']); // Senin 01.30, Minggu tutup
    }
}
