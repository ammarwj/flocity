<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Services\ProfileEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

/**
 * Audit `security` 2026-12-17, sabotase S16.
 *
 * `ProfileEventService::recordVisit()` punya daftar tertutup
 * {@see ProfileEventService::INGEST_TYPES} sebagai PERTAHANAN KEDUA di
 * belakang `StoreProfileEventRequest`. Sabotase yang mencabut guard itu
 * total membuat NOL test merah (707 tetap hijau): seluruh cakupan
 * ingest menembak lewat HTTP, dan lapis pertama (Form Request) menutupi
 * lapis kedua. Guard tanpa test adalah guard yang bisa dihapus
 * "karena tidak dipakai" — dan saat itu terjadi, melebarkan `Rule::in`
 * di Form Request (mis. menambah jenis kejadian baru) akan diam-diam
 * membuka jalur klien ke `form` dan `qr_download`, dua jenis yang
 * SENGAJA hanya boleh ditulis server (`visitor_hash` NULL, §0.6c).
 *
 * Test ini memanggil service LANGSUNG — itu intinya: ia menembak lapis
 * yang HTTP tidak pernah capai.
 */
class ProfileEventIngestClosedListTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private Entity $entity;

    private ProfileEventService $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();

        $this->entity = $this->makeEntity();
        $this->events = app(ProfileEventService::class);
    }

    public static function serverOnlyTypes(): array
    {
        return [
            'kiriman formulir' => ['form'],
            'unduh QR' => ['qr_download'],
            'jenis karangan' => ['admin'],
        ];
    }

    #[DataProvider('serverOnlyTypes')]
    public function test_record_visit_refuses_types_outside_the_closed_list(string $type): void
    {
        $before = DB::table('profile_events')->count();

        try {
            $this->events->recordVisit($this->entity, $type, null, '198.51.100.7', 'Agent');
            $this->fail("recordVisit() menerima jenis '{$type}' yang hanya boleh ditulis server.");
        } catch (InvalidArgumentException) {
            // yang diharapkan
        }

        $this->assertSame(
            $before,
            DB::table('profile_events')->count(),
            "Jenis '{$type}' ditolak tetapi barisnya tetap tertulis — penolakan sesudah INSERT bukan penolakan."
        );
    }

    /**
     * Pembanding: jenis yang SAH lewat jalur yang sama tetap tersimpan.
     * Tanpa baris ini, test di atas akan hijau walau `recordVisit()`
     * menolak SEMUA jenis dan pencatatan kunjungan mati total.
     */
    public function test_record_visit_accepts_every_type_on_the_closed_list(): void
    {
        foreach (ProfileEventService::INGEST_TYPES as $type) {
            $this->events->recordVisit($this->entity, $type, null, '198.51.100.7', 'Agent');
        }

        $this->assertSame(
            ProfileEventService::INGEST_TYPES,
            DB::table('profile_events')
                ->where('entity_id', $this->entity->id)
                ->orderBy('id')
                ->pluck('type')
                ->all(),
        );
    }

    /**
     * Dua jalur server menulis jenisnya sendiri TANPA melewati
     * `recordVisit()` — dan `visitor_hash`-nya NULL. Ini yang membuat
     * daftar tertutup di atas bermakna: jenis itu ada, hanya tidak
     * boleh datang dari pengunjung.
     */
    public function test_server_paths_write_their_own_types_with_null_visitor_hash(): void
    {
        $this->events->recordQrDownload($this->entity);
        $this->events->recordFormSubmit($this->entity);

        $rows = DB::table('profile_events')
            ->where('entity_id', $this->entity->id)
            ->orderBy('id')
            ->get(['type', 'visitor_hash']);

        $this->assertSame(['qr_download', 'form'], $rows->pluck('type')->all());
        $this->assertSame([null, null], $rows->pluck('visitor_hash')->all());
    }
}
