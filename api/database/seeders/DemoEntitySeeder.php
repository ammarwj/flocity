<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Entity;
use App\Models\EntityArticle;
use App\Models\EntityCatalogItem;
use App\Models\EntityForm;
use App\Models\EntityLink;
use App\Models\EntityLocation;
use App\Models\EntityMedia;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\EntityVerification;
use App\Models\FormField;
use App\Models\MediaFile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ImageConversionService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SATU entitas demo dengan SETIAP bagian profil publik terisi — untuk
 * meninjau tampilan halaman profil tanpa mengisi dashboard satu per satu.
 *
 *     docker compose exec -T api php artisan db:seed --class=DemoEntitySeeder
 *
 * Batasan yang disengaja:
 *
 * - **Menolak berjalan di production** dan TIDAK didaftarkan di
 *   `DatabaseSeeder`. Seeder ini menulis status Terverifikasi dan
 *   langganan Premium secara langsung — dua hal yang di production HANYA
 *   boleh lahir dari keputusan petugas verifikasi dan dari webhook
 *   pembayaran (CLAUDE.md "Verified tidak pernah diturunkan dari paket",
 *   "pembayaran berhasil hanya karena webhook"). Di data demo lokal
 *   keduanya dipasang supaya semua bagian berbayar terlihat. Tidak ada
 *   baris `invoices`/`payments` yang dibuat — langganan demo tidak
 *   berpura-pura pernah dibayar.
 * - **Gambar dibuat di sini dengan GD**, bukan diunduh: komposisi warna
 *   sederhana, bukan foto. Semuanya lewat `ImageConversionService` → WebP
 *   → R2 dev, jalur yang sama dengan unggahan sungguhan, jadi yang
 *   ditinjau adalah URL R2 nyata. Ganti dengan foto asli lewat dashboard.
 * - **Idempoten**: entitas demo lama (slug `rumah-kopi-bajawa`) dihapus
 *   beserta objek R2-nya, lalu dibuat ulang.
 * - **Tanpa rahasia**: akun pemilik demo dibuat dengan sandi acak yang
 *   dicetak sekali ke konsol, tidak pernah ditulis ke repo. Kalau
 *   `DEMO_OWNER_EMAIL` di-set dan akunnya ada, akun itu yang dijadikan
 *   owner — berguna untuk sekalian meninjau dashboard.
 */
class DemoEntitySeeder extends Seeder
{
    private const SLUG = 'rumah-kopi-bajawa';

    /** @var list<string> path R2 yang ditulis putaran ini — dibersihkan kalau gagal. */
    private array $written = [];

    public function __construct(private readonly ImageConversionService $images) {}

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoEntitySeeder tidak boleh dijalankan di production.');
        }

        $this->removePrevious();

        [$owner, $password] = $this->owner();

        try {
            $entity = DB::transaction(fn () => $this->build($owner));
        } catch (\Throwable $e) {
            foreach ($this->written as $path) {
                Storage::disk('r2')->delete($path);
            }
            throw $e;
        }

        $this->command?->info('Entitas demo siap: /'.$entity->primaryCategory->slug.'/'.$entity->slug);
        $this->command?->line("Owner: {$owner->email}".($password ? "  (sandi sekali tampil: {$password})" : ''));
    }

    private function build(User $owner): Entity
    {
        $category = Category::where('slug', 'bisnis-dan-umkm')->firstOrFail();

        $entity = Entity::create([
            'slug' => self::SLUG,
            'name' => 'Rumah Kopi Bajawa',
            'primary_category_id' => $category->id,
            'short_description' => 'Kopi arabika Bajawa yang disangrai sendiri setiap pekan, diseduh manual di Kelapa Lima. Buka sampai malam, ada ruang baca di lantai dua.',
            'status' => 'published',
            'published_at' => now()->subMonths(3),
            'created_by' => $owner->id,
        ]);

        EntityMember::create([
            'entity_id' => $entity->id,
            'user_id' => $owner->id,
            'entity_role_id' => EntityRole::where('slug', 'owner')->firstOrFail()->id,
            'accepted_at' => now(),
        ]);

        // Premium aktif — semua bagian berbayar (cover, katalog, artikel,
        // formulir, bebas iklan) ikut tampil. Lihat docblock kelas.
        (new Subscription)->forceFill([
            'entity_id' => $entity->id,
            'plan_id' => Plan::where('slug', 'premium')->firstOrFail()->id,
            'status' => 'active',
            'billing_period' => 'monthly',
            'started_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ])->save();

        (new EntityVerification)->forceFill([
            'entity_id' => $entity->id,
            'status' => 'verified',
            'reviewed_at' => now()->subMonths(2),
            'notes' => 'Data demo lokal — bukan hasil pemeriksaan dokumen.',
        ])->save();

        $this->location($entity);
        $this->links($entity);
        $this->media($entity, $owner);
        $this->catalog($entity, $owner);
        $this->articles($entity, $owner);
        $this->form($entity);

        return $entity->load('primaryCategory');
    }

    private function location(Entity $entity): void
    {
        $regency = DB::table('regencies')->where('code', '5371')->first();
        $district = DB::table('districts')->where('code', '537103')->first();
        $village = $district ? DB::table('villages')->where('district_id', $district->id)->orderBy('id')->first() : null;

        (new EntityLocation)->forceFill([
            'entity_id' => $entity->id,
            'address' => 'Jl. Frans Seda No. 18, di seberang Taman Nostalgia',
            'province_id' => $regency?->province_id,
            'regency_id' => $regency?->id,
            'district_id' => $district?->id,
            'village_id' => $village?->id,
            'is_primary' => true,
        ])->save();
    }

    private function links(Entity $entity): void
    {
        $links = [
            ['whatsapp', '6281339001818', 'Pesan & reservasi'],
            ['phone', '0380 821 818', null],
            ['email', 'halo@rumahkopibajawa.id', null],
            ['website', 'https://rumahkopibajawa.id', null],
            ['instagram', 'https://instagram.com/rumahkopibajawa', '@rumahkopibajawa'],
            ['facebook', 'https://facebook.com/rumahkopibajawa', null],
            ['tiktok', 'https://tiktok.com/@rumahkopibajawa', null],
        ];

        foreach ($links as $i => [$type, $value, $label]) {
            EntityLink::create([
                'entity_id' => $entity->id,
                'type' => $type,
                'value' => $value,
                'label' => $label,
                'sort_order' => $i,
            ]);
        }
    }

    private function media(Entity $entity, User $owner): void
    {
        $this->attach($entity, $owner, 'cover', $this->image(1600, 600, [0x3B2A20, 0x7A5235, 0xD8B98F]), null, 0);
        $this->attach($entity, $owner, 'logo', $this->image(400, 400, [0x2E1F17, 0xE8D3B0, 0xB0743F], round: true), null, 0);

        $gallery = [
            ['Meja seduh manual di lantai satu', [0x4A3426, 0xC79A6B, 0xEFE2CC]],
            ['Biji arabika Bajawa sebelum disangrai', [0x5C6B3A, 0xB7C08A, 0x2F3A1C]],
            ['Ruang baca di lantai dua', [0x8A6A4F, 0xE9DCC8, 0x3D2C20]],
            ['Mesin sangrai 5 kg, dipakai setiap Kamis', [0x2B2B2B, 0x9C6B3E, 0xD9C6A5]],
            ['Teras depan saat sore', [0xC9864B, 0xF2D8B5, 0x5A3A22]],
            ['Kelas seduh bulanan', [0x3F4E5C, 0xD7C2A0, 0x8E5B36]],
            ['Kopi tubruk dan kue rambut', [0x6E4024, 0xF0E0C6, 0xB98950]],
            ['Kemasan 250 gram untuk dibawa pulang', [0xD9C3A0, 0x7B4E2D, 0x2D1F16]],
        ];

        foreach ($gallery as $i => [$caption, $palette]) {
            $this->attach($entity, $owner, 'gallery', $this->image(1200, 900, $palette), $caption, $i + 1);
        }
    }

    private function catalog(Entity $entity, User $owner): void
    {
        $items = [
            ['product', 'Arabika Bajawa 250 g', 'Sangrai medium. Rasa gula aren, jeruk, dan sedikit rempah.', 95000, 'biji atau bubuk', true, ['label' => 'Pesan lewat WhatsApp', 'url' => 'https://wa.me/6281339001818', 'type' => 'whatsapp'], [0x7B4E2D, 0xE6CFA8, 0x3A261A]],
            ['product', 'Kopi Tubruk Flores', 'Diseduh ala rumah, disajikan dengan gula aren terpisah.', 15000, 'per gelas', true, null, [0x3A261A, 0xC08A55, 0xF1E3CB]],
            ['product', 'Es Kopi Susu Sereh', 'Espresso, susu segar, dan sirup sereh buatan sendiri.', 25000, null, true, null, [0xA8B38A, 0xF4EBDD, 0x6B4A33]],
            ['product', 'Kue Rambut', 'Kudapan tradisional dari tepung beras dan gula lontar.', 12000, 'per porsi', false, null, [0xD9A35F, 0xF6E7CC, 0x7A4B25]],
            ['service', 'Kelas Seduh Manual', 'Dua jam belajar V60 dan tubruk bersama barista kami. Maksimal 8 orang.', 150000, 'per orang, sudah termasuk 100 g kopi', true, ['label' => 'Daftar kelas', 'url' => 'https://wa.me/6281339001818', 'type' => 'whatsapp'], [0x3F4E5C, 0xD7C2A0, 0x8E5B36]],
            ['service', 'Sewa Ruang Baca', 'Lantai dua untuk diskusi atau arisan, kapasitas 20 orang.', 200000, 'per 3 jam', true, ['label' => 'Telepon', 'url' => 'tel:0380821818', 'type' => 'call'], [0x8A6A4F, 0xE9DCC8, 0x3D2C20]],
        ];

        foreach ($items as $i => [$type, $name, $description, $price, $note, $available, $cta, $palette]) {
            $file = $this->store($entity, $owner, 'catalog', $this->image(800, 600, $palette));

            (new EntityCatalogItem)->forceFill([
                'entity_id' => $entity->id,
                'type' => $type,
                'name' => $name,
                'description' => $description,
                'price' => $price,
                'price_note' => $note,
                'is_available' => $available,
                'cta' => $cta,
                'media_file_id' => $file->id,
                'sort_order' => $i,
            ])->save();
        }
    }

    private function articles(Entity $entity, User $owner): void
    {
        $articles = [
            ['kenapa-kopi-bajawa-terasa-manis', 'Kenapa kopi Bajawa terasa manis', 'Ketinggian 1.200 meter dan tanah vulkanik Inerie membuat buahnya matang pelan.', 14, [0x5C6B3A, 0xB7C08A, 0x2F3A1C]],
            ['jadwal-kelas-seduh-januari', 'Jadwal kelas seduh Januari', 'Tiga sesi bulan ini: Sabtu pagi untuk pemula, Kamis malam untuk yang sudah punya alat.', 6, [0x3F4E5C, 0xD7C2A0, 0x8E5B36]],
            ['cara-menyimpan-biji-kopi-di-rumah', 'Cara menyimpan biji kopi di rumah', 'Wadah kedap udara, jauh dari kulkas, dan habiskan dalam empat minggu.', 2, [0x7B4E2D, 0xE6CFA8, 0x3A261A]],
        ];

        foreach ($articles as [$slug, $title, $excerpt, $daysAgo, $palette]) {
            $cover = $this->store($entity, $owner, 'article', $this->image(1200, 630, $palette));

            (new EntityArticle)->forceFill([
                'entity_id' => $entity->id,
                'slug' => $slug,
                'title' => $title,
                'excerpt' => $excerpt,
                'body' => $excerpt."\n\nTulisan ini adalah contoh isi artikel untuk meninjau tampilan profil. Pemilik entitas menulis artikel lewat dashboard, dan artikel yang dipublikasikan tampil di profil serta bisa ditemukan mesin pencari.\n\nParagraf kedua ada supaya panjang halaman artikel mendekati tulisan sungguhan.",
                'cover_media_id' => $cover->id,
                'status' => 'published',
                'published_at' => now()->subDays($daysAgo),
                'created_by' => $owner->id,
            ])->save();
        }
    }

    private function form(Entity $entity): void
    {
        $form = (new EntityForm)->forceFill([
            'entity_id' => $entity->id,
            'slug' => 'reservasi-meja',
            'name' => 'Reservasi meja',
            'description' => 'Pesan meja untuk rombongan atau acara kecil. Kami membalas lewat WhatsApp dalam satu hari kerja.',
            'success_message' => 'Terima kasih. Kami akan menghubungi Anda lewat WhatsApp untuk konfirmasi.',
            'is_active' => true,
        ]);
        $form->save();

        $fields = [
            ['name', 'Nama pemesan', null, true, null],
            ['phone', 'Nomor WhatsApp', 'Konfirmasi dikirim ke nomor ini.', true, null],
            ['date', 'Tanggal datang', null, true, null],
            ['radio', 'Jumlah orang', null, true, ['1–4 orang', '5–10 orang', 'Lebih dari 10 orang']],
            ['textarea', 'Catatan', 'Misalnya acara ulang tahun atau butuh proyektor.', false, null],
        ];

        foreach ($fields as $i => [$type, $label, $help, $required, $options]) {
            (new FormField)->forceFill([
                'form_id' => $form->id,
                'type' => $type,
                'label' => $label,
                'help_text' => $help,
                'is_required' => $required,
                'options' => $options,
                'sort_order' => $i,
            ])->save();
        }
    }

    // --- gambar ------------------------------------------------------------

    /**
     * Komposisi warna sederhana: latar, satu bidang besar, satu lingkaran.
     * Bukan foto dan tidak berpura-pura jadi foto — cukup untuk melihat
     * bagaimana tata letak menangani gambar berbagai rasio.
     *
     * @param  array{0:int,1:int,2:int}  $palette  latar, bidang, lingkaran
     */
    private function image(int $w, int $h, array $palette, bool $round = false): string
    {
        $img = imagecreatetruecolor($w, $h);
        $c = array_map(fn (int $hex) => imagecolorallocate($img, ($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255), $palette);

        imagefilledrectangle($img, 0, 0, $w, $h, $c[0]);

        if ($round) {
            imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), (int) ($w * 0.62), (int) ($h * 0.62), $c[1]);
            imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), (int) ($w * 0.26), (int) ($h * 0.38), $c[2]);
        } else {
            $seed = crc32(implode(',', $palette).$w);
            $split = (int) ($w * (0.35 + ($seed % 30) / 100));
            imagefilledrectangle($img, $split, (int) ($h * 0.55), $w, $h, $c[1]);
            $r = (int) (min($w, $h) * 0.5);
            imagefilledellipse($img, (int) ($w * 0.3), (int) ($h * 0.45), $r, $r, $c[2]);
            imagefilledellipse($img, (int) ($w * 0.3), (int) ($h * 0.45), (int) ($r * 0.55), (int) ($r * 0.55), $c[1]);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'demo').'.png';
        imagepng($img, $tmp);
        imagedestroy($img);

        return $tmp;
    }

    /** PNG sementara → WebP (jalur unggahan sungguhan) → R2 → `media_files`. */
    private function store(Entity $entity, User $owner, string $folder, string $pngPath): MediaFile
    {
        $converted = $this->images->convertToWebp(new UploadedFile($pngPath, basename($pngPath), 'image/png', null, true));
        @unlink($pngPath);

        $path = 'entities/'.$entity->ulid.'/'.$folder.'/'.Str::ulid().'.webp';
        Storage::disk('r2')->put($path, $converted['bytes'], ['ContentType' => 'image/webp']);
        $this->written[] = $path;

        return MediaFile::create([
            'disk' => 'r2',
            'path' => $path,
            'mime' => 'image/webp',
            'size_bytes' => strlen($converted['bytes']),
            'width' => $converted['width'],
            'height' => $converted['height'],
            'checksum' => hash('sha256', $converted['bytes']),
            'uploaded_by' => $owner->id,
        ]);
    }

    private function attach(Entity $entity, User $owner, string $collection, string $pngPath, ?string $caption, int $order): void
    {
        $file = $this->store($entity, $owner, $collection, $pngPath);

        EntityMedia::create([
            'entity_id' => $entity->id,
            'media_file_id' => $file->id,
            'collection' => $collection,
            'caption' => $caption,
            'sort_order' => $order,
        ]);
    }

    // --- pemilik & pembersihan ---------------------------------------------

    /** @return array{0: User, 1: ?string} */
    private function owner(): array
    {
        $email = env('DEMO_OWNER_EMAIL');
        if ($email && ($existing = User::where('email', $email)->first())) {
            return [$existing, null];
        }

        $demo = User::where('email', 'pemilik.demo@flocity.test')->first();
        if ($demo) {
            return [$demo, null];
        }

        $password = Str::password(16, symbols: false);
        $user = (new User)->forceFill([
            'name' => 'Maria Wea',
            'email' => 'pemilik.demo@flocity.test',
            'email_verified_at' => now(),
            'password_hash' => Hash::make($password),
        ]);
        $user->save();

        return [$user, $password];
    }

    private function removePrevious(): void
    {
        $old = Entity::withTrashed()->where('slug', self::SLUG)->first();
        if (! $old) {
            return;
        }

        // Objek R2 milik entitas lama: media, gambar katalog, cover artikel.
        $fileIds = collect()
            ->merge(EntityMedia::where('entity_id', $old->id)->pluck('media_file_id'))
            ->merge(EntityCatalogItem::where('entity_id', $old->id)->pluck('media_file_id'))
            ->merge(EntityArticle::withoutGlobalScopes()->where('entity_id', $old->id)->pluck('cover_media_id'))
            ->filter()->unique();

        $files = MediaFile::whereIn('id', $fileIds)->get();

        DB::transaction(function () use ($old, $files) {
            DB::table('entity_slugs')->where('entity_id', $old->id)->delete();
            // Entity memakai SoftDeletes: delete() biasa tidak memicu cascade FK.
            $old->forceDelete();
            MediaFile::whereIn('id', $files->pluck('id'))->delete();
        });

        foreach ($files as $file) {
            Storage::disk($file->disk)->delete($file->path);
        }
    }
}
