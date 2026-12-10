<?php

namespace App\Services;

use App\Models\PublicService;
use App\Models\PublicServiceSlug;
use Illuminate\Support\Str;

/**
 * PENJAWAB TUNGGAL untuk "apa slug yang aman dipakai" dan "bagaimana
 * slug lama diarsipkan" untuk layanan publik. Pola mengikuti
 * `EntitySlugService` persis (CLAUDE.md "Jangan bangun dari nol" —
 * jangan tulis slugifier baru).
 *
 * KOREKSI atas rencana awal (docs/phase3-progress.md §0.11, laporan
 * tugas): arsip slug SEKARANG wajib ada. URL layanan publik bisa
 * beredar lewat spanduk/WhatsApp/stiker posko — sama permanennya
 * dengan QR Code entitas. Dipanggil dari `Admin\PublicServiceController`
 * (create/update), bukan dari controller publik.
 */
class PublicServiceSlugService
{
    /**
     * Slug yang PERMANEN dicadangkan karena bentrok dengan segmen
     * STATIS di web (bukan segmen dinamis `/layanan/{slug}`) — audit
     * `qa` 2026-12-10: layanan bernama "Darurat" sah sebagai DATA,
     * tapi slug `darurat` akan bentrok permanen dengan halaman statis
     * `/layanan/darurat`. Slug di daftar ini SELALU diberi sufiks
     * (`darurat-2`, dst), sama seperti slug yang sudah terpakai — nama
     * "Darurat" tidak ditolak, hanya slug telanjangnya.
     *
     * Kalau nanti web menambah segmen statis baru di bawah
     * `/layanan/` (misal `/layanan/kategori`), daftar ini WAJIB
     * diperbarui bersamaan — ini satu-satunya tempat ia hidup.
     */
    private const RESERVED_SLUGS = ['darurat'];

    /**
     * Slug unik yang BELUM pernah dipakai layanan lain yang masih
     * hidup (`public_services.slug`) maupun yang sudah diarsipkan
     * (`public_service_slugs.slug`) — slug yang pernah jadi alias
     * layanan lain tidak boleh dipakai ulang, supaya URL lama tidak
     * pernah menunjuk ke layanan yang salah. Tabrakan diselesaikan
     * sufiks (`-2`, `-3`, ...), tidak ditolak — dua Puskesmas bernama
     * sama di kabupaten berbeda adalah data normal.
     */
    public function unique(string $source, ?int $excludingServiceId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'layanan';
        }

        $candidate = $base;
        $suffix = 2;

        while ($this->isTaken($candidate, $excludingServiceId) || $this->isReserved($candidate)) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Arsipkan slug LAMA layanan ke `public_service_slugs` SEBELUM
     * slug barunya ditulis. Dipanggil oleh controller SEBELUM
     * `$service->slug` diubah di memori — baris arsip harus berisi
     * slug yang akan ditinggalkan, bukan yang baru.
     */
    public function archive(PublicService $service): void
    {
        PublicServiceSlug::create([
            'public_service_id' => $service->id,
            'slug' => $service->slug,
        ]);
    }

    /**
     * `withTrashed()` di sini SENGAJA — `public_services.slug` adalah
     * `UNIQUE` polos di level database (bukan partial index
     * `WHERE deleted_at IS NULL`), dan soft delete tidak mengubah nilai
     * `slug` baris yang dihapus. Tanpa `withTrashed()`, global scope
     * `SoftDeletes` menyembunyikan baris yang sudah dihapus dari query
     * ini, `isTaken()` bilang `false` untuk slug yang sebenarnya masih
     * dipegang baris terhapus, lalu `INSERT`/`UPDATE` berikutnya
     * ditolak database dengan `SQLSTATE[23505]` (500 mentah, bukan
     * suffix otomatis yang seharusnya terjadi).
     */
    private function isTaken(string $candidate, ?int $excludingServiceId): bool
    {
        $existsAsLiveSlug = PublicService::withTrashed()
            ->where('slug', $candidate)
            ->when($excludingServiceId !== null, fn ($q) => $q->where('id', '!=', $excludingServiceId))
            ->exists();

        if ($existsAsLiveSlug) {
            return true;
        }

        return PublicServiceSlug::where('slug', $candidate)->exists();
    }

    private function isReserved(string $candidate): bool
    {
        return in_array($candidate, self::RESERVED_SLUGS, true);
    }
}
