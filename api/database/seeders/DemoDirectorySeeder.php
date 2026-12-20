<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityLink;
use App\Models\EntityLocation;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use App\Services\EntitySlugService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * BANYAK entitas sampel untuk mencoba pencarian dan filter `/direktori`
 * (nama, kategori, provinsi, kabupaten/kota) — bukan untuk meninjau satu
 * profil lengkap (itu `DemoEntitySeeder`).
 *
 *     docker compose exec -T api php artisan db:seed --class=DemoDirectorySeeder
 *
 * Batasan yang disengaja:
 *
 * - **Menolak berjalan di production** dan TIDAK didaftarkan di
 *   `DatabaseSeeder`.
 * - **Paket Free semua** (tanpa baris `subscriptions` → `plans.is_default`),
 *   **tanpa status Terverifikasi**, **tanpa gambar**. Yang diuji filter,
 *   bukan bagian berbayar; dan tanpa gambar tidak ada objek R2 yang perlu
 *   dibersihkan. Logo jatuh ke monogram kategori, perilaku normal profil
 *   tanpa logo.
 * - **Sebagian kecil draft** (`DRAFT_EVERY`) supaya bisa dibuktikan draft
 *   tidak muncul di direktori walau namanya cocok dengan pencarian.
 * - **Deterministik**: RNG diberi seed tetap, jadi menjalankan ulang
 *   menghasilkan data yang sama.
 * - **Idempoten**: seluruh entitas milik akun sampel dihapus lalu dibuat
 *   ulang. Penanda kepemilikannya `entities.created_by` = akun sampel,
 *   jadi entitas milik akun lain tidak pernah tersentuh.
 * - **Tanpa rahasia**: akun sampel dibuat dengan sandi acak yang dicetak
 *   sekali ke konsol.
 */
class DemoDirectorySeeder extends Seeder
{
    private const OWNER_EMAIL = 'sampel.direktori@flocity.test';

    private const PER_REGENCY = 9;

    private const DRAFT_EVERY = 15;

    /**
     * Kabupaten/kota sampel, dikelompokkan per provinsi supaya filter
     * provinsi punya lebih dari satu kabupaten di dalamnya.
     */
    private const REGENCIES = [
        '5371', '5309', '5310', '5307',          // NTT: Kupang, Ngada, Manggarai, Sikka
        '3471', '3404', '3402', '3401', '3403',  // DIY: kelima kabupaten/kota
        '5171', '5103', '5104',                  // Bali: Denpasar, Badung, Gianyar
        '3174', '3171',                          // DKI: Jakarta Selatan, Jakarta Pusat
        '3273', '3201',                          // Jawa Barat: Bandung, Bogor
        '3578', '3573',                          // Jawa Timur: Surabaya, Malang
        '7371',                                  // Sulawesi Selatan: Makassar
    ];

    private const WORDS = [
        'Berkah', 'Sinar Jaya', 'Mekar Sari', 'Maju Bersama', 'Sejahtera', 'Cahaya',
        'Harapan', 'Bintang', 'Lestari', 'Sentosa', 'Nusa Indah', 'Flobamora',
        'Karya Mandiri', 'Bunga Rampai', 'Pelangi', 'Tunas Muda', 'Matahari', 'Damai',
    ];

    private const PEOPLE = [
        'Pak Yosef', 'Bu Maria', 'Mama Lina', 'Pak Made', 'Bu Sri', 'Pak Daeng',
        'Bu Ratna', 'Om Frans', 'Kak Ayu', 'Pak Budi', 'Bu Wati', 'Bang Togar',
    ];

    public function __construct(private readonly EntitySlugService $slugs) {}

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoDirectorySeeder tidak boleh dijalankan di production.');
        }

        mt_srand(20261220);

        [$owner, $password] = $this->owner();
        $removed = $this->removePrevious($owner);

        $categories = Category::where('is_active', true)->orderBy('sort_order')->get()->keyBy('slug');
        $ownerRole = EntityRole::where('slug', 'owner')->firstOrFail();

        $created = 0;
        $drafts = 0;

        DB::transaction(function () use ($owner, $categories, $ownerRole, &$created, &$drafts) {
            foreach (self::REGENCIES as $regencyCode) {
                $regency = DB::table('regencies')->where('code', $regencyCode)->first();
                if (! $regency) {
                    $this->command?->warn("Kabupaten/kota {$regencyCode} tidak ada di database, dilewati.");

                    continue;
                }
                $districts = DB::table('districts')->where('regency_id', $regency->id)->get();

                for ($i = 0; $i < self::PER_REGENCY; $i++) {
                    $district = $districts[mt_rand(0, $districts->count() - 1)];
                    // Bukan `inRandomOrder($seed)`: PostgreSQL mengabaikan seed-nya,
                    // jadi data tidak lagi sama tiap kali dijalankan.
                    $villageIds = DB::table('villages')->where('district_id', $district->id)->orderBy('id')->pluck('id');
                    $village = $villageIds->isEmpty()
                        ? null
                        : DB::table('villages')->find($villageIds[mt_rand(0, $villageIds->count() - 1)]);

                    // Kategori bergilir dengan geser per kabupaten, supaya tiap
                    // kabupaten punya campuran kategori, bukan satu kategori saja.
                    $category = $categories->values()[($i + crc32($regencyCode)) % $categories->count()];
                    $place = $this->placeName($regency->name);
                    [$name, $description] = $this->profile($category->slug, $place, $this->placeName($district->name), $village?->name);

                    $isDraft = ($created + 1) % self::DRAFT_EVERY === 0;

                    $entity = Entity::create([
                        'slug' => $this->slugs->unique($name),
                        'name' => $name,
                        'primary_category_id' => $category->id,
                        'short_description' => $description,
                        'status' => $isDraft ? 'draft' : 'published',
                        'published_at' => $isDraft ? null : now()->subDays(mt_rand(0, 180))->subMinutes(mt_rand(0, 1440)),
                        'created_by' => $owner->id,
                    ]);

                    EntityMember::create([
                        'entity_id' => $entity->id,
                        'user_id' => $owner->id,
                        'entity_role_id' => $ownerRole->id,
                        'accepted_at' => now(),
                    ]);

                    (new EntityLocation)->forceFill([
                        'entity_id' => $entity->id,
                        'address' => $this->street().' No. '.mt_rand(1, 120),
                        'province_id' => $regency->province_id,
                        'regency_id' => $regency->id,
                        'district_id' => $district->id,
                        'village_id' => $village?->id,
                        'is_primary' => true,
                    ])->save();

                    if (mt_rand(0, 1) === 1) {
                        EntityLink::create([
                            'entity_id' => $entity->id,
                            'type' => 'whatsapp',
                            'value' => '628'.mt_rand(11, 59).str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
                            'label' => null,
                            'sort_order' => 0,
                        ]);
                    }

                    $created++;
                    $drafts += $isDraft ? 1 : 0;
                }
            }
        });

        $this->command?->info("Entitas sampel: {$created} dibuat (".($created - $drafts)." terpublikasi, {$drafts} draft), {$removed} lama dihapus.");
        $this->command?->line('Pemilik: '.self::OWNER_EMAIL.($password ? "  (sandi sekali tampil: {$password})" : ''));
    }

    /**
     * Nama + deskripsi singkat per kategori. Kata kunci yang wajar dicari
     * warga (kopi, sekolah, klinik, futsal…) sengaja ada di nama atau
     * deskripsi, supaya pencarian teks punya sesuatu untuk ditemukan.
     *
     * @return array{0: string, 1: string}
     */
    private function profile(string $category, string $city, string $district, ?string $village): array
    {
        $word = $this->pick(self::WORDS);
        $person = $this->pick(self::PEOPLE);
        $village ??= $district;

        return match ($category) {
            'bisnis-dan-umkm' => $this->pick([
                ["Kedai Kopi {$word}", "Kopi lokal diseduh manual dan kudapan rumahan di {$district}. Buka setiap hari sampai malam."],
                ["Warung Makan {$person}", "Masakan rumahan, nasi campur, dan ikan bakar. Bisa pesan antar di sekitar {$district}."],
                ["Toko Kue {$word}", 'Kue basah dan kue kering pesanan untuk acara keluarga, arisan, dan hari raya.'],
                ["Bengkel Motor {$word}", "Servis rutin, ganti oli, dan tambal ban. Melayani panggilan darurat di {$city}."],
                ["Laundry {$word} {$district}", 'Cuci kiloan dan setrika, selesai dalam sehari. Antar jemput gratis untuk 5 kg ke atas.'],
                ["Percetakan {$word}", 'Cetak undangan, spanduk, kartu nama, dan stiker. Desain dibantu tanpa biaya tambahan.'],
                ["Tenun Ikat {$word}", "Kain tenun ikat buatan penenun {$village}, dijual langsung dari rumah produksi."],
            ]),
            'pendidikan' => $this->pick([
                ['SD Negeri '.mt_rand(1, 12)." {$district}", "Sekolah dasar negeri di {$village}, {$district}. Penerimaan murid baru setiap Juni."],
                ['SMP Negeri '.mt_rand(1, 8)." {$city}", 'Sekolah menengah pertama dengan ekstrakurikuler pramuka, paduan suara, dan sepak bola.'],
                ["SMA Katolik Santo {$this->pick(['Yosef', 'Paulus', 'Fransiskus', 'Petrus'])} {$city}", 'Sekolah menengah atas swasta, jurusan IPA dan IPS, asrama putra dan putri.'],
                ["TK {$word} {$village}", 'Taman kanak-kanak untuk usia 4 sampai 6 tahun, belajar sambil bermain.'],
                ["Bimbel {$word}", "Bimbingan belajar matematika dan bahasa Inggris untuk SD sampai SMA di {$city}."],
                ["Kursus Komputer {$word}", 'Kursus Microsoft Office, desain grafis, dan pembukuan sederhana untuk pemula.'],
            ]),
            'kesehatan' => $this->pick([
                ["Klinik Pratama {$word}", "Klinik umum dan gigi, menerima BPJS. Praktik pagi dan sore di {$district}."],
                ["Apotek {$word} {$district}", 'Obat resep dan obat bebas, konsultasi apoteker. Buka sampai pukul 22.00.'],
                ["Praktik Bidan {$this->pick(['Maria', 'Theresia', 'Sri', 'Ni Luh', 'Ratna'])}", "Pemeriksaan kehamilan, persalinan, dan imunisasi anak di {$village}."],
                ["Klinik Gigi {$word}", 'Tambal, cabut, dan pembersihan karang gigi. Bisa buat janji lewat WhatsApp.'],
                ["Optik {$word}", "Periksa mata gratis dan kacamata siap dalam satu jam di {$city}."],
            ]),
            'pariwisata' => $this->pick([
                ["Homestay {$word} {$village}", "Penginapan keluarga dengan sarapan, dekat pusat {$district}. Bisa sewa motor."],
                ["Agen Wisata {$word}", "Paket tur sehari dan menginap keliling {$city} dan sekitarnya, dengan pemandu lokal."],
                ["Penginapan {$word}", 'Kamar bersih dengan kipas atau AC, cocok untuk perjalanan dinas dan backpacker.'],
                ["Rental Motor {$word}", "Sewa motor harian dan mingguan untuk wisatawan di {$city}. Helm dan jas hujan tersedia."],
                ["Desa Wisata {$village}", 'Wisata budaya, kuliner tradisional, dan tenun. Kunjungan rombongan dengan pemandu warga.'],
            ]),
            'olahraga' => $this->pick([
                ["Futsal {$word}", "Lapangan futsal rumput sintetis di {$district}, sewa per jam, ada kantin."],
                ["Klub Bulu Tangkis {$word}", "Latihan rutin tiga kali seminggu untuk anak dan dewasa di {$city}."],
                ["Sasana Tinju {$word}", 'Latihan tinju dan kebugaran, pelatih bersertifikat, kelas pemula tersedia.'],
                ["Komunitas Lari {$city}", 'Lari pagi bersama setiap Minggu, rute 5 dan 10 km. Terbuka untuk umum.'],
                ["Gym {$word}", 'Pusat kebugaran dengan alat lengkap dan kelas senam aerobik.'],
            ]),
            'perusahaan' => $this->pick([
                ["PT {$word} Nusantara", "Distributor bahan bangunan untuk wilayah {$city} dan sekitarnya."],
                ["CV {$word} Teknik", 'Kontraktor listrik dan instalasi panel surya untuk rumah dan kantor.'],
                ["PT {$word} Logistik", "Jasa ekspedisi dan pengiriman barang antarpulau dari {$city}."],
                ["CV {$word} Digital", 'Pembuatan situs web, aplikasi, dan pengelolaan media sosial untuk usaha kecil.'],
            ]),
            'organisasi-dan-komunitas' => $this->pick([
                ["Karang Taruna {$village}", "Organisasi kepemudaan {$village}: kerja bakti, olahraga, dan kegiatan 17 Agustus."],
                ["Komunitas Fotografi {$city}", 'Hunting foto bersama setiap bulan dan kelas dasar fotografi untuk anggota baru.'],
                ["Paguyuban {$word}", "Paguyuban warga perantau di {$city}, arisan bulanan dan kegiatan sosial."],
                ["Komunitas Literasi {$word}", "Taman baca gratis untuk anak-anak di {$village}, buka Sabtu dan Minggu."],
                ["Koperasi Simpan Pinjam {$word}", 'Koperasi anggota untuk simpanan dan pinjaman usaha kecil.'],
            ]),
            'pemerintahan' => $this->pick([
                ["Kantor Desa {$village}", "Pelayanan administrasi kependudukan dan surat keterangan untuk warga {$village}."],
                ["Kantor Kecamatan {$district}", 'Pelayanan surat pengantar, perizinan ringan, dan pengaduan warga.'],
                ["Kantor Kelurahan {$village}", 'Surat keterangan domisili, usaha, dan tidak mampu. Buka Senin sampai Jumat.'],
                ["Perpustakaan Daerah {$city}", 'Koleksi buku umum dan anak, ruang baca, dan layanan internet gratis.'],
            ]),
            'yayasan-dan-sosial' => $this->pick([
                ["Yayasan {$word}", "Pendampingan pendidikan anak kurang mampu di {$city}, menerima relawan."],
                ["Panti Asuhan {$word}", 'Rumah bagi anak yatim dan terlantar. Menerima donasi pakaian, buku, dan bahan makanan.'],
                ["Rumah Singgah {$word}", "Tempat tinggal sementara bagi pasien dan keluarga yang berobat ke {$city}."],
                ["Bank Sampah {$village}", 'Tukar sampah terpilah dengan tabungan, buka setiap Sabtu pagi.'],
            ]),
            default => $this->pick([
                ["Sanggar Tari {$word}", 'Latihan tari tradisional untuk anak dan remaja, tampil di acara daerah.'],
                ["Studio Musik {$word}", "Sewa studio latihan band per jam dan kursus gitar di {$city}."],
                ["Sanggar Seni {$word}", 'Kelas melukis dan kerajinan tangan untuk anak setiap akhir pekan.'],
            ]),
        };
    }

    /** "Kabupaten Kulon Progo" → "Kulon Progo", "Kota Administrasi Jakarta Selatan" → "Jakarta Selatan". */
    private function placeName(string $name): string
    {
        $name = preg_replace('/^(Kota Administrasi|Kabupaten|Kota|Kecamatan|Kelurahan|Desa)\s+/i', '', $name) ?? $name;

        return Str::title(Str::lower($name));
    }

    private function street(): string
    {
        return $this->pick([
            'Jl. Soekarno', 'Jl. Ahmad Yani', 'Jl. Diponegoro', 'Jl. Sudirman', 'Jl. Gajah Mada',
            'Jl. El Tari', 'Jl. Pahlawan', 'Jl. Merdeka', 'Jl. Kartini', 'Jl. Pattimura',
        ]);
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    /** @return array{0: User, 1: ?string} */
    private function owner(): array
    {
        $existing = User::where('email', self::OWNER_EMAIL)->first();
        if ($existing) {
            return [$existing, null];
        }

        $password = Str::password(16, symbols: false);
        $user = (new User)->forceFill([
            'name' => 'Akun Sampel Direktori',
            'email' => self::OWNER_EMAIL,
            'email_verified_at' => now(),
            'password_hash' => Hash::make($password),
        ]);
        $user->save();

        return [$user, $password];
    }

    private function removePrevious(User $owner): int
    {
        $ids = Entity::withTrashed()->where('created_by', $owner->id)->pluck('id');

        DB::transaction(function () use ($ids) {
            DB::table('entity_slugs')->whereIn('entity_id', $ids)->delete();
            // Entity memakai SoftDeletes: forceDelete supaya cascade FK jalan.
            Entity::withTrashed()->whereIn('id', $ids)->get()->each->forceDelete();
        });

        return $ids->count();
    }
}
