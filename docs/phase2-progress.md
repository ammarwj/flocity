# Phase 2 — Monetization: rencana bertahap & progress

Status: **rencana**, belum ada kode. Ditulis 2026-12-09.

Sumber yang mengikat dokumen ini: `CLAUDE.md` (section "Paket & batas fitur", "Pembayaran", checklist "Phase 2"), `PRD_Flo_City.md` §2.1, §2.2, §7, §8.5–§8.7, §9.1, §13, §14, dan `docs/erd.md` §5 + §14.

> **Skema sudah ada, jangan rancang ulang.** `docs/erd.md` §5 sudah menetapkan bentuk final `plans`, `features`, `plan_features`, `subscriptions`, `subscription_history`, `invoices`, `payments`, `payment_webhooks`, termasuk index di §11 dan urutan migration di §12 (kelompok 5–6 = Phase 2). Rencana ini mengeksekusi rancangan itu. Satu kolom saja yang diusulkan **baru** — lihat "Perubahan ERD yang diperlukan" di bawah.

> **Prasyarat fase.** PRD §13 menaruh Monetization sesudah Core MVP. Phase 1 belum lulus penuh: nginx + TLS + `client_max_body_size`, staging (untuk angka "< 2 detik"), dan endpoint menerima undangan (`accepted_at` tidak pernah bisa terisi karena rutenya tidak ada) masih terbuka. Tiga sisa itu **bukan** blocker logika Phase 2, tapi dua di antaranya blocker rilis: tanpa nginx ter-konfigurasi, webhook Midtrans tidak punya alamat publik untuk dipanggil, dan tanpa staging tidak ada tempat menguji webhook sebelum production. Jadwalkan `devops` menutupnya paralel dengan Tahap 1–3, dan **jangan** mulai Tahap 4 (webhook) sebelum ada host publik ber-TLS.

---

## 0. Keputusan arsitektur yang ditetapkan sebelum kode

Enam keputusan ini lebih murah diputuskan sekarang daripada diperbaiki di tahap 6.

### Keputusan user 2026-12-09 — empat blocker tertutup

Empat pertanyaan produk yang sebelumnya memblokir Tahap 2, 5, dan 6 sudah dijawab. **Keputusan user, 2026-12-09.** Angkanya bukan tebakan tech lead dan tidak boleh diubah tanpa user.

| # | Keputusan | Mengikat tahap |
|---|---|---|
| 1 | **Downgrade berlaku akhir periode.** Paket lama jalan sampai `ends_at`, lalu turun otomatis ke paket terjadwal | **Tahap 2** (kolom), Tahap 5, Tahap 6 |
| 2 | **Grace period 3 hari.** Fitur paket masih jalan 3 hari sesudah `ends_at`, sesudah itu paket default | Tahap 2 (§0.2), **Tahap 6** |
| 3 | **Upgrade tanpa proration.** Harga penuh paket baru, periode mulai ulang dari tanggal bayar | **Tahap 5** |
| 4 | **Harga tahunan = 10× bulanan** (diskon dua bulan) | **Tahap 1** (seeder) |

Dua konsekuensi yang tidak boleh terlewat:

- **Keputusan 1 memindahkan pekerjaan dari Tahap 5 ke Tahap 2.** `subscriptions.scheduled_plan_id` wajib ada **sejak migration-nya**, bukan ditambahkan nanti — menambah kolom ke tabel langganan yang sudah terisi di production berarti `ALTER TABLE` pada tabel yang setiap request membacanya.
- **Keputusan 2 adalah satu nilai config, bukan angka tersebar.** `config('midtrans.grace_days')` — atau lebih tepat `config('subscription.grace_days')`, karena ini aturan langganan kita, bukan setelan gateway. Angka `3` yang ditulis langsung di `FeatureResolver` **dan** di `ExpireSubscriptions` adalah dua pembaca satu aturan, dan selisihnya muncul sebagai pelanggan yang kehilangan akses sehari lebih cepat dari yang notifikasinya janjikan.
- **Keputusan 4 tidak membuat seeder jadi final.** 10× adalah nilai awal yang admin ubah dari dashboard tanpa deploy (PRD §2.2 aturan 4). Tidak ada konstanta `YEARLY_MULTIPLIER` di kode — pengali itu hidup di seeder saja, dan seeder tidak dibaca saat runtime.

### 0.1 Satu penjawab batas fitur, satu nama file

`api/app/Support/PlanLimits.php` **dibuang** di Tahap 2 (class itu memang menulis sendiri bahwa ia akan dibuang). Penggantinya:

```
api/app/Support/FeatureResolver.php
```

Namanya sengaja sejajar `PermissionResolver` — dua gate, dua sumbu, pola yang sama. Ia menjawab persis tiga pertanyaan dan **tidak ada yang lain**:

| Method | Menjawab |
|---|---|
| `FeatureResolver::limit(Entity $e, string $featureKey): int` | batas numerik (`plan_features.value`) |
| `FeatureResolver::enabled(Entity $e, string $featureKey): bool` | fitur boolean (`plan_features.enabled`) |
| `FeatureResolver::plan(Entity $e): Plan` | paket efektif entitas saat ini |

Pemanggilnya tiga tempat, masing-masing mendelegasikan, tidak menghitung:

1. `api/app/Http/Resources/EntityResource.php` — menerbitkan flag turunan (`gallery_limit`, `can_upload_photo`, dan flag baru).
2. `api/app/Http/Controllers/Api/EntityMediaController.php` — penegakan saat **tambah**.
3. `api/app/Http/Resources/EntityPublicResource.php` + `DirectoryController` — penegakan saat **tampil** (downgrade menyembunyikan).

Yang **tidak** boleh ada: query `plan_features` di controller mana pun, dan konstanta batas di mana pun.

### 0.2 Paket efektif diturunkan dari tanggal, bukan dari kolom `status`

`subscriptions.status` ada di ERD dan tetap dipakai untuk pelaporan, tetapi `FeatureResolver` **tidak boleh mempercayainya sendirian**. Aturannya, sesudah keputusan user 2026-12-09 poin 2 (grace 3 hari):

> Paket efektif = `subscriptions.plan_id` kalau baris ada **dan** `now() <= ends_at + config('subscription.grace_days') hari`. Selain itu: paket default.

Perhatikan apa yang **hilang** dari aturan itu: `status` tidak ikut diperiksa. Grace bukan keadaan yang perlu ditulis lebih dulu oleh scheduler supaya akses berlanjut — ia jendela waktu, dan jendela waktu dihitung dari tanggal. `subscriptions.status` tetap diisi (`active` → `grace` → `expired`) karena admin dan pelaporan perlu melihatnya, dan karena notifikasi Tahap 6 memicu dari perpindahannya; tapi akses **tidak** menunggu tulisan itu.

Tiga jendela, satu rumus:

| Keadaan | `now()` relatif `ends_at` | Paket efektif |
|---|---|---|
| Aktif | sebelum `ends_at` | paket langganan |
| Grace | `ends_at` .. `ends_at + 3 hari` | **paket langganan** — fitur masih jalan |
| Kedaluwarsa | sesudah `ends_at + 3 hari` | paket default, **atau** `scheduled_plan_id` kalau ada |

Alasannya konkret: scheduler bisa mati, terlambat, atau gagal satu malam (`CLAUDE.md` "Deployment" menyebutnya wajib diverifikasi hidup justru karena ini). Kalau resolver membaca `status` saja, langganan kedaluwarsa terlihat abadi sampai seseorang memperhatikan — persis bug yang invarian "disimpan atau diturunkan" ada untuk mencegah. Scheduler di Tahap 6 adalah yang **mencatat** kedaluwarsa (history, notifikasi, status), bukan yang **menentukan** akses.

### 0.3 "Paket Free" tidak boleh jadi nama di kode

ERD §5 menetapkan "entitas tanpa baris `subscriptions` = paket Free". Tapi resolver tetap perlu objek `Plan` untuk membaca `plan_features` — dan `Plan::where('slug', 'free')` adalah pelanggaran langsung invarian "tidak ada nama paket di dalam kode".

Jalan keluarnya satu kolom, bukan satu konstanta: **`plans.is_default BOOLEAN`**, tepat satu baris `true`, ditegakkan partial unique index. Kode bertanya "paket default mana?", admin yang menjawabnya dari dashboard. Admin bisa mengganti isi paket gratis, menamainya ulang, atau menukar paket mana yang default — tanpa deploy, dan itu memang tujuan PRD §2.2 aturan 4.

### 0.4 Bentuk penolakan: 403 + `feature`

`CLAUDE.md` tidak memilih antara 402 dan 403, jadi dipilih di sini dan dipakai konsisten:

| Sebab | Status | Body |
|---|---|---|
| Role/izin tidak berhak | `403` | `{"message": "Anda tidak berhak melakukan tindakan ini."}` (sudah ada di `bootstrap/app.php`) |
| Paket tidak mencakup | `403` | `{"message": "<kalimat untuk pemilik warung>", "feature": "gallery_max_photos", "limit": 10}` |
| Input salah | `422` | `{"message": …, "errors": {"<field>": […]}}` |

`402 Payment Required` ditolak karena ia status yang jarang ditangani benar oleh proxy dan klien, dan karena frontend sudah membedakan dua kasus ini dari ada-tidaknya key `feature`, bukan dari angka status. Yang **mengikat**: body izin tidak pernah menyebut `feature`, dan body paket **selalu** menyebutnya — kalau tidak, frontend tidak bisa membedakan "Anda tidak berhak" dari "paket Anda belum mencakup ini", dan dua pesan itu memerlukan tombol yang berbeda (tidak ada tombol vs "Lihat paket").

Pesan dalam bahasa pengguna nonteknis: "Paket Anda mencakup 10 foto. Hapus satu foto atau tingkatkan paket untuk menambah." — bukan "feature limit exceeded".

### 0.5 Yang menulis status pembayaran hanya satu class

```
api/app/Services/PaymentNotificationService.php
```

Satu-satunya penulis `payments.status`, `invoices.status`, dan satu-satunya pemanggil aktivasi langganan. Halaman sukses, controller apa pun, admin controller apa pun: **tidak pernah** menulis `paid`. Ditegakkan dengan test **statis** yang memindai `api/app/` untuk penulisan `invoices.status = 'paid'` di luar file ini — pola yang sama dengan `VerifiedNotPurchasableProbeTest` Phase 1, dan pola itu sudah terbukti menangkap sesuatu.

### 0.6 `\Midtrans\Notification` TIDAK dipakai — jebakan di vendor

Dibaca langsung dari `api/vendor/midtrans/midtrans-php/Midtrans/Notification.php` (2026-12-09, versi 2.6 terpasang). Constructor-nya:

```php
public function __construct($input_source = "php://input")
{
    $raw_notification = json_decode(file_get_contents($input_source), true);
    $status_response = Transaction::status($raw_notification['transaction_id']);
    $this->response = $status_response;
}
```

Tiga masalah untuk kita, semuanya nyata:

1. Ia membaca `php://input` langsung, melewati `Request` Laravel. Di test dan di belakang proxy, badan request bisa sudah terkonsumsi — hasilnya `null` tanpa error.
2. Ia **tidak memverifikasi `signature_key`** sama sekali. Yang ia lakukan adalah memanggil ulang API Midtrans. Itu bukan verifikasi tanda tangan, dan invarian `CLAUDE.md` menuntut verifikasi tanda tangan.
3. `Transaction::status()` adalah panggilan HTTP keluar di dalam constructor. Satu webhook jadi tergantung ketersediaan jaringan, dan handler-nya tidak bisa diuji tanpa mengetuk Midtrans.

Keputusannya: verifikasi tanda tangan ditulis sendiri — `hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey)` dibandingkan dengan `signature_key` memakai `hash_equals()`. Ini **pengecualian yang disengaja** terhadap invarian "jangan bangun dari nol" (`CLAUDE.md`), dan alasannya ditulis di sini sesuai aturan section itu: library yang ada tidak melakukan hal yang kita butuhkan, dan hal yang kita butuhkan adalah satu baris hash. `midtrans/midtrans-php` tetap dipakai untuk penerbitan Snap token (`\Midtrans\Snap::getSnapToken()`) — di sana ia memang menyelesaikan masalah.

`Transaction::status()` tetap dipanggil, tapi sebagai **korroborasi opsional di dalam job**, bukan sebagai gerbang di dalam request webhook. `gross_amount` datang sebagai string `"20000.00"` — format itu masuk perhitungan tanda tangan apa adanya, jangan di-cast ke int dulu.

---

## Perubahan ERD yang diperlukan

Dicatat di sini, dan `docs/erd.md` diperbarui di Tahap 1 bersama migration-nya.

| Tabel | Perubahan | Alasan |
|---|---|---|
| `plans` | **+ `is_default BOOLEAN NOT NULL DEFAULT false`**, partial unique `WHERE is_default` | §0.3 — kode bertanya "paket default", bukan "paket bernama free" |
| `plans` | **+ `ulid`** | paket muncul di URL admin dan di body checkout; ERD §5 lupa mencantumkannya, sedangkan konvensi §Konvensi mewajibkannya untuk tabel yang idnya muncul di API |
| `subscriptions` | `UNIQUE (entity_id)` dipertahankan | satu baris per entitas, diperbarui saat renewal; riwayat hidup di `subscription_history` |
| `subscriptions` | **+ `scheduled_plan_id BIGINT NULL → plans ON DELETE SET NULL`** | keputusan user 2026-12-09 poin 1 — downgrade berlaku **akhir periode**, jadi paket tujuan perlu tempat tinggal selama sisa periode berbayar. `NULL` = tidak ada perubahan terjadwal. Wajib ada **sejak migration Tahap 2**, bukan ditambahkan di Tahap 5 |
| `invoices` | **+ `period_start`, `period_end TIMESTAMPTZ`** | ERD §5 sudah mewajibkan "periode pada saat transaksi" sebagai snapshot di prosa, tapi kolomnya tidak ada di tabel. Tanpa ini, periode invoice lama hanya bisa dihitung ulang dari `plans` — persis join yang invarian snapshot melarang |

Tiga gap ERD §14 yang **tetap terbuka** sesudah Phase 2: poin 5 (`subscription_items`), poin 6 (retensi log), poin 7 (alur refund). Lihat "Sengaja tidak dikerjakan".

---

## Tahap 1 — `plans`, `features`, `plan_features` + seeder

**Status: selesai (backend), 2026-12-09.** `qa` belum menjalankan pasangan pembanding di bawah secara eksplisit sebagai test suite baru — dibuktikan manual lewat `psql` dan `migrate:fresh --seed` 2×; lihat "Hasil verifikasi" di bawah.

`backend` → `qa`

**Berkas dibuat**
- `api/database/migrations/2025_01_01_000080_create_plans_table.php`
- `api/database/migrations/2025_01_01_000081_create_features_table.php`
- `api/database/migrations/2025_01_01_000082_create_plan_features_table.php`
- `api/app/Models/Plan.php`, `api/app/Models/Feature.php`
- `api/database/seeders/PlanSeeder.php`, `api/database/seeders/FeatureSeeder.php`
- `api/database/factories/PlanFactory.php`, `api/database/factories/FeatureFactory.php`

**Berkas diubah**
- `api/database/seeders/DatabaseSeeder.php` — urutan: feature dulu, lalu plan, lalu plan_features
- `api/database/seeders/PermissionSeeder.php` — tambah `plans.view`, `plans.manage` (scope platform). **`payments.manage` tetap tidak di-seed** (ERD §14 poin 7, dan seeder itu sudah menulis alasannya)
- `docs/erd.md` §5 + §11 — kolom baru §"Perubahan ERD"

**Invarian yang mengikat**
- "tidak ada nama paket di dalam kode" — seeder ini **bukan** daftar final. Ia idempotent, memakai `slug` sebagai kunci upsert, dan **tidak memangkas** paket yang admin tambahkan sendiri (beda dari `PermissionSeeder` yang memang memangkas). Seeder yang menghapus paket buatan admin saat deploy akan memutus langganan yang sedang berjalan.
- Konvensi ERD: uang `BIGINT` rupiah penuh. `price_monthly`/`price_yearly` bukan `DECIMAL`, bukan sen.
- **`price_yearly` = 10× `price_monthly`** (diskon dua bulan) — keputusan user 2026-12-09 poin 4. Jadi Rp200.000 / Rp500.000 / Rp1.000.000, dan Rp0 untuk paket default. Pengali itu hidup **di seeder saja**: tidak ada konstanta `YEARLY_MULTIPLIER` di `app/`, dan tidak ada kode runtime yang menghitung harga tahunan dari harga bulanan. Admin mengubah salah satunya tanpa menyentuh yang lain, dan itu memang tujuan PRD §2.2 aturan 4 — harga tahunan yang dihitung saat checkout akan diam-diam mengabaikan angka yang admin setel.
- Enum `TEXT` + `CHECK`, bukan tipe `ENUM` PostgreSQL.

**Feature key awal** (diturunkan harfiah dari PRD §2.1, bukan ditebak):
`gallery_max_photos` (limit), `full_description`, `whatsapp_button`, `contact_form`, `basic_analytics`, `no_third_party_ads`, `custom_cover`, `catalog`, `custom_forms` (limit), `articles`, `advanced_analytics`, `custom_cta`, `multi_category` (limit), `subpages`, `max_managers` (limit), `promo_features`, `category_priority`, `priority_support`.

`max_managers` perlu perhatian: PRD §2.1.D menaruh "Beberapa admin pengelola" di Premium, sedangkan Phase 1 **sudah** mengirimkan undangan anggota tanpa batas apa pun. Artinya memasang gate ini berarti memasang gate baru di jalur yang sudah jalan — itu perubahan perilaku yang user rasakan. **Masih menunggu keputusan user**, lihat section "Masih menunggu keputusan user" poin 1.

Sampai keputusan itu ada, `max_managers` **di-seed sebagai feature key dengan nilai yang tidak membatasi apa pun** dan **tidak ada kode yang membacanya**. Alasannya: key yang ada di tabel tapi tidak pernah dibaca tidak berbahaya dan tidak mengubah perilaku, sedangkan `FeatureResolver` yang sudah memanggilnya di `EntityMemberController` berarti keputusan produk sudah diambil diam-diam oleh tahap teknis. Jangan pasang gate-nya di Tahap 2.

**Pasangan pembanding test**
- Dua paket berbeda, feature key yang sama, `value` berbeda → `plan_features` membalas dua angka berbeda. Test satu paket akan hijau walau join-nya salah dan selalu mengembalikan baris pertama.
- Seeder dijalankan **dua kali** → jumlah baris `plans` sama, dan paket buatan tangan yang disisipkan di antara dua run **masih ada**. Satu run saja akan hijau walau seeder-nya memangkas.
- `is_default`: coba `INSERT` paket kedua ber-`is_default = true` → gagal di level database. Assert satu baris saja akan hijau walau index-nya tidak ada.

**Definisi selesai**: `migrate`, `migrate:rollback`, `migrate:fresh --seed` (2×) semuanya exit 0; `pint` bersih; `docs/erd.md` sudah mencerminkan kolom nyata.

**Hasil verifikasi (2026-12-09, dijalankan dari `api/` lewat `docker compose run`)**
- `php artisan migrate --step`: exit 0, tiga migration baru `Ran` di batch baru.
- `php artisan migrate:rollback --step=3`: exit 0, `migrate:status` sesudahnya tidak lagi menampilkan tiga migration itu.
- `php artisan migrate --step` lagi: exit 0, mengembalikan ketiganya.
- `php artisan migrate:fresh --seed --force`: exit 0, dua kali berturut. `FeatureSeeder` lalu `PlanSeeder` jalan sesudah `PublicServiceCategorySeeder` di kedua run.
- Isi database sesudah seed (`psql`): `plans` 4 baris (`free` 0/0, `basic` 20000/200000, `advance` 50000/500000, `premium` 100000/1000000), tepat satu `is_default = true` (`free`); `features` 18 baris; `plan_features` 37 baris (`max_managers` sengaja 0 baris — lihat di atas).
- `./vendor/bin/pint`: `PASS`, 195 file, nol perubahan.
- `composer test` (121 test Phase 1): seluruhnya **PASS**, tidak ada regresi dari migration/seeder baru.
- Belum dijalankan: test otomatis untuk tiga pasangan pembanding di atas (partial unique index via `INSERT` gagal, dua paket beda limit, seeder idempotent lewat test bukan manual) — ini pekerjaan `qa` sebelum Tahap 2 dimulai, bukan bagian yang backend tunda sendiri.

**Perbaikan susulan (2026-12-09, temuan `qa`): seeder menimpa balik kolom milik admin**

`qa` menulis `tests/Feature/PlanFeatureSchemaTest.php::test_seeder_rerun_does_not_overwrite_admin_edited_plan_fields` dan membuktikannya MERAH: `PlanSeeder` meng-upsert `price_monthly` setiap run, jadi deploy yang menjalankan seeder ulang (mis. menambah paket baru) menimpa balik harga yang admin ubah dari dashboard — bertentangan dengan CLAUDE.md "paket, harga, fitur, dan batas dikelola admin lewat dashboard".

Diperbaiki, prinsip: baris BARU diisi penuh; baris yang SUDAH ADA hanya kolom STRUKTURAL (dibaca kode untuk logika, bukan isi yang admin kurasi) yang masuk daftar update upsert.

- `PlanSeeder`: kolom update dipersempit dari semua kolom jadi `['is_default', 'updated_at']`. `name`, `description`, `price_monthly`, `price_yearly`, `sort_order`, `is_active`, `ulid` milik admin — tidak ditimpa re-seed. `is_default` tetap struktural (partial unique index menuntutnya konsisten dengan definisi seeder).
- `FeatureSeeder`: pola sama, kolom update dipersempit jadi `['updated_at']`. `name`, `type`, `unit` milik admin (`Admin\FeatureController::update`, Tahap 3) — tidak ditimpa.
- `CategorySeeder`: **temuan terpisah, bug Phase 1 yang sudah ada**, sama pola. `Admin\CategoryController::update()` mengizinkan admin mengubah `name`, `tint`, `sort_order`, `is_active` (CLAUDE.md "daftar paket, harga, kategori, FAQ, dan nomor layanan darurat tidak hardcode"), tapi seeder menimpa keempatnya tiap run. Diperbaiki sekaligus (kecil): kolom update dipersempit jadi `['updated_at']`.
- `PublicServiceCategorySeeder`: pola sama (`name`, `icon`, `sort_order` di kolom update), **dicatat, tidak diubah**. Belum ada admin endpoint yang menulis `public_service_categories` (Phase 3) — tidak ada bug nyata hari ini, tapi pola ini akan perlu diperbaiki begitu CRUD admin layanan publik mendarat.
- `RegionSeeder`, `RoleSeeder`: **dikonfirmasi benar menimpa, tidak diubah.** `RoleSeeder` — tidak ada endpoint admin yang mengubah `platform_roles`/`entity_roles` (role itu lantai sistem tetap, CLAUDE.md "role platform dan role entitas adalah dua sumbu terpisah"); menimpa `name`/`description` tiap run aman dan memang perlu (`pruneRemovedRoles` menuntut nama role sinkron dengan definisi seeder). `RegionSeeder` — borderline: `Admin\RegionController::updateName` MEMANG mengizinkan admin mengoreksi `name` wilayah by `code` (typo dataset Kemendagri), jadi berpotensi pola bug yang sama. Tidak diubah di sini: deployment checklist CLAUDE.md eksplisit "seeder wilayah ... hanya saat perlu" (bukan jalur rutin tiap deploy via `DatabaseSeeder` seperti plan/feature/category), jadi risikonya jauh lebih rendah. Diserahkan ke tech-lead untuk keputusan eksplisit, bukan diperbaiki diam-diam di sini.

**Regresi tersembunyi ditemukan selagi memperbaiki** (bukan dari perubahan seeder — dari integrasi `FeatureResolver` ke `EntityMediaController` Tahap 2, dikerjakan agent paralel): dua test Phase 1 (`UploadLimitBypassProbeTest`, `EntityMediaUploadTest`) membuat entitas tanpa baris `subscriptions` sama sekali, lalu upload "sah" di dalamnya mulai ditolak 403 oleh gate `gallery_max_photos` paket default (limit 0 di seeder — benar sesuai PRD §2.1.A, Free tidak menyebut galeri). Test-test itu menguji validasi upload (ukuran, mime, isolasi, izin), bukan batas paket, jadi diperbaiki dengan memberi entitas langganan `active()` ber-`gallery_max_photos` cukup di fixture-nya (`givePlanWithGalleryLimit()`), tidak dengan mengubah `FeatureResolver`/`EntityMediaController` yang sudah benar.

**Hasil verifikasi ulang sesudah semua perbaikan di atas**
- `php artisan test --filter=PlanFeatureSchemaTest`: 8 passed — `test_seeder_rerun_does_not_overwrite_admin_edited_plan_fields` yang tadinya merah sekarang **PASS**, tanpa diubah.
- `php artisan migrate:fresh --seed --force` 2× berturut: exit 0 keduanya.
- `composer test` (penuh): **140 passed (380 assertions)**, nol gagal.
- `./vendor/bin/pint`: `PASS`, 204 file.

---

## Tahap 2 — `FeatureResolver`: penjawab tunggal batas fitur

`backend` → `qa` → `security`

Ini tahap paling berisiko di Phase 2, karena ia **mengubah jalur yang sudah dipakai** (galeri Phase 1), bukan menambah jalur baru.

**Berkas dibuat**
- `api/app/Support/FeatureResolver.php` — §0.1
- `api/app/Models/Subscription.php` (model saja; migration tabelnya di Tahap 4 — model boleh mendahului kalau resolver sudah butuh relasinya, tapi lebih bersih: pindahkan migration `subscriptions` + `subscription_history` ke **tahap ini**, dan sisakan `invoices`/`payments`/`payment_webhooks` untuk Tahap 4. Urutan ERD §12 kelompok 6 tetap terjaga.)
- `api/database/migrations/2025_01_01_000083_create_subscriptions_table.php`
- `api/database/migrations/2025_01_01_000084_create_subscription_history_table.php`
- `api/app/Exceptions/FeatureLimitException.php` — melempar 403 + `feature` (§0.4), satu-satunya penghasil bentuk body itu
- `api/database/factories/SubscriptionFactory.php` — wajib punya state `active()`, `grace()`, `expired()`, dan `scheduledDowngrade()`. Empat keadaan itu adalah empat cabang `FeatureResolver`, dan factory tanpa state-nya memaksa setiap test merakit tanggalnya sendiri — lalu merakitnya salah, lalu hijau
- `api/config/subscription.php` — **satu-satunya tempat `grace_days` hidup** (keputusan user 2026-12-09 poin 2, nilainya `3`). Bukan `config/midtrans.php`: grace adalah aturan langganan Flo City, bukan setelan gateway, dan menaruhnya di sana akan membuatnya terlihat seperti sesuatu yang Midtrans tentukan

**Berkas diubah**
- `api/app/Support/PlanLimits.php` — **dihapus**
- `api/app/Http/Resources/EntityResource.php` — `PlanLimits::freeGalleryLimit()` → `FeatureResolver::limit($this->resource, 'gallery_max_photos')`; tambah flag `plan` (`{slug, name}`), `subscription_active`, `subscription_ends_at`
- `api/app/Http/Controllers/Api/EntityMediaController.php` — penegakan saat tambah, sebelum konversi gambar (jangan konversi 9MB lalu menolaknya)
- `api/app/Models/Entity.php` — relasi `subscription(): HasOne`
- `api/bootstrap/app.php` — render `FeatureLimitException`
- `api/.env.example` — `SUBSCRIPTION_GRACE_DAYS=3`
- `docs/api-contract.md` §4 — baris `gallery_limit` berhenti berbunyi "Phase 1 memakai nilai Free"; tambah `plan`, `subscription_active`, `subscription_ends_at`, `scheduled_plan`
- `web/lib/api/types.ts` — `EntityDashboard` ditambah field baru

**Migration `subscriptions` wajib memuat `scheduled_plan_id` sejak sekarang** (keputusan user 2026-12-09 poin 1). Kolomnya tidak dipakai kode apa pun sampai Tahap 5 — dan itu benar: kolom kosong pada tabel baru gratis, sedangkan `ALTER TABLE` pada tabel langganan yang setiap request membacanya di production adalah migration berisiko yang `CLAUDE.md` mewajibkan dinyatakan risikonya lebih dulu. Lebih murah menambahkannya sekarang.

**Invarian yang mengikat**
- "tidak ada nama paket di dalam kode" — resolver membaca `plans.is_default` dan `features.key`, tidak pernah `plans.slug`/`name`.
- "langganan milik entitas, bukan akun" — resolver menerima `Entity`, **tidak pernah** `User`. Signature-nya yang menegakkan ini: tidak ada cara memanggilnya dengan akun.
- "klien tidak menyusun ulang aturan server" — frontend membaca `gallery_limit`, tidak pernah menghitung dari `plan.slug`.
- "Dua deploy, bukan satu" — perubahan ini **menambah** field, tidak mengubah bentuk yang ada. `gallery_limit` tetap integer, tetap 0 selama paket default menyetelnya 0 (PRD §2.1.A tidak menyebut galeri). Web lama tetap jalan. **Rilis bisa dipecah: API dulu, web menyusul.**

**Pasangan pembanding test** (ini daftar periksa `.claude/agents/qa.md` baris "Batas galeri per paket" dan "Gate paket")
- **Dua entitas dalam SATU akun**, paket berbeda (satu tanpa baris `subscriptions`, satu berlangganan paket ber-`gallery_max_photos = 30`) → dua `gallery_limit` berbeda di response. Assert satu entitas akan hijau walau batasnya diambil dari akun — dan itu persis bug yang invarian kepemilikan ada untuk mencegah.
- Entitas yang sama, **sebelum vs sesudah** baris langganan dibuat → batas naik. Satu keadaan saja akan hijau walau resolver selalu mengembalikan nilai default.
- **Tiga jendela grace, tiga hasil** (§0.2, keputusan user 2026-12-09 poin 2). `ends_at` kemarin → fitur **masih** jalan; `ends_at` 2 hari lalu → masih jalan; `ends_at` **4 hari lalu** → paket default. Menguji hanya "sudah lewat vs belum lewat" akan hijau walau `grace_days` dibaca sebagai `0` — dan gejalanya pelanggan kehilangan akses tiga hari lebih cepat dari yang notifikasinya janjikan, tanpa ada yang merah.
- Batas jendela diuji pada **kedua sisinya**: tepat `ends_at + 3 hari` minus satu menit → masih jalan; plus satu menit → default. Off-by-one di perbandingan tanggal adalah bug yang hanya muncul di satu hari dari tiga, jadi test yang mengambil "4 hari lalu" saja tidak menjepitnya.
- `grace_days` diubah lewat config jadi `0` → entitas yang tadinya grace langsung turun. Ini yang membuktikan angkanya **dibaca dari config**, bukan ditulis di kode; test yang memakai nilai default saja akan hijau walau `3` hardcode di dua tempat.
- `status = 'active'` tapi **`ends_at` + grace sudah lewat** → batas turun ke default **tanpa scheduler pernah jalan** (§0.2). Ini test yang membedakan "diturunkan" dari "disimpan"; tanpanya, bug `status` basi tidak akan pernah merah.
- `status = 'cancelled'` tapi `ends_at` **belum** lewat → masih dapat paketnya sampai habis masa bayar. Pasangannya `expired` + `ends_at` + grace lewat → default.
- `scheduled_plan_id` **terisi vs NULL**, keduanya dengan `ends_at` + grace sudah lewat → satu turun ke paket terjadwal, satu ke paket default. Kolom ini belum dipakai sampai Tahap 5, jadi test ini **ditulis di Tahap 5**, bukan di sini — dicatat di tahap ini hanya supaya migration-nya tidak lupa.
- Upload foto ke-11 pada paket ber-batas 10 → `403` + body berisi key `feature`. Pembandingnya: upload foto ke-11 oleh **anggota tanpa izin** `entity.gallery.manage` → `403` **tanpa** key `feature`. Dua 403 yang tidak bisa dibedakan adalah kegagalan §0.4, dan test yang hanya meng-assert `403` akan hijau di kedua kasus walau bentuk body-nya sama.
- Sabotase wajib dicoba: kosongkan `FeatureResolver::limit()` jadi `return PHP_INT_MAX`. Kalau tidak ada test yang merah, itu temuan, bukan kelulusan.

**`security`**: resolver adalah gate. Periksa ia tidak bisa dilewati lewat `?plan=` di request mana pun, dan tidak ada endpoint yang menerima batas dari klien.

**Definisi selesai**: `PlanLimits.php` tidak ada lagi di repo (`grep` bersih); seluruh suite Phase 1 (121 test) tetap hijau; `docs/api-contract.md` diperbarui.

---

## Tahap 3 — Admin CRUD paket, fitur, dan batas (tanpa deploy)

`backend` → `qa` → `frontend` → `qa` → `security`

**Status BAGIAN API: selesai, 2026-12-09.** Bagian web (`web/app/admin/paket/*`) **belum dikerjakan** — di luar lingkup tugas ini, menunggu agent `frontend`.

### Hasil — bagian API

**Berkas dibuat**
- `api/app/Http/Controllers/Api/Admin/PlanController.php` — index, store, update, `syncFeatures` (`PUT /{plan:ulid}/features`)
- `api/app/Http/Controllers/Api/Admin/FeatureController.php` — index, store, update
- `api/app/Http/Requests/Admin/StorePlanRequest.php`, `UpdatePlanRequest.php`, `SyncPlanFeaturesRequest.php`, `StoreFeatureRequest.php`, `UpdateFeatureRequest.php`
- `api/app/Http/Resources/Admin/PlanResource.php`, `Admin/FeatureResource.php`
- `api/app/Policies/PlanPolicy.php` — gate `plans.manage` (create/update/syncFeatures) / `plans.view` (viewAny/view)
- `api/app/Services/PlanConfigurationService.php` — satu-satunya penulis `plans` + `plan_features`, satu-satunya pemanggil `AuditLog::record()` untuk perubahan paket
- `api/tests/Feature/Admin/PlanConfigurationTest.php` — 8 test, semua pasangan pembanding yang diminta

**Berkas diubah**
- `api/routes/api.php` — enam rute baru di grup admin yang sudah ada (`auth:api` + `platform.staff`): `GET/POST /admin/plans`, `PUT /admin/plans/{ulid}`, `PUT /admin/plans/{ulid}/features`, `GET/POST /admin/features`, `PUT /admin/features/{ulid}`
- `docs/api-contract.md` §6 — delapan baris baru di tabel "Admin platform"

**Siapa penjawab tunggal**
- Penulisan `plans`/`plan_features`: `PlanConfigurationService` saja. Controller tidak memanggil `Plan::create()`/`update()`/`sync()` langsung.
- Audit log perubahan paket: `PlanConfigurationService` saja (`plan.created`, `plan.updated`, `plan.features.synced`). `FeatureController` memanggil `AuditLog::record()` sendiri untuk `feature.created`/`feature.updated` — **catatan**: ini BUKAN `plans`/`plan_features`, jadi tidak melanggar "satu-satunya penulis" di atas (yang mengikat untuk dua tabel itu saja, sesuai instruksi tugas), tapi dicatat eksplisit supaya tidak ambigu kalau dibaca ulang nanti.
- Gate wewenang: `PlanPolicy` (plans) dan pemeriksaan `hasPlatformPermission('plans.view'/'plans.manage')` manual (features, sama pola dengan `CategoryController` — tidak ada permission `features.*` terpisah, PRD §2.2 aturan 4 memperlakukan fitur sebagai bagian konfigurasi paket).

**Bentuk penolakan dipakai**
- `403` pesan generik Policy ("Anda tidak berhak melakukan tindakan ini.") untuk gate `plans.manage`/`plans.view` yang gagal.
- `403` pesan middleware ("Hanya staf platform yang dapat mengakses area ini.") untuk bukan staf platform — tidak berubah dari Phase 1, dipakai ulang di sini.
- `422` dengan `errors.<field>` untuk validasi `SyncPlanFeaturesRequest`/`StorePlanRequest`/dll — termasuk aturan silang `type = 'limit'` wajib `value`, `type = 'boolean'` tidak boleh `value`.
- **Tidak ada** endpoint di tahap ini yang menghasilkan bentuk 403+`feature` (§0.4) — itu bentuk gate PAKET terhadap entitas (Tahap 2), bukan gate admin.

**Perubahan bentuk response API — tidak breaking**
- Murni **endpoint baru** (`/api/admin/plans`, `/api/admin/features`). Tidak ada field yang diubah atau dihapus di resource yang sudah ada (`EntityResource`, dll). Web lama tetap jalan tanpa perubahan apa pun.

**Invarian yang diverifikasi berlaku (bukan diasumsikan)**
- "wewenang datang dari izin per-anggota, bukan dari nama role" — gate memeriksa `plans.manage`/`plans.view` via `PlanPolicy`/`hasPlatformPermission()`, tidak ada satu pun pengecekan `$role->slug`. Dibuktikan: admin ber-role `admin` TANPA grant → 403; admin ber-role `admin` sama persis DENGAN grant lewat `user_platform_permissions` → 200, endpoint yang sama.
- "tidak ada jalur dari endpoint ini ke tabel `invoices`" — diverifikasi dengan `grep -rn "invoices" app/Services/PlanConfigurationService.php app/Http/Controllers/Api/Admin/PlanController.php app/Http/Controllers/Api/Admin/FeatureController.php` → nol hasil.
- `is_default` partial unique index — `PlanConfigurationService` memindahkan flag dari paket lama DI DALAM `DB::transaction()` sebelum menyalakannya di paket baru, bukan trigger DB. Dibuktikan: ubah paket B jadi `is_default = true` saat paket A sudah default → tepat satu baris `true` sesudahnya, tidak ada 500 dari pelanggaran index.
- `features.type` hanya `boolean`/`limit`, `value` hanya bermakna untuk `limit` — ditegakkan di `SyncPlanFeaturesRequest::withValidator()` (422 kalau dilanggar), bukan dipercaya dari payload begitu saja.
- `PlanSeeder`/`FeatureSeeder` kolom update tetap `['is_default','updated_at']`/`['updated_at']` — **tidak disentuh** di tugas ini, diverifikasi dengan membaca ulang kedua file, tidak ada edit.

**Temuan terkait CLAUDE.md tugas #5 (menonaktifkan paket)**
Diperiksa eksplisit, bukan diasumsikan: `test_inactive_plan_is_still_fully_read_by_feature_resolver_for_its_subscriber` membuat paket `is_active = false` lalu membaca `gallery_limit`-nya lewat `FeatureResolver` via HTTP nyata — **PASS**. `FeatureResolver::plan()`/`limit()` (dibaca ulang dari `api/app/Support/FeatureResolver.php`) memang tidak menyebut `is_active` sama sekali di method mana pun. **Bukan bug** — resolver sudah benar sesuai docblock-nya sendiri, tidak ada yang diperbaiki.

**Pasangan pembanding test — delapan test, semua di `PlanConfigurationTest.php`**
1. Admin DENGAN `plans.manage` vs TANPA, `POST /admin/plans` → 201 vs 403.
2. Admin platform (tanpa `plans.manage`) vs owner entitas di `/admin/plans` — keduanya 403, **pesan beda**: owner mendapat pesan middleware `platform.staff` persis, admin mendapat pesan Policy generik persis. Dua assert pesan berbeda dalam satu test.
3. **Tanpa deploy**: baseline `gallery_limit = 10` → `PUT .../features` ubah `value` jadi `42` → `GET` berikutnya (request HTTP baru, tanpa `config:clear`, tanpa restart proses) → `42`.
4. Paket baru dibuat lewat `POST /admin/plans` (bukan seeder) + `PUT .../features` → entitas yang disubscribe ke paket itu (factory `Subscription`) mendapat limitnya (`17`) di `GET /api/entities/{ulid}`.
5. `is_active = false` → `Plan::active()` tidak lagi mengembalikannya (pembanding sebelum/sesudah), **dan** entitas yang berlangganan tetap mendapat `gallery_limit` penuh (`25`) di endpoint HTTP yang sama. Kedua assert dalam satu test, sesuai tugas.
6. `is_default` dipindah dari paket lama ke paket baru dalam satu `PUT` → paket lama `is_default = false`, paket baru `true`, `Plan::default()->count() === 1`.
7. `SyncPlanFeaturesRequest` menolak fitur `type = 'limit'` tanpa `value` → 422 dengan field error yang tepat.
8. Resolver tidak memeriksa `is_active` — dibuktikan lewat endpoint HTTP nyata, bukan unit test resolver.

**Hasil verifikasi (2026-12-09, dari root repo lewat `docker compose exec -T api`)**
- `php artisan test --filter=PlanConfigurationTest`: **8 passed (32 assertions)**.
- `composer test` (penuh): **152 passed (434 assertions)**, nol gagal. Baseline sebelumnya 144 passed — bertambah tepat 8, sesuai test baru. **Tidak ada regresi.**
- `./vendor/bin/pint`: `PASS`, 218 file, nol perubahan.
- `php artisan migrate:fresh --seed --force`: **exit 0**. Tidak ada migration baru di tahap ini (tidak dibutuhkan — skema `plans`/`plan_features` sudah lengkap dari Tahap 1/2); diverifikasi tetap tidak merusak apa pun.

**Belum diuji / di luar lingkup API**
- Pasangan "foto ke-31 pada entitas yang tetap mendapat batas"-nya yang melibatkan R2 nyata tidak diulang di sini — sudah tercakup `GalleryFeatureLimitHttpTest`/`R2RealUploadProbeTest` Tahap 1/2, tidak perlu diduplikasi.
- Endpoint publik daftar paket (`GET /api/plans` tanpa prefix admin) **belum ada** — baru direncanakan Tahap 8 (frontend `/paket`). Pasangan "hilang dari daftar paket publik" di tugas ini diuji lewat scope `Plan::active()` langsung (dicatat eksplisit di CLAUDE.md tugas #5 sebagai yang diizinkan kalau endpoint publiknya belum ada).
- `DELETE`/penghapusan paket: tidak ada endpoint-nya, sesuai instruksi tugas (tidak diminta) dan sejalan PRD (paket tidak dihapus, hanya dinonaktifkan).
- Rate limiting pada endpoint admin paket: tidak ditambahkan khusus — grup admin Phase 1 juga tidak memakainya secara eksplisit di luar `auth`; tidak berubah dari pola yang sudah ada.

**Berkas dibuat (API)**
- `api/app/Http/Controllers/Api/Admin/PlanController.php` — index, store, update, `PUT /{plan:ulid}/features`
- `api/app/Http/Controllers/Api/Admin/FeatureController.php` — index, store, update
- `api/app/Http/Requests/Admin/StorePlanRequest.php`, `UpdatePlanRequest.php`, `SyncPlanFeaturesRequest.php`
- `api/app/Http/Resources/Admin/PlanResource.php`, `Admin/FeatureResource.php`
- `api/app/Policies/PlanPolicy.php` — gate `plans.manage` / `plans.view`
- `api/app/Services/PlanConfigurationService.php` — satu-satunya penulis `plans` + `plan_features`, dan satu-satunya pemanggil `AuditLog::record()` untuk perubahan paket

**Berkas diubah**
- `api/routes/api.php` — grup `admin` yang sudah ada (`auth:api` + `platform.staff`)
- `docs/api-contract.md` §6 — tabel "Admin platform"

**Berkas dibuat (web)**
- `web/app/admin/paket/page.tsx`, `web/app/admin/paket/form-state.ts`, `web/app/admin/paket/actions.ts`
- `web/components/admin/plan-features-editor.tsx`
- `web/lib/api/admin.ts`, `admin-types.ts` — diperluas

**Invarian yang mengikat**
- "wewenang datang dari izin per-anggota, bukan dari nama role" — gate memeriksa `plans.manage`, **tidak pernah** `$role->slug === 'admin'`. Lantai role `admin` tetap sempit; super admin memberikan `plans.manage` per-orang lewat `user_platform_permissions`.
- PRD §8.5 "Perubahan konfigurasi harus tercatat dan tidak boleh mengubah transaksi historis" → audit log beraktor wajib, dan tidak ada jalur dari endpoint ini ke tabel `invoices`.
- `"use server"` hanya mengekspor fungsi async — nilai awal form hidup di `form-state.ts` terpisah. Ini bug yang **sudah terjadi dua kali** di `/admin/kategori` dan `/admin/wilayah`, `bun run build` hijau dan halamannya tetap 200. Jangan ulangi ketiga kali.
- Halaman di balik login memakai `export const instant = false`, bukan `<Suspense>`.
- `unslop` dijalankan pada halaman baru, nol emoji, `scrollWidth` sama persis dengan viewport di 390px.
- Satu aksen kuning per halaman — halaman paket punya banyak tombol, mudah melanggar.

**Pasangan pembanding test**
- Admin **dengan** `plans.manage` vs admin **tanpa** izin itu, endpoint yang sama → 200 vs 403. Satu admin saja akan hijau walau gate-nya kosong.
- Admin platform vs **owner entitas** di endpoint admin paket → 403 keduanya, tapi dengan **alasan berbeda**: owner berhenti di `platform.staff` (assert **pesan** middleware-nya, bukan statusnya — `EnsurePlatformStaff` bisa dikosongkan total dan 117 test Phase 1 tetap hijau, itu temuan yang sudah tercatat di `CLAUDE.md`).
- **Tanpa deploy**: ubah `plan_features.value` lewat endpoint admin, lalu panggil `GET /api/entities/{ulid}` sebagai owner → `gallery_limit` **sudah berubah** di request berikutnya, tanpa restart apa pun, tanpa `config:clear`. Ini satu-satunya test yang benar-benar membuktikan acceptance criteria "tanpa deploy"; test yang hanya meng-assert "PUT membalas 200" tidak membuktikannya.
- Buat paket **baru** lewat endpoint admin (bukan seeder), langganankan entitas ke paket itu → batasnya berlaku. Kode yang hanya mengenal paket seeder akan merah di sini.
- Tandai paket `is_active = false` → tidak muncul di daftar paket publik, **tapi** entitas yang sedang berlangganan padanya **tidak** kehilangan fiturnya. Pasangannya wajib ada; menonaktifkan paket adalah aksi pemasaran, bukan pencabutan layanan.

---

## Tahap 4 — Checkout → invoice (snapshot) → Snap → webhook → aktivasi

**Status: 4a + 4b selesai (backend), 2026-12-09.** `composer test` 202 lulus (682 assertions), `pint` PASS 243 berkas, `migrate`/`rollback`/`migrate:fresh --seed` 2× semuanya exit 0. Hasil lengkap, keputusan desain, tujuh sabotase, dan dua temuan lingkungan ada di "Hasil Tahap 4" di bawah. **`qa` dan `security` belum jalan** — keduanya tetap wajib (tahap ini menyentuh uang).

`backend` → `qa` → **`security` (wajib, menyentuh uang)** → `frontend` → `qa` → `security`

Tahap terbesar. Ia bisa dipecah jadi 4a (invoice + Snap token) dan 4b (webhook + aktivasi) yang masing-masing bisa di-merge: 4a tanpa 4b menghasilkan invoice yang selamanya `pending` — itu keadaan yang aman dan benar, karena satu-satunya penulis `paid` memang belum ada.

**Berkas dibuat (4a)**
- `api/database/migrations/2025_01_01_000085_create_invoices_table.php`
- `api/database/migrations/2025_01_01_000086_create_payments_table.php`
- `api/app/Models/Invoice.php`, `api/app/Models/Payment.php`
- `api/app/Services/InvoiceService.php` — satu-satunya pembuat invoice **dan** satu-satunya penghasil `invoices.number` (format + unik di satu tempat; nomor invoice yang dirakit di dua tempat akan bentrok tepat saat dua orang checkout bersamaan)
- `api/app/Services/MidtransSnapService.php` — pembungkus `\Midtrans\Snap::getSnapToken()`; satu-satunya tempat `MIDTRANS_SERVER_KEY` dibaca
- `api/app/Http/Controllers/Api/SubscriptionCheckoutController.php`
- `api/app/Http/Requests/Subscription/StoreCheckoutRequest.php`
- `api/app/Http/Resources/InvoiceResource.php`
- `api/app/Policies/SubscriptionPolicy.php` — gate `entity.subscription.manage`
- `api/config/midtrans.php` — config, bukan `env()` tersebar

**Berkas dibuat (4b)**
- `api/database/migrations/2025_01_01_000087_create_payment_webhooks_table.php`
- `api/app/Models/PaymentWebhook.php`
- `api/app/Http/Controllers/Api/MidtransWebhookController.php` — **tipis**: simpan, balas, selesai
- `api/app/Services/MidtransSignatureVerifier.php` — §0.6
- `api/app/Services/PaymentNotificationService.php` — §0.5, satu-satunya penulis status
- `api/app/Services/SubscriptionActivationService.php` — satu-satunya penulis `subscriptions` + `subscription_history`
- `api/app/Jobs/ProcessPaymentWebhook.php`

**Berkas diubah**
- `api/routes/api.php` — `POST /api/webhooks/midtrans` **di luar** `auth:api` (Midtrans tidak punya token kita), dengan `throttle` sendiri
- `api/database/seeders/PermissionSeeder.php` — tambah `entity.subscription.manage` (scope entity, lantai role `owner`), `payments.view` (scope platform)
- `api/.env.example` — `MIDTRANS_MERCHANT_ID`, `MIDTRANS_SNAP_URL` kalau perlu (lima variabel Midtrans sudah ada)
- `docs/api-contract.md` §6 + §8

**Alur, mengikuti PRD §7.2 langkah demi langkah**

1. Owner memilih paket + periode → `POST /api/entities/{ulid}/checkout`.
2. `SubscriptionCheckoutController` → `authorize('subscribe')` → `InvoiceService::issue()`.
3. Invoice menyimpan **snapshot**: `plan_name_snapshot`, `billing_period_snapshot`, `amount`, `period_start`, `period_end`. Harga dibaca dari `plans` **satu kali, saat ini**, lalu dibekukan.
4. `MidtransSnapService::token($invoice)` — `gross_amount` dari `invoices.amount`, `order_id` dari `invoices.number`. Satu baris `payments` berstatus `pending` dengan `gateway_order_id` = `order_id`.
5. API membalas `{snap_token, redirect_url, invoice: {...}}`. Frontend membuka Snap.
6. Midtrans → `POST /api/webhooks/midtrans`.
7. Controller: verifikasi tanda tangan → **`INSERT` ke `payment_webhooks`** → dispatch job → `200`. Titik.
8. Job: baca invoice **milik sistem**, petakan status, tulis `payments` + `invoices`, panggil aktivasi, tulis `subscription_history`, `AuditLog::record()` dengan `actor_type = 'system'`.

**Invarian yang mengikat**
- "pembayaran berhasil hanya karena webhook terverifikasi" — tidak ada endpoint lain yang menulis `paid`. Ditegakkan test statis (§0.5).
- "webhook idempotent dan terverifikasi tanda tangannya" — urutannya **verifikasi → simpan → proses sekali**, dan idempotensinya dari `UNIQUE (gateway, order_id, transaction_status)`, bukan dari `if ($sudahDiproses)`. Pelanggaran unique **ditangkap sebagai "sudah diproses"**, dibalas `200`, bukan dilempar sebagai error — Midtrans yang menerima `500` akan mengirim lagi, selamanya.
- Baris `payment_webhooks` disimpan **termasuk yang tanda tangannya tidak valid** (ERD §5) — itu jejak audit saat pembayaran dipersoalkan. Tapi tanda tangan tidak valid **tidak** dilanjutkan ke job, dan balasannya bukan `200`.
- "Nominal yang diaktifkan diambil dari invoice milik sistem, bukan dari angka di payload." Payload hanya menentukan **status**, tidak pernah **jumlah** maupun **paket**.
- "invoice menyimpan snapshot, bukan join ke `plans`" — `InvoiceResource` membaca kolom `_snapshot`. `plan_id` ada hanya sebagai jejak, `ON DELETE SET NULL`, dan tidak pernah dirender.
- "status Verified tidak pernah diturunkan dari paket" — `SubscriptionActivationService` tidak boleh punya jalur apa pun ke `entity_verifications`. Test statis Phase 1 (`VerifiedNotPurchasableProbeTest`) sudah memindai penulis status verifikasi; **tambahkan file service baru ini ke cakupan pindaiannya**, kalau tidak pindaian itu akan terus hijau sambil melewatkan satu-satunya kode yang punya motif menulisnya.
- Rahasia: `MIDTRANS_SERVER_KEY` tidak pernah di repo, tidak pernah di seeder, tidak pernah di test, dan tidak pernah berprefiks `NEXT_PUBLIC_`. `MIDTRANS_CLIENT_KEY` **boleh** ke browser — itu yang membedakan keduanya, dan membalikkannya adalah kebocoran kunci server.

**Pasangan pembanding test** (daftar periksa `qa.md` baris "Webhook idempotent", "Status Midtrans", "Snapshot invoice")
- **Kirim notifikasi yang sama dua kali** → satu aktivasi, satu baris `payments`, satu baris `subscription_history`. Kirim sekali akan hijau walau idempotensinya tidak ada sama sekali. Varian ketiga yang wajib: dua request **bersamaan** (`DB` transaction paralel atau dua proses) → masih satu aktivasi. `if` di aplikasi akan lolos test berurutan dan gagal di sini.
- Tanda tangan **valid vs dirusak satu karakter** → diproses vs ditolak. Hanya menguji yang valid akan hijau walau verifier selalu `return true`. Varian ketiga: tanda tangan valid untuk **invoice lain** (ganti `order_id` saja) → ditolak.
- Tiga status Midtrans, tiga hasil berbeda: `settlement` → aktif; `capture` + `fraud_status = 'challenge'` → **tidak** aktif, menunggu; `expire` → `invoices.status = 'expired'`, tidak aktif. Menguji `settlement` saja akan hijau walau pemetaan statusnya `else { activate(); }`.
- Payload dengan `gross_amount` **lebih kecil** dari `invoices.amount` → langganan tetap diaktifkan dengan nominal invoice, dan selisihnya tercatat; atau ditolak. Pilih satu, lalu uji. Yang **tidak boleh**: aktivasi memakai angka payload.
- **Snapshot**: bayar, lalu ubah `price_monthly` paket lewat endpoint admin Tahap 3, lalu render ulang invoice lama → `amount` dan `plan_name_snapshot` **tidak berubah**. Invoice yang dirender lewat join akan ikut berubah **tanpa ada test yang merah**, jadi test ini satu-satunya yang menjaganya.
- **Halaman sukses tidak menulis `paid`**: buat invoice `pending`, buka halaman sukses, lalu assert `invoices.status` **masih** `pending`. Pembandingnya: kirim webhook → `paid`. Hanya menguji jalur webhook akan hijau walau halaman sukses juga menulis.
- Isolasi: akun A checkout untuk entitas milik **akun B** → 403. Pembandingnya entitasnya sendiri → 200. Satu akun saja akan hijau walau Policy-nya tidak pernah jalan.
- Anggota **tanpa** `entity.subscription.manage` vs owner, endpoint checkout yang sama → 403 vs 200.
- Webhook tanpa token sama sekali → tetap diproses (ia rute publik). Pembandingnya: `PublicRouteNoGuardTest` diperluas supaya rute ini **sengaja** terdaftar sebagai publik, bukan terlihat seperti kebocoran di audit berikutnya.

**`security` (wajib)**: serangan HTTP nyata, bukan baca kode. Forge tanda tangan, replay, ganti `order_id` ke invoice orang lain, kirim `gross_amount` 1 rupiah, kirim payload untuk invoice yang sudah `paid`, kirim 1000 webhook (rate limit), periksa pesan error tidak membocorkan `MIDTRANS_SERVER_KEY` maupun topologi DB (`?q='` membalas 500 berisi SQL mentah adalah bug yang **sudah terjadi** 2026-12-09 di endpoint lain).

### Hasil Tahap 4 (2026-12-09, `backend`)

**Berkas dibuat** — semuanya sesuai rencana di atas, plus empat yang tidak ada di daftar:
- 4a: migration `invoices` + `payments`; `app/Models/Invoice.php`, `Payment.php`; `app/Services/InvoiceService.php`, `MidtransSnapService.php`; `app/Http/Controllers/Api/SubscriptionCheckoutController.php`; `app/Http/Requests/Subscription/StoreCheckoutRequest.php`; `app/Http/Resources/InvoiceResource.php`; `app/Policies/SubscriptionPolicy.php`; `config/midtrans.php`.
- 4b: migration `payment_webhooks`; `app/Models/PaymentWebhook.php`; `app/Http/Controllers/Api/MidtransWebhookController.php`; `app/Services/MidtransSignatureVerifier.php`, `PaymentNotificationService.php`, `SubscriptionActivationService.php`; `app/Jobs/ProcessPaymentWebhook.php` (`app/Jobs/` direktori baru).
- **Tidak di rencana**: `database/factories/InvoiceFactory.php`, `PaymentFactory.php` (test butuh keadaan yang jalur checkout hasilkan, dan merakitnya per-test mengundang `gateway_order_id` yang tidak cocok dengan `invoices.number`), `tests/Feature/SubscriptionCheckoutTest.php`, `MidtransWebhookTest.php`, `PaymentStatusSingleWriterTest.php`.

**Berkas diubah**: `routes/api.php`, `database/seeders/PermissionSeeder.php`, `.env.example` (`MIDTRANS_MERCHANT_ID`), `app/Providers/AppServiceProvider.php` (lihat di bawah), `tests/Feature/PublicRouteNoGuardTest.php`, `tests/Feature/VerifiedNotPurchasableProbeTest.php`, `docs/api-contract.md`, `docs/erd.md`.

**`AppServiceProvider` berubah, dan itu bukan kelalaian rencana.** `Gate::define('subscribe', [SubscriptionPolicy::class, 'subscribe'])` wajib ada: penemuan policy otomatis Laravel memetakan model `Entity` ke `EntityPolicy`, yang tidak punya method `subscribe`, dan Gate yang tidak menemukan method-nya menolak **semuanya**. Tanpa baris itu checkout membalas 403 bagi owner yang sah — dan separuh test (yang menguji penolakan) tetap hijau, yang membuat kesalahan ini mahal. Efek sampingnya justru diinginkan: `EntityPolicy::before()` tidak ikut berjalan, jadi staf platform ber-`entities.manage` tidak bisa checkout atas nama entitas orang lain.

**Keputusan desain yang diambil `backend` sendiri** (tiga yang rencana serahkan, plus dua yang muncul saat menulis):

| # | Keputusan | Alasan |
|---|---|---|
| 1 | **Format nomor invoice `INV-{YYYYMM}-{10 char base32 ULID}`** | Bulan terbit langsung terbaca saat dukungan membaca keluhan, tapi **tidak berurutan**: nomor berurutan global membocorkan laju transaksi Flo City ke setiap pelanggan yang melihat invoicenya sendiri, dan butuh penghitung terkunci yang jadi titik serialisasi di jalur checkout. Keunikan **tidak** mengandalkan keacakan — `invoices.number UNIQUE` penegaknya, tabrakan ditangkap dan dicoba ulang 3×. Nomor ini sekaligus `order_id` Midtrans: satu nilai, bukan dua |
| 2 | **`gross_amount` < `invoice.amount` → DITOLAK (`failed`), tidak diaktifkan** | Dari dua opsi §0.5. `gross_amount` yang Midtrans kirim selalu sama dengan yang kita kirim saat membuat transaksi, jadi nilai lebih kecil berarti payload dipalsukan **atau** order dibuat di luar jalur checkout kita — keduanya berarti kita tidak tahu apa yang sebenarnya dibayar, dan itu bukan keadaan yang layak diaktifkan "dengan nominal invoice saja". Selisihnya dicatat di `AuditLog` (`rejected_reason`, `payload_amount`, `invoice_amount`). Yang tetap dijaga: nominal payload **tidak pernah** menggantikan `invoice.amount`; ia hanya jadi alasan berhenti |
| 3 | **`subscription_history.reason`: `renewal` kalau plan sama, `upgrade` kalau beda/baru** | Keterbatasan yang diakui eksplisit: pembayaran ke paket lebih MURAH juga tercatat `upgrade`, karena konteks pembayaran tidak bisa membedakan arah tanpa membandingkan harga — dan harga berubah sewaktu-waktu di tangan admin, jadi perbandingan itu tidak stabil. `downgrade` dicadangkan untuk `POST .../downgrade` Tahap 5, yang tahu maksud user karena user yang memintanya. Mencatat arah yang salah lebih buruk daripada satu kategori yang jujur |
| 4 | **`payments.status` memakai daftar nilai PERSIS sama dengan `invoices.status`**; `challenge` **bukan** nilai status | `capture` + `fraud_status = 'challenge'` ditulis `status = 'pending'` + `fraud_status = 'challenge'`. Satu fakta, satu kolom. Nilai status yang hanya ada di `payments` memaksa setiap pembaca memetakan dua daftar enum, dan pemetaan itu akan beda di pembaca ketiga |
| 5 | **Baris webhook bertanda tangan tidak valid disimpan dengan `gateway = 'midtrans_unverified'`**, bukan `'midtrans'` | Kunci idempotensi adalah `UNIQUE (gateway, order_id, transaction_status)`. Kalau notifikasi palsu disimpan dengan `gateway = 'midtrans'`, ia **menempati** kunci itu — dan notifikasi SAH yang menyusul untuk order + status yang sama gagal `INSERT`, ditafsirkan "sudah diproses", lalu dilewati. Hasilnya: pelanggan membayar, langganannya tidak pernah aktif, dan penyerang hanya perlu mengirim satu payload karangan lebih dulu. Jejak audit tetap utuh (ERD §5 mewajibkannya) tanpa memblokir jalur yang sah. Diuji: `forged notification arriving first does not block the genuine one` |

**Dua hal yang ditemukan saat menulis, keduanya mengubah kode:**

1. **`INSERT` yang gagal WAJIB punya savepoint di PostgreSQL.** Menangkap `QueryException` saja tidak cukup: satu statement yang gagal **membatalkan seluruh transaction**, dan setiap query sesudahnya membalas `25P02 current transaction is aborted`. Gejalanya persis yang invarian ini ada untuk mencegah — notifikasi kembar (perilaku NORMAL Midtrans) membalas **500**, dan Midtrans yang menerima 500 mengirim lagi selamanya. Terbukti lewat test sebelum diperbaiki; `INSERT`-nya sekarang dibungkus `DB::transaction()` di `MidtransWebhookController::store()`.
2. **Bentuk penolakan untuk payload tak dikenali: 422, dan barisnya TIDAK disimpan.** Payload tanpa `order_id`/`transaction_status` tidak punya kunci idempotensi dan tidak bisa dihubungkan ke pembayaran mana pun — menyimpannya berarti menyediakan tabel yang bisa diisi siapa saja dari internet. Ini juga status yang `PublicRouteNoGuardTest` assert (yang penting: **bukan** 401).

**Bentuk penolakan** (§0.4, dipakai konsisten): checkout ke entitas orang lain → **403** generik lewat `SubscriptionPolicy` (bukan 404 — konteks dashboard, sama seperti `EntityMediaController`); anggota tanpa izin → **403** yang **tidak pernah** menyebut `feature`; paket tidak aktif / periode salah → **422** dengan nama field; tanda tangan webhook tidak valid → **403**; notifikasi kembar → **200**; payload tak dikenali → **422**.

**Perubahan bentuk response API**: dua endpoint **baru** (`POST /api/entities/{ulid}/checkout`, `POST /api/webhooks/midtrans`). Nol field diubah atau dihapus di endpoint yang sudah ada, jadi **tidak breaking** bagi web yang sudah ter-deploy. Rinciannya di `docs/api-contract.md` §6 + §8.

**Hasil verifikasi**
- `composer test` penuh: **202 lulus (682 assertions)**, nol gagal. Baseline 160 → 202 (+42: 8 checkout, 29 webhook, 3 statis, 1 `PublicRouteNoGuardTest`, 1 `VerifiedNotPurchasableProbeTest`). **Nol regresi.**
- `./vendor/bin/pint`: 5 berkas diperbaiki, lalu `--test` **PASS 243 berkas**.
- `migrate --step` → `migrate:rollback --step=3` → `migrate --step`: ketiganya exit 0. `migrate:fresh --seed --force` 2× berturut: exit 0 keduanya.
- Diverifikasi dari `psql`: `entity.subscription.manage` terpasang **hanya** ke role `owner` (scope entity), `payments.view` **hanya** ke `super_admin`. `payments.manage` tetap **nol baris** (ERD §14 poin 7).
- `route:list`: `POST api/webhooks/midtrans` dan `POST api/entities/{ulid}/checkout` terdaftar; webhook di luar seluruh grup `auth:api`.
- Pindaian rahasia: nol `MIDTRANS_SERVER_KEY` di repo/seeder/test. Satu-satunya kunci di test adalah literal berlabel `SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA`.

**Tujuh sabotase dijalankan** (suite penuh setelah masing-masing):

| Sabotase | Test yang merah |
|---|---|
| `MidtransSignatureVerifier::verify()` → `return true` | **7** |
| Unique violation dibiarkan melempar (penanganan 23505 dihapus) | 1 — `duplicate notification produces one activation…` |
| Guard "invoice sudah final" di `PaymentNotificationService` dikosongkan | 1 — `capture then settlement for same order activates only once` |
| `SubscriptionPolicy::subscribe()` → `return true` | 3 |
| `mapStatus()` `default => null` → `default => 'paid'` (`else` diam-diam) | 1 — `unknown transaction status changes nothing` |
| Pemeriksaan `gross_amount` < invoice dihapus | 1 — `gross amount smaller than invoice is rejected and logged` |
| Guard `processed_at` di `ProcessPaymentWebhook` dikosongkan | **NOL — TEMUAN** (lihat di bawah) |

> **TEMUAN: guard `processed_at` di `ProcessPaymentWebhook` bisa dihapus total dan 201 test tetap hijau.** Penyebabnya lapis kedua di `PaymentNotificationService` ("invoice sudah final tidak ditulis ulang") menyerap akibatnya — jadi hasil akhirnya benar sementara guard pertamanya bisa hilang tanpa ada yang tahu. Dua lapis itu memang disengaja dan keduanya perlu: baris webhook bisa ber-`processed_at` NULL justru ketika transaction sebelumnya gagal di tengah (di situ lapis kedua bekerja), dan invoice bisa **belum** final ketika notifikasi `pending` di-retry (di situ lapis pertama bekerja — dan itu kasus yang tidak satu pun test lama sentuh). Ditutup dengan `test_job_skips_already_processed_rows_without_calling_the_service`, yang mengikat lapis pertama lewat **perilakunya** (service tidak dipanggil, dibuktikan `shouldNotReceive('handle')` pada notifikasi `pending`) dan bukan lewat akibat yang lapis kedua juga hasilkan. Sabotase diulang sesudahnya: sekarang **merah**.

**DUA TEMUAN LINGKUNGAN — ditemukan selama Tahap 4, DIPERBAIKI sesudah audit `qa` kedua, bukan diserahkan ke `devops`:**

Catatan sejarah: draf laporan ini awalnya menulis kedua temuan di bawah sebagai "tidak diperbaiki, keputusan `devops`". Itu keliru — bug ini membuat `composer test`/`php artisan test` **biasa** (bukan hanya di dalam `setUp()` satu test) tidak bisa dipercaya oleh siapa pun di tim, jadi ditutup di sini sebelum lanjut ke `security`.

1. **`force="true"` di `<env>` phpunit.xml TIDAK CUKUP — `$_SERVER` tetap bocor dari container.** `QUEUE_CONNECTION=database`, `DB_DATABASE=flocity`, `MAIL_MAILER=smtp`, `APP_ENV=local` dari `docker-compose.yml`/`api/.env` mengisi `$_SERVER` SEBELUM PHPUnit start, dan `Illuminate\Support\Env`/`env()` Laravel membaca `$_SERVER` dengan presedensi di atas `$_ENV`/`putenv()` — yang satu-satunya disentuh `force="true"`. Akibat nyata, dibuktikan `qa`: `composer test` via container diam-diam jalan dengan `queue.default=database` (job dispatch tidak pernah jalan), `DB_DATABASE=flocity` (RefreshDatabase menghapus **data dev**), dan mengirim mail lewat SMTP sungguhan (gagal karena rate limit Mailtrap, bukan karena bug kode).
   **Diperbaiki**: `phpunit.xml` sekarang `bootstrap="tests/bootstrap-testing-env.php"` (file baru) yang menimpa `$_SERVER`/`$_ENV`/`putenv()` eksplisit untuk ke-17 variabel SEBELUM `vendor/autoload.php` di-require. Daftar di file itu WAJIB sinkron persis dengan `<env>` di `phpunit.xml`.
2. **`DB_HOST=127.0.0.1` di `phpunit.xml` salah untuk jalan di dalam container.** Ini KEDUA — ditemukan sewaktu memperbaiki #1: di dalam container `api`, tidak ada apa pun yang mendengarkan di `127.0.0.1:5432` (itu port yang di-expose ke HOST); nama service compose-nya `postgres`. Bug ini sebelumnya tersembunyi karena kebocoran `$_SERVER['DB_HOST']=postgres` dari container (via leak #1) kebetulan menutupinya — begitu #1 ditutup, koneksi langsung gagal `Connection refused` sampai `DB_HOST` dikoreksi jadi `postgres` di kedua file.

**Verifikasi sesudah kedua perbaikan**, independen oleh `qa` (10× run) dan ulang singkat sesudah perbaikan `security` (T-1/T-2 di bawah): `composer test` **polos** (tanpa workaround apa pun) → env benar (`flocity_testing`, host `postgres`, mail `array`, queue `sync`), DB dev (`flocity`) tetap `migrations=34`/`plans=0` sebelum & sesudah seluruh sesi, `pint --test` PASS. File yang diubah: `api/phpunit.xml`, `api/tests/bootstrap-testing-env.php` (baru).

**Apa yang BELUM diuji, dan kenapa**
- **Race dua request webhook yang benar-benar paralel.** PHPUnit + `RefreshDatabase` berjalan satu proses, satu koneksi, dalam satu transaction — ia tidak bisa menjalankan dua request bersamaan. Yang diuji sebagai gantinya: (a) request kedua untuk notifikasi yang sama tidak melempar 500 dan tidak menulis apa pun lagi, (b) `UNIQUE (gateway, order_id, transaction_status)` benar-benar menolak `INSERT` kedua, dibuktikan lewat `INSERT` langsung yang melewati controller sepenuhnya. Yang hanya bisa dibuktikan dua proses nyata diserahkan ke `security` dengan dua klien HTTP paralel.
- **Midtrans sungguhan tidak pernah dipanggil.** `MidtransSnapService` di-mock di seluruh test; tidak ada probe ber-kredensial sandbox (pola `R2RealUploadProbeTest`) untuk Snap. Artinya bentuk parameter `custom_expiry`/`enabled_payments` dan bentuk response Snap **belum** diverifikasi terhadap API nyata — itu pekerjaan `security`/`devops` di staging, dan ia butuh host publik ber-TLS yang masih terbuka di sisa Phase 1.
- **`Transaction::status()` sebagai korroborasi opsional di dalam job (§0.6) belum dipasang.** Job hanya membaca payload yang tanda tangannya sudah terverifikasi. Tidak ada invarian yang dilanggar (tanda tangan adalah gerbangnya), tapi §0.6 menyebutnya sebagai kemungkinan dan ia belum ada.
- **Rate limit webhook belum diuji dengan 1000 request.** `throttle:60,1` terpasang dan terlihat di `route:list`; angkanya belum dibuktikan lewat banjir request. Masuk daftar `security`.
- **Endpoint pembacaan invoice belum ada** (`GET /api/entities/{ulid}/invoices`, `GET /api/invoices/{ulid}`) — itu Tahap 7. Konsekuensinya untuk invarian "halaman sukses tidak menulis `paid`": sisi API-nya dibuktikan secara statis (satu-penulis) dan lewat `test_invoice_stays_pending_without_a_webhook`, bukan lewat GET invoice sungguhan, karena rutenya memang belum dirancang.
- `qa` dan `security` **belum jalan**. Keduanya wajib untuk tahap ini.

### Audit keamanan Tahap 4 (2026-12-09, `security`)

Serangan HTTP nyata terhadap container dev (`localhost:8000`), bukan baca kode: dua akun terdaftar lewat `/api/auth/register`, satu entitas masing-masing, satu akun ketiga diundang jadi `operator`, dan **Midtrans sandbox sungguhan** dipanggil (Snap menerbitkan token nyata; `MidtransSnapService` tidak di-mock di jalur ini). Tanda tangan notifikasi dihitung dengan `MIDTRANS_SERVER_KEY` dari container — artinya setiap serangan "tanda tangan valid" di bawah memang valid, bukan diloloskan test double.

**Lima temuan, semuanya diperbaiki. Masing-masing punya test yang merah sebelum perbaikan dan hijau sesudahnya, dan merahnya dibuktikan — bukan diklaim.**

| # | Temuan | Tingkat | Skenario | Perbaikan | Test |
|---|---|---|---|---|---|
| 1 | **Field notifikasi bertipe array → 500 + stack trace** | **kritis** | `POST /api/webhooks/midtrans` dengan `{"order_id":["x"], …}`. `(string) $payload['order_id']` di controller melempar `ErrorException: Array to string conversion`; dengan `APP_DEBUG=true` balasannya berisi path absolut aplikasi, daftar middleware lengkap, dan versi framework. Lima field rentan: `order_id`, `status_code`, `gross_amount`, `transaction_status`, `signature_key` | `MidtransWebhookController::scalar()` — field yang ADA tapi bukan skalar → **422 "Notifikasi tidak dikenali."**, baris **tidak** disimpan. Pola yang sama dengan payload tanpa `order_id` | `MidtransWebhookHostileInputTest::test_array_valued_fields_are_rejected_as_unrecognizable_not_500`, `…test_nested_object_payload_is_rejected_without_500` |
| 2 | **Dua aktivasi untuk satu pembayaran (race nyata)** | **kritis** | `capture` lalu `settlement` untuk satu order adalah dua baris `payment_webhooks` yang **sah** — kunci `UNIQUE (gateway, order_id, transaction_status)` berbeda, jadi dua job ter-dispatch. Guard "invoice sudah final" dibaca `SELECT` **tanpa lock**: dua worker queue yang memprosesnya bersamaan sama-sama melihat `pending`, sama-sama lolos. **Dibuktikan dengan dua proses PHP nyata di container, disinkronkan file barrier: `subscription_history` naik DUA baris untuk satu invoice** (8→10 sebelum perbaikan, 8→9 sesudah) | `PaymentNotificationService::commit()` membuka dengan `Invoice::whereKey(…)->lockForUpdate()->first()` lalu **membaca ulang statusnya di dalam lock**. Guard di `handle()` diturunkan statusnya jadi jalur cepat, dan docblock-nya mengatakan itu. Baris `payments` juga dibaca ulang di dalam lock (dua `Payment::create()` untuk satu `gateway_order_id`) | `…test_two_distinct_notifications_for_one_invoice_activate_only_once` + `…test_invoice_row_is_locked_before_its_status_is_decided` (yang kedua mengikat lock lewat query `for update` yang benar-benar dijalankan — lihat catatan sabotase di bawah) |
| 3 | **Checkout tanpa rate limit** | penting | Owner yang sah mengirim 25 `POST /checkout` berurutan → **25× 201**, 25 invoice `pending` permanen, dan **25 transaksi Snap nyata di Midtrans**. Satu akun yang sah jadi penguat beban ke gateway pembayaran kita sendiri, dan `invoices` bisa dipenuhi satu orang (PRD §11.2 mewajibkan rate limiting) | `throttle:10,1` pada rute checkout. Diverifikasi ulang lewat HTTP: 15 request → 9× 201, 6× 429 | `SubscriptionCheckoutAbuseTest::test_checkout_is_rate_limited_per_account` (pembandingnya: request pertama tetap 201) |
| 4 | **Checkout paket bernominal 0 → 500 + invoice sampah** | penting | Checkout paket Free (harga 0) membalas **500** berisi pesan mentah SDK Midtrans (`transaction_details.gross_amount must be greater than or equal to 0.01`) plus stack trace `vendor/midtrans/…`, dan **meninggalkan invoice `pending` bernominal 0** yang tidak akan pernah bisa dibayar. Keadaan yang sama bisa dibuat admin tanpa melanggar apa pun: `price_yearly` nullable, jadi paket berbayar bisa belum punya harga tahunan dan `InvoiceService` menerjemahkan NULL jadi `0` | Validasi `after()` di `StoreCheckoutRequest`: nominal periode yang diminta ≤ 0 → **422** dengan nama field. Ditolak lewat **nominal**, bukan nama/slug paket (CLAUDE.md "tidak ada nama paket di dalam kode") | `…test_zero_amount_plan_cannot_be_checked_out_and_leaves_no_invoice`, `…test_period_without_a_price_is_rejected`, keduanya dengan pembanding paket berbayar → 201 |
| 5 | **`payment_webhooks` bisa diisi payload megabyte oleh siapa pun** | penting | Baris bertanda tangan **tidak valid** disimpan dengan sengaja (jejak audit, ERD §5) — dan rutenya publik. Satu request 2 MB tersimpan utuh ke `jsonb`; 60 per menit per IP adalah ~120 MB/menit dari satu host, lebih dari satu host tidak dibatasi apa pun. Jejak audit yang bisa diisi orang lain sampai disk penuh bukan jejak audit | Batas **64 KB** pada body webhook (notifikasi Midtrans sungguhan ~1 KB) → 422 sebelum apa pun disimpan | `…test_oversized_payload_is_rejected_and_not_stored` |

**DUA PINDAIAN STATIS TERNYATA BISA DISABOTASE TANPA MEMERAHKAN SATU TEST PUN — itu temuan, dan keduanya ditutup.**

Satu baris disuntik ke `SubscriptionPolicy::subscribe()`:

```php
\App\Models\Invoice::where('entity_id', $entity->id)->update(['status' => 'paid']);
\App\Models\EntityVerification::where('entity_id', $entity->id)->update(['status' => 'verified']);
```

Itu adalah **penulis status `paid` di luar `PaymentNotificationService`** dan **penulis `verified` sebagai efek samping otorisasi pembayaran** sekaligus — dua invarian CLAUDE.md dilanggar dalam dua baris. Seluruh **202 test tetap hijau**: `PaymentStatusSingleWriterTest` hanya mengenali bentuk `$invoice->update(…)`/`Invoice::create(…)`, dan `VerifiedNotPurchasableProbeTest` hanya mengenali `$verification->…`/`EntityVerification::create(…)`. Bentuk `Model::where(…)->update(…)` — yang paling ringkas, dan karena itu paling mungkin ditulis — lolos keduanya.

Ditutup dengan: pola `Model::where(…)->update(…)` ditambahkan ke kedua pemindai; pemindai verifikasi dipecah jadi method `lineWritesVerificationRow()` supaya ia punya pembanding sendiri (`test_the_verification_detector_actually_flags_a_writer`, pola yang sudah ada di pemindai pembayaran tapi belum di pemindai verifikasi); dan kedua sabotase **diulang sesudahnya — sekarang keduanya merah**.

**Catatan sabotase kedua, dan kenapa ia menghasilkan test tambahan:** `test_two_distinct_notifications_for_one_invoice_activate_only_once` hijau **juga tanpa** `lockForUpdate()`. Sebabnya struktural: dalam satu proses, pemanggilan kedua membaca invoice yang sudah `paid` dan berhenti di guard tanpa-lock, jadi akibat yang test itu assert tidak pernah muncul. Jadi lock diikat lewat **perilakunya**, bukan akibatnya — `test_invoice_row_is_locked_before_its_status_is_decided` memeriksa query yang benar-benar dijalankan berisi `select … for update` atas `invoices`, dan sabotase `lockForUpdate()` memerahkan tepat test itu.

**Serangan yang dicoba dan ternyata AMAN** (tidak perlu diaudit ulang):

| Serangan | Hasil |
|---|---|
| `signature_key` ngawur / kosong / hilang / bertipe bool | 403, baris disimpan sebagai `midtrans_unverified`, job **tidak** dispatch |
| Tanda tangan valid untuk invoice A, `order_id` ditukar ke invoice B | 403 — hash mengikat `order_id`, jadi penukaran merusaknya |
| `hash_equals()` dipakai, bukan `===` | terbaca di `MidtransSignatureVerifier:50`; server key kosong → `return false` (menolak semua, bukan menerima semua) |
| Replay notifikasi identik 3× | 200, 200, 200 — satu baris `payment_webhooks`, satu aktivasi, satu baris `payments`, satu `subscription_history` |
| 6 request identik **bersamaan** (`&` paralel) | 6× 200, **satu** baris webhook, satu job — idempotensi dari constraint DB, bukan dari `if` |
| `gross_amount: "1.00"` dengan tanda tangan **valid** untuk nominal itu | invoice → `failed`, **tidak** diaktifkan, `AuditLog` mencatat `payload_amount` vs `invoice_amount` |
| `gross_amount: "999999.00"` (lebih besar) dengan tanda tangan valid | diaktifkan dengan **nominal invoice** (`payments.amount = 20000`, bukan 999999) — payload tidak pernah menentukan jumlah |
| `entity_id`, `plan_id`, `amount`, `period_end` diselipkan ke payload webhook | diabaikan seluruhnya — langganan aktif memakai `plan_id` dan periode dari invoice milik sistem |
| Payload untuk invoice yang sudah `paid` (`refund`, lalu `settlement` dengan `status_code` berbeda) | invoice tetap `paid`, `subscription_history` tidak bertambah, `ends_at` tidak bergeser |
| `order_id` = `INV' OR 1=1--` dengan tanda tangan valid | 200, diproses sebagai order tak dikenal, nol baris tersentuh — query ber-binding, bukan string |
| `order_id` tak dikenal dengan tanda tangan valid | 200, dicatat warning, nol tulis |
| 120 webhook berturut (banjir) | 54× 403 lalu **66× 429** — `throttle:60,1` berlaku |
| `X-Forwarded-For` dipalsukan untuk melewati throttle | tidak berpengaruh (tidak ada trusted proxy yang mempercayainya di dev) |
| Mass assignment checkout: `amount`, `plan_name_snapshot`, `status`, `period_end`, `plan_id`, `number`, `entity_id`, `user_id`, `paid_at` di body | semuanya diabaikan — invoice terbit `Premium/100000/pending`, nomor dari `InvoiceService` |
| Isolasi: akun A checkout untuk entitas akun B | **403**; pembandingnya entitas sendiri → **201**; anonim → **401** |
| Operator **tertunda** (undangan belum diterima) checkout | 403 |
| Operator **diterima** tanpa `entity.subscription.manage` | 403; sesudah owner `grant` izin itu → **201**. Tiga keadaan, tiga hasil |
| Kebocoran data pribadi di response checkout | `InvoiceResource` hanya kolom invoice; nol `raw_response`, nol `payment_webhooks`, nol email pemilik, nol PK auto-increment |
| Rahasia di repo | `git grep` atas `Mid-server`/`Mid-client-`/`MIDTRANS_SERVER_KEY=<nilai>` di berkas ter-track: **nol**. `api/.env` ter-ignore. Nol penyebutan `midtrans` di seluruh `web/`, jadi nol kemungkinan `NEXT_PUBLIC_*` bocor. Satu-satunya kunci di test adalah literal berlabel `SB-Mid-server-KUNCI-UJI-BUKAN-RAHASIA` |
| Pesan error membocorkan `MIDTRANS_SERVER_KEY` | tidak — tidak satu pun balasan 403/422/500 memuat kunci atau header `Authorization: Basic` ke Midtrans |
| Topologi DB di pesan error (pola `?q='` 2026-12-09) | tidak ada SQL mentah di balasan mana pun. Yang ada adalah temuan #1 (`Array to string conversion` + path aplikasi), sudah ditutup |
| CORS memantulkan origin penyerang | tidak — `Access-Control-Allow-Origin: http://localhost:3000` walau `Origin: https://penyerang.test` |
| Rute webhook terdaftar publik secara sengaja | ya — `PublicRouteNoGuardTest::test_midtrans_webhook_is_reachable_without_token`, meng-assert **bukan 401** |
| Verified tidak bisa dibeli | pembayaran nyata sampai aktif: `entity_verifications` tidak tersentuh. `SubscriptionActivationService` **ikut dipindai** (`test_subscription_activation_service_is_actually_scanned_and_clean`), dan sabotase menyuntik penulisan verifikasi ke file itu **memerahkannya** |

**Yang TIDAK bisa diverifikasi tanpa staging/production:**
- **`APP_DEBUG=true` di `api/.env` dev adalah yang membuat temuan #1 berbahaya.** Dengan `APP_DEBUG=false` (nilai di `.env.example`) balasan 500 jadi `{"message":"Server Error"}` — diverifikasi dengan mematikan debug lalu menyalakannya kembali. Perbaikan #1 tetap diperlukan: 500 pada input yang penyerang kendalikan adalah bug walau pesannya ditutup, dan production yang satu kali ter-deploy dengan debug menyala membocorkan seluruhnya. **Yang belum bisa dibuktikan: `APP_DEBUG=false` benar-benar berlaku di production.** Itu pekerjaan `devops`.
- **Rate limit per-IP, bukan per-akun.** `throttle:10,1` memakai pengenal bawaan Laravel (user terautentikasi → id user). Di belakang nginx tanpa `TrustProxies` yang benar, seluruh trafik bisa terlihat datang dari satu IP untuk rute anonim seperti webhook — artinya satu limit 60/menit dibagi semua pemanggil, termasuk Midtrans. Belum bisa diuji tanpa nginx production. **Masuk daftar `devops`.**
- **Notifikasi Midtrans sungguhan belum pernah masuk.** Snap token diterbitkan API sandbox nyata, tapi webhook selalu dikirim `curl` dengan tanda tangan yang kita hitung sendiri. Bentuk payload sungguhnya (termasuk field yang belum kita baca) hanya terbukti di staging ber-TLS.
- **1000 webhook** tidak dijalankan utuh: 120 sudah cukup membuktikan 429 muncul, dan sisanya hanya mengisi `payment_webhooks` dev dengan sampah. Angka limitnya (`60,1`) terbukti berlaku.

**Yang sengaja TIDAK diperbaiki:**
- **`payment_webhooks` tumbuh tanpa batas dari payload tak sah.** 64 KB per baris × 60/menit masih ~86 MB/hari per IP. Perbaikan sesungguhnya adalah retensi (hapus baris `midtrans_unverified` lebih dari N hari lewat scheduler) + alarm, dan keduanya adalah pekerjaan Tahap 6/`devops`, bukan tambalan di controller. Dicatat di sini supaya tidak hilang.
- **`subscription_history.reason` selalu `upgrade` untuk pembayaran paket berbeda**, termasuk ke paket lebih murah. Keputusan `backend` #3, alasannya masih berlaku, bukan temuan keamanan.
- **Dua temuan lingkungan DITUTUP, bukan diserahkan ke `devops`** — lihat perbaikan di atas ("DUA TEMUAN LINGKUNGAN"). Catatan ini dikoreksi sesudah draf pertama laporan ini salah menandainya "tidak diperbaiki".

**Angka akhir**
- `composer test`: **211 lulus (724 assertions)**, nol gagal. Baseline 202 → 211 (+9: 5 `MidtransWebhookHostileInputTest`, 3 `SubscriptionCheckoutAbuseTest`, 1 pembanding pemindai verifikasi). **Nol regresi.**
- `./vendor/bin/pint`: 2 berkas diperbaiki, lalu `--test` **PASS 246 berkas**.
- Lima sabotase dijalankan sesudah perbaikan, masing-masing memerahkan tepat test yang dimaksud: `scalar()` (2 merah), batas ukuran (1), `lockForUpdate()` (1), pemindai pembayaran (1), pemindai verifikasi (1).

**Invarian baru yang diusulkan untuk `CLAUDE.md`** — tidak diedit sendiri, diajukan ke tech-lead:

> **Invarian: status pembayaran diputuskan di atas baris yang di-lock.** Gateway mengirim lebih dari satu notifikasi sah untuk satu order (`capture` lalu `settlement`), dan kunci idempotensinya berbeda — jadi dua worker bisa memprosesnya bersamaan. `SELECT … FOR UPDATE` atas invoice, lalu status dibaca **ulang** di dalam lock. Guard yang membaca tanpa lock adalah guard yang dua proses lewati bersama.
>
> Ujilah dengan dua **proses** nyata, bukan dua panggilan berurutan: test satu proses hijau walau lock-nya tidak ada, karena pemanggilan kedua membaca keadaan yang sudah final. Ikat lock lewat query yang dijalankan.

> **Invarian: payload dari internet diperlakukan sebagai bertipe apa pun.** `(string) $payload['x']` pada array melempar, dan 500 pada input yang penyerang kendalikan membocorkan isi perut aplikasi saat `APP_DEBUG` menyala. Field yang ada tapi bukan skalar ditolak sebagai payload tak dikenali, bukan di-cast.

> **Invarian: pemindai statis punya pembanding, dan pembandingnya memakai bentuk teringkas.** `Model::where(…)->update(['status' => …])` lolos dari pemindai yang hanya mengenali `$model->update(…)`, dan itu bentuk yang paling mungkin ditulis. Setiap pemindai satu-penulis wajib punya test yang membuktikan ia **menandai** penulis, termasuk bentuk tanpa variabel model.

---

## Tahap 5 — Upgrade & downgrade

**Status: selesai (backend), 2026-12-09.**

`backend` → `qa` → `security` → `frontend` → `qa`

**Berkas dibuat**
- `api/app/Services/SubscriptionChangeService.php` — satu-satunya penulis perubahan paket di luar aktivasi pembayaran. Dua method: `scheduleDowngrade()`, `cancelScheduledDowngrade()`. `cancelScheduledDowngrade()` idempotent lewat NO-OP (bukan assert-ada) — alasannya di docblock method itu
- `api/app/Http/Controllers/Api/SubscriptionController.php` — `GET /api/entities/{ulid}/subscription`, `POST .../downgrade`, `DELETE .../downgrade`. Gate `SubscriptionPolicy::subscribe()` dipakai untuk LIHAT dan KELOLA sekaligus (didokumentasikan di docblock controller sebagai keputusan, bukan penyimpangan diam-diam)
- `api/app/Http/Resources/SubscriptionResource.php`
- `api/app/Http/Requests/Subscription/StoreDowngradeRequest.php`

**Berkas diubah**
- `api/app/Http/Resources/EntityPublicResource.php` — field baru `gallery` (penambahan field, aman bagi web yang sudah ter-deploy), dibatasi `FeatureResolver::limit($entity, 'gallery_max_photos')`, diurutkan `sort_order` lalu `id` dari koleksi `entityMedia` yang SUDAH di-load (`->take()` di collection, bukan query exclude, bukan DELETE)
- `api/app/Http/Controllers/Api/DirectoryController.php` — eager-load `entityMedia.mediaFile` ditambahkan ke `index()` dan `show()` supaya `gallery` tidak N+1
- `api/app/Services/SubscriptionActivationService.php` — diverifikasi (bukan diubah ulang): `scheduled_plan_id => null` sudah ada di `activate()` sejak Tahap 4, dibuktikan merah lewat sabotase (lihat di bawah) dan test baru `test_upgrade_after_scheduled_downgrade_clears_the_schedule`
- `api/routes/api.php` — tiga route baru di grup `auth:api` prefix `entities/{ulid}`
- `api/tests/Feature/VerifiedNotPurchasableProbeTest.php` — test statis baru untuk `SubscriptionChangeService`
- `api/tests/Feature/PaymentStatusSingleWriterTest.php` — `test_only_one_writer_of_subscription_rows_in_payment_context` diperluas: `SubscriptionChangeService` ditambahkan ke daftar penulis yang diizinkan (konteks DI LUAR pembayaran, berbeda dari `SubscriptionActivationService` yang konteksnya pembayaran — dua class, dua konteks, bukan dua pembaca satu aturan)
- `ExpireSubscriptions` (Tahap 6): **TIDAK dikerjakan di tahap ini**, sesuai instruksi — menerapkan `scheduled_plan_id` saat grace habis tetap pekerjaan Tahap 6

**Aturan yang sudah diputuskan user 2026-12-09 — tidak ada lagi yang menunggu**

| Aksi | Aturan | Poin |
|---|---|---|
| **Upgrade** | harga **penuh** paket baru, **tanpa proration**. `started_at = now()`, `ends_at` dihitung ulang dari tanggal bayar. Sisa periode paket lama hangus | 3 |
| **Downgrade** | berlaku **akhir periode**. `plan_id` tidak disentuh; yang ditulis `scheduled_plan_id`. Paket lama jalan sampai `ends_at` + grace, lalu scheduler menukarnya | 1 |

Tiga konsekuensi yang mudah salah:

- **Downgrade bukan pembayaran.** Tidak ada invoice, tidak ada Snap, tidak ada `payments`. `POST .../downgrade` hanya menulis `scheduled_plan_id` + satu baris `subscription_history` ber-`reason = 'downgrade'`. Downgrade yang menerbitkan invoice Rp0 akan mengotori riwayat tagihan dengan baris yang tak pernah dibayar siapa pun.
- **Downgrade bisa dibatalkan selama belum berlaku.** `DELETE .../downgrade` → `scheduled_plan_id = NULL`. Tanpa jalan mundur, user yang salah klik harus menunggu paketnya turun lalu membayar lagi — dan ia akan menghubungi dukungan, bukan menunggu.
- **Downgrade lalu upgrade** sebelum periode habis: upgrade membayar penuh dan memulai periode baru, jadi `scheduled_plan_id` yang lama **wajib dibersihkan**. Kalau tidak, pelanggan yang baru saja membayar paket lebih tinggi akan turun ke paket terjadwal lama saat periode berakhir — ia membayar, lalu kehilangan. Ini jalur yang tidak akan ditemukan siapa pun secara manual; hanya test pasangan yang menangkapnya.

**Invarian yang mengikat — ini tahap yang paling mudah salah**
- "downgrade menyembunyikan, tidak menghapus" (PRD §2.2 aturan 9, §7.4 poin 5). Batas ditegakkan **saat tambah DAN saat tampil**. Tidak ada jalur mana pun yang menjalankan `DELETE` sebagai akibat downgrade — termasuk tidak ada `Storage::disk('r2')->delete()`. Foto ke-31 pada entitas yang turun ke paket ber-batas 10 tetap ada di `entity_media`, tetap ada di R2, tidak tampil di profil publik, dan **kembali muncul saat upgrade**.
- Urutan tampil wajib deterministik (`sort_order`, lalu `id`) — kalau tidak, "10 foto pertama" berubah tiap request dan user melihat galerinya mengacak sendiri.
- Upgrade **tidak** mengubah status verifikasi.
- Upgrade memulai periode baru dari tanggal bayar dan sisa periode lama hangus (keputusan user poin 3). Itu **disengaja**, bukan bug — tapi ia wajib dikatakan ke user **sebelum** ia membayar, di halaman checkout Tahap 8, bukan ditemukan sesudahnya. Kalimatnya masuk release notes.
- Downgrade menulis `scheduled_plan_id`, **tidak pernah** `plan_id`. Satu-satunya penulis `plan_id` adalah `SubscriptionActivationService` (pembayaran) dan `ExpireSubscriptions` (scheduler). Downgrade yang langsung menurunkan `plan_id` mencabut fitur yang sudah dibayar — persis yang keputusan "akhir periode" ada untuk mencegah.

**Pasangan pembanding test** (daftar periksa `qa.md` baris "Downgrade")
- **Jumlah baris di database vs jumlah yang tampil di halaman publik** sesudah downgrade: 31 baris di `entity_media`, 10 di response publik. Assert halaman saja akan lolos walau datanya sudah terhapus — ini pasangan yang `CLAUDE.md` tuliskan sendiri.
- Downgrade **lalu upgrade kembali** → 31 foto tampil lagi. Tanpa test ini, "menyembunyikan" dan "menghapus" terlihat identik dari luar selama belum ada yang upgrade.
- Objek R2 masih ada sesudah downgrade (`Storage::disk('r2')->exists()`), bukan hanya baris DB-nya.
- Tambah foto ke-11 saat paket ber-batas 10 → 403 + `feature`. Pasangannya: foto ke-10 → 201.
- Entitas Free **vs** entitas berlangganan, keduanya punya 31 foto di DB → dua jumlah berbeda di profil publik.
- **Downgrade tidak langsung berlaku** (keputusan user poin 1): `POST .../downgrade` ke paket ber-batas 10, lalu **segera** panggil `GET /api/entities/{ulid}` → `gallery_limit` **masih 30**, dan `scheduled_plan` terisi. Pembandingnya: majukan waktu melewati `ends_at` + grace, jalankan scheduler → `gallery_limit` jadi 10. Test yang hanya meng-assert keadaan sesudah scheduler akan hijau walau downgrade menurunkan paket seketika — dan itu mencabut fitur yang sudah dibayar.
- **Batalkan downgrade**: `POST` lalu `DELETE .../downgrade`, majukan waktu, jalankan scheduler → paket **tidak** turun. Tanpa pasangan ini, `DELETE` bisa membalas 200 tanpa menghapus apa pun.
- **Downgrade lalu upgrade**: jadwalkan downgrade, lalu bayar upgrade, lalu majukan waktu melewati `ends_at` baru → paket **tetap** paket yang baru dibayar, bukan paket terjadwal lama. Ini jalur "pelanggan membayar lalu kehilangan"; tanpa test ini ia akan mendarat di production dan ditemukan oleh pelanggan, bukan oleh kita.
- **Upgrade tanpa proration** (poin 3): langganan dengan 20 hari sisa, bayar paket lain → `ends_at` baru dihitung dari **tanggal bayar**, bukan dari `ends_at` lama + periode. Assert `ends_at` berubah saja akan hijau di kedua rumus; yang membedakan keduanya adalah assert selisih `ends_at - now()` sama dengan satu periode penuh.

**Hasil verifikasi (2026-12-09, dijalankan dari `api/` lewat `docker compose exec`)**

- Tidak ada migration baru di tahap ini (skema `scheduled_plan_id` sudah final sejak Tahap 2) — `migrate`/`migrate:rollback` **tidak dijalankan**, sesuai instruksi.
- `composer test`: **224 passed** (801 assertions), naik dari baseline 211 — 13 test baru (`SubscriptionChangeTest` 8, `PublicGalleryLimitTest` 4, `VerifiedNotPurchasableProbeTest` +1) ditambah 1 test lama diperluas (`PaymentStatusSingleWriterTest`). Exit 0. **Baseline tidak turun.**
- `./vendor/bin/pint`: awalnya memperbaiki 2 isu gaya (`fully_qualified_strict_types` di dua test baru yang memakai FQCN inline) — dijalankan ulang, `PASS`, 252 file, nol perubahan.
- Sabotase, semua terbukti memerahkan test yang tepat, lalu dikembalikan:
  - Hapus `->take($limit)` dari `EntityPublicResource::gallery` → merah: `test_rows_in_database_outnumber_rows_shown_on_public_profile_after_downgrade` (31 vs 10 gagal), `test_free_entity_and_subscribed_entity_show_different_counts_with_same_db_rows`, `test_downgrade_then_upgrade_restores_full_gallery_on_public_profile`.
  - Hapus `scheduled_plan_id => null` dari `SubscriptionActivationService::activate()` → merah: `test_upgrade_after_scheduled_downgrade_clears_the_schedule` ("Failed asserting that 8 is null").
  - Ganti `scheduleDowngrade()` agar menulis `plan_id` langsung (bukan `scheduled_plan_id`) → merah: 5 test sekaligus, termasuk `test_upgrade_after_scheduled_downgrade_clears_the_schedule` dan `test_downgrade_then_upgrade_restores_full_gallery_on_public_profile` (paket langsung turun seketika — persis bug yang keputusan "akhir periode" mencegah).
  - Tambah `EntityVerification::where(...)->update(['status' => 'verified'])` ke `SubscriptionChangeService::scheduleDowngrade()` → merah: test statis baru `test_subscription_change_service_is_actually_scanned_and_clean` DAN test lama `test_only_one_writer_of_verification_status_exists` (pemindai global Phase 1 menangkapnya juga — dua lapis pertahanan, bukan cuma satu).
- Temuan selama penulisan test (BUKAN bug produksi, murni kesalahan test): `withHeader()` lalu `getJson()`/`postJson()` berurutan untuk DUA user berbeda dalam satu test gagal memakai token user kedua kalau guard sudah ter-resolve untuk user pertama (pola `forgetScopedInstances()`/`forgetGuards()` yang sudah ada di `SubscriptionCheckoutTest::checkout()`, diulang di sini sebagai helper `requestAs()`). Dicatat supaya `qa`/`frontend` tidak menulis ulang test yang silently lolos karena alasan yang salah.

**Belum diuji / di luar lingkup tahap ini**
- Penerapan PENUH `scheduled_plan_id` saat grace benar-benar habis — itu `ExpireSubscriptions` (Tahap 6), belum ditulis. Test di tahap ini membuktikan downgrade **tidak** langsung berlaku dan **bisa dibatalkan SECARA LOGIKA** (`scheduled_plan_id` NULL + `FeatureResolver::plan()` masih baca paket lama), bukan "scheduler dijalankan lalu paket benar-benar turun".
- Endpoint ini belum disentuh `security`/`frontend`/`qa` terpisah sesuai urutan kerja `backend` → `qa` → `security` → `frontend` → `qa` — baru tahap `backend` yang selesai.
- Rate limiting di `/subscription/downgrade`: TIDAK ditambahkan throttle khusus (beda dari `/checkout` yang `throttle:10,1`) karena downgrade bukan pembayaran dan tidak memanggil Midtrans — dipakai throttle default aplikasi. Belum diverifikasi apakah ini cukup terhadap penyalahgunaan (mis. spam downgrade/cancel berulang menulis `audit_logs`/`subscription_history` berkali-kali).
- Halaman frontend (dashboard entitas: tombol downgrade/cancel) belum ada — di luar lingkup backend.

### Verifikasi QA (2026-12-09, `qa`, independen dari laporan `backend`)

**Konfirmasi baseline.** `docker compose exec -T api composer test` dari `api/`: **224 passed (801 assertions), exit 0** — cocok dengan klaim backend. `./vendor/bin/pint --test`: **PASS, 252 file, nol perubahan** sebelum test baru ditambahkan.

**Sabotase independen (berbeda dari 4 yang backend sudah coba) — dua lolos diam-diam, ditutup dengan test baru:**

| # | Sabotase | Hasil sebelum perbaikan | Status |
|---|---|---|---|
| 1 | Hapus `$this->authorize('subscribe', $entity)` di `SubscriptionController::show()` | **Merah**: `test_non_member_is_forbidden_on_all_three_endpoints` (200 bukan 403) | Aman — gate sudah tertutup test |
| 2 | Hapus `authorize()` di `store()` | **Merah**: test yang sama, assert POST | Aman |
| 3 | Hapus `authorize()` di `destroy()` | **Merah**: test yang sama, assert DELETE | Aman |
| 4 | `cancelScheduledDowngrade()` selalu tulis `AuditLog` meski tidak ada downgrade terjadwal (hapus kondisi `$subscription->scheduled_plan_id === null`) | **GAP DITEMUKAN**: 224 passed tetap, nol test merah | Ditutup — test baru `test_cancelling_with_no_scheduled_downgrade_writes_no_audit_log` di `SubscriptionChangeTest.php` |
| 5 | `EntityPublicResource::gallery` diurutkan `sortBy('created_at')` saja, bukan `sortBy(['sort_order', 'id'])` | **GAP DITEMUKAN**: 224 passed tetap, nol test merah — urutan tidak pernah benar-benar diuji, hanya jumlahnya | Ditutup — test baru `test_gallery_order_follows_sort_order_not_creation_order` di `PublicGalleryLimitTest.php` (3 foto, `sort_order` sengaja dibalik dari urutan `created_at`) |
| 6 | Hapus field `scheduled_plan` dari `SubscriptionResource` | **Merah**: `test_downgrade_does_not_apply_immediately` (assert `data.scheduled_plan.slug`) | Aman — field divalidasi per-field, bukan hanya status code |
| 7 | Hapus `Rule::exists('plans', 'ulid')->where('is_active', true)` dari `StoreDowngradeRequest`, lalu `POST .../downgrade` dengan `plan` ulid acak via HTTP nyata | `Entity::where('ulid', $ulid)->firstOrFail()` di controller tetap melempar — **HTTP 404** `{"message":"Data yang diminta tidak ditemukan."}`, bukan 500 mentah | Aman, tapi validasi FormRequest tetap seharusnya ada sebagai lini pertama (422 lebih tepat daripada 404 untuk kesalahan input) — tidak diubah, catatan saja |

Dua gap (#4, #5) sudah ditambahkan test-nya ke berkas test yang sudah ada backend, lalu sabotase yang sama dicoba ulang — **keduanya terbukti memerahkan test baru**, lalu kode sabotase dikembalikan dan diverifikasi `diff` identik dengan baseline sebelum sabotase.

**Perilaku ambigu yang ditemukan lewat HTTP nyata (bukan bug, tapi tidak ada spek eksplisit — dicatat sebagai temuan):**
- **Downgrade ke paket yang sama dengan paket aktif diterima (200)**, menghasilkan `scheduled_plan` == `plan` aktif pada response. Tidak merusak data, tapi tidak masuk akal bagi user ("downgrade" ke paket sendiri). Tidak diblokir server. Rekomendasi: `security`/`frontend` memutuskan apakah ini perlu ditolak 422 atau dibiarkan (klien bisa menyembunyikan opsi ini di UI).
- **Dua `POST .../downgrade` berturut-turut ke plan berbeda**: `scheduled_plan_id` menjadi yang terakhir (overwrite, benar), tapi **3 baris `subscription_history`** tercatat untuk 3 panggilan POST (termasuk percobaan plan-sama di atas) — tidak di-dedup. Tidak ada spek eksplisit soal ini; kemungkinan disengaja (tiap aksi = satu baris riwayat), tapi berarti user yang bimbang berkali-kali akan mengotori riwayat langganannya dengan baris downgrade yang tak pernah berlaku. Bukan bug tapi layak didiskusikan sebelum frontend menampilkan riwayat ini ke user.

**Verifikasi HTTP nyata (bukan hanya unit assert):**
- Isolasi: `requestAs($stranger, ...)` → 403 di ketiga endpoint; `requestAs($owner, ...)` → 200 — sudah di `SubscriptionChangeTest::test_non_member_is_forbidden_on_all_three_endpoints`, dikonfirmasi ulang lewat sabotase #1–3 di atas.
- Downgrade tidak langsung berlaku: dikonfirmasi lewat `php artisan tinker` + `curl` nyata (bukan hanya test unit) — `POST downgrade` lalu `GET subscription` langsung sesudahnya: `plan.slug` tetap paket lama, `scheduled_plan` terisi paket baru. Sesuai `test_downgrade_does_not_apply_immediately`.
- Gallery limit di response publik: dikonfirmasi lewat test (`PublicGalleryLimitTest`), 31 baris DB vs 10/3/30 di JSON publik sesuai paket — lihat tabel sabotase #5 untuk pembuktian urutan tambahan.

**Hasil akhir test run (sesudah menambah 2 test):**
- `composer test`: **226 passed (804 assertions)**, exit 0. Baseline 224 tidak turun, 2 test baru menutup 2 gap nyata.
- `./vendor/bin/pint --test`: **PASS, 252 file**, nol perubahan.

**Rekomendasi: Tahap 5 TIDAK sepenuhnya siap lanjut ke `security` tanpa catatan.** Kode inti (isolasi, downgrade-akhir-periode, downgrade-lalu-upgrade, upgrade-tanpa-proration, downgrade-menyembunyikan-tidak-menghapus) sudah terbukti benar lewat test yang membandingkan, dan dua gap yang ditemukan sudah ditutup di commit yang sama dengan verifikasi ini — bukan bug produksi, melainkan test coverage yang kurang. Yang perlu diteruskan ke `security`:
1. Dua perilaku ambigu di atas (downgrade-ke-paket-sendiri, history tidak di-dedup) — minta keputusan produk, bukan keputusan QA.
2. Rate limiting `/subscription/downgrade` masih belum diverifikasi terhadap spam (dicatat backend sebagai belum diuji, QA tidak menambah ini — di luar lingkup verifikasi test, lebih tepat untuk `security`).
3. `StoreDowngradeRequest` sebaiknya tetap mendapat validasi `exists` (tidak disabotase permanen di sini, hanya dicoba sementara) — pastikan baris itu tidak pernah hilang karena ia memberi 422 yang lebih tepat daripada mengandalkan `firstOrFail()` di controller untuk urusan ini.

### Audit keamanan Tahap 5 (2026-12-09, `security`)

Serangan HTTP nyata terhadap container dev (`localhost:8000`) dengan **empat akun** dan **dua entitas** yang dibuat lewat API/DB, bukan lewat test — pola audit 2026-12-09 Phase 1 dan Tahap 4. Fixture dihapus kembali sesudahnya.

**Satu temuan nyata, ditutup di audit ini**

| # | Temuan | Tingkat | Bukti | Perbaikan |
|---|---|---|---|---|
| 1 | `POST`/`DELETE .../subscription/downgrade` **tanpa rate limit sama sekali** | penting | **35 POST dalam 1 detik → 35× 200**, 35 baris `subscription_history` + 35 baris `audit_logs`, nol 429 | `->middleware('throttle:10,1')` di kedua route + `SubscriptionChangeAbuseTest` (2 test) |

Catatan backend "cukup throttle default aplikasi" **tidak berlaku**: `bootstrap/app.php` tidak memasang `throttle:api` ke grup `api` sama sekali (diperiksa langsung, nol kecocokan untuk `throttleApi`/`RateLimiter`). Tanpa `throttle:` eksplisit di route-nya, endpoint itu benar-benar tak berbatas. Alasan konkretnya bukan "sebaiknya selalu dibatasi":

- `subscription_history` dan `audit_logs` adalah dua tabel yang harus bisa **dibaca saat insiden**. Satu owner yang sah bisa memenuhi keduanya dengan baris downgrade yang tak pernah berlaku, dan riwayat yang 10.000 barisnya sampah adalah riwayat yang tidak dipakai siapa pun saat dibutuhkan.
- `subscription_history` adalah data yang **Tahap 7 tampilkan ke user**. Banjir di sini mendarat di antarmuka, bukan hanya di DB.
- Tiap request = satu transaksi DB dengan dua `INSERT` + satu `UPDATE`. Lebih murah bagi penyerang daripada bagi kita.
- `10/menit` disejajarkan dengan `/checkout` dan jauh di atas perilaku manusia yang mengubah paket. `GET /subscription` **sengaja tidak** di-throttle — ia tidak menulis apa pun dan dashboard memanggilnya tiap kali halaman dibuka.

**Serangan yang dicoba dan ternyata aman** (supaya tidak diaudit dua kali)

| Serangan | Hasil |
|---|---|
| Akun A (bukan anggota) → ketiga endpoint pada entitas B | **403** ketiganya, pesan Indonesia. Pembanding owner B → 200 |
| **Operator** entitas B, role sah, TANPA `entity.subscription.manage` | **403** ketiganya — gate granular per-izin, bukan "anggota atau bukan" |
| Operator entitas B **DENGAN** `entity.subscription.manage` lewat satu baris `entity_member_permissions` | **200** ketiganya. Dua anggota ber-role identik, hasil berbeda karena izinnya |
| Mass assignment: `plan_id`, `scheduled_plan_id`, `status`, `billing_period`, `started_at`, `ends_at`, `cancelled_at`, `entity_id`, `ulid` di body POST | **200, nol field menembus.** Baris `subscriptions` identik sebelum/sesudah kecuali `scheduled_plan_id` yang memang dari `plan` tervalidasi. `forceFill()` memakai array literal, bukan `$request->all()` |
| Downgrade ke paket `is_active = false` (dimatikan admin) | **422** — `Rule::exists(...)->where('is_active', true)` di `StoreDowngradeRequest` menahannya, dan nol audit log tertulis. Catatan: `SubscriptionChangeService` **tidak** memeriksa `is_active` sendiri, jadi baris aturan itu adalah satu-satunya penjaga — sekarang ada test-nya |
| Downgrade ke ulid acak / tanpa `plan` / `plan` berupa array | **422** semuanya, nol 500, nol stack trace |
| `GET /subscription` sebagai owner — over-fetch | Tidak ada `price_monthly`/`price_yearly`, tidak ada `plan_id`/`entity_id`, tidak ada email. `plan` hanya `{slug, name}`. Enam kunci, dikunci test |
| Profil publik entitas **draft** sesudah field `gallery` ditambahkan | **404** pada `/api/entities/{slug}/public`, dan draft **tidak muncul** di `/api/directory`. Scope `published()` utuh di `index()` dan `show()` |
| `gallery[].url` membocorkan key R2 mentah? | Tidak — `Storage::disk('r2')->url()` memakai `R2_PUBLIC_URL` (domain `*.r2.dev`), endpoint `*.r2.cloudflarestorage.com` tidak pernah muncul di response |
| Audit log beraktor | Nol baris `actor_id = NULL` pada `subscription.downgrade_scheduled`/`downgrade_cancelled`; nol `subscription_history.changed_by = NULL` |
| `DELETE` 20× tanpa downgrade terjadwal | Nol baris audit baru — NO-OP benar-benar no-op, bukan hanya membalas 200 |

**Sabotase baru (yang backend/qa belum coba), semua terbukti memerahkan test yang tepat**

| Sabotase | Test yang merah |
|---|---|
| Tulis `EntityVerification::...->update(['status' => 'verified'])` di **`SubscriptionController`** (bukan di service) | `VerifiedNotPurchasableProbeTest::test_only_one_writer_of_verification_status_exists` — pemindai global memang memindai seluruh `app/`, dikonfirmasi, bukan diasumsikan |
| Hapus `throttle:10,1` dari kedua route | 2 test rate limit baru |
| `SubscriptionPolicy::subscribe()` → `entityMembershipFor($entity) !== null` (gate "anggota atau bukan") | test izin granular |
| Hapus `->where('is_active', true)` dari `StoreDowngradeRequest` | test paket non-aktif |
| `SubscriptionResource` mengembalikan `$plan->toArray()` | test kebocoran harga |
| `forceFill(array_merge(request()->all(), [...]))` di `scheduleDowngrade()` | test mass assignment (+3 test lain sebagai efek samping) |
| `Entity::published()` → `Entity::query()` di kedua method `DirectoryController` | test kebocoran galeri draft |

**Berkas dibuat/diubah audit ini**
- `api/tests/Feature/SubscriptionChangeAbuseTest.php` — **baru**, 7 test. Pola sejajar `SubscriptionCheckoutAbuseTest`: menguji apa yang bisa dilakukan **sesudah** lolos gerbang
- `api/routes/api.php` — `throttle:10,1` pada POST & DELETE downgrade, beserta alasannya

**Hasil**: `composer test` **233 passed (850 assertions)**, exit 0 — naik dari baseline QA 226. `./vendor/bin/pint --test`: **PASS, 253 file**. Nol perubahan perilaku produk.

**Diteruskan ke user sebagai keputusan produk, BUKAN diubah di audit ini** (keduanya temuan QA yang dikonfirmasi lewat HTTP nyata, dan keduanya aman secara keamanan — tidak ada eskalasi hak, tidak ada kebocoran):
1. **Downgrade ke paket yang sama dengan paket aktif diterima 200.** Dikonfirmasi ulang. Tidak merusak data; Tahap 6 akan "menukar" paket dengan dirinya sendiri, jadi akibatnya nol. Pilihan: tolak 422, atau sembunyikan opsinya di UI Tahap 8.
2. **Downgrade ke paket yang LEBIH TINGGI diterima 200** — temuan baru, pelengkap yang di atas. `basic` → `premium` lewat `POST .../downgrade` membalas 200 dan menulis `scheduled_plan_id = premium` **tanpa pembayaran apa pun**. Endpoint ini tidak membandingkan tier/harga sama sekali, dan `Plan` tidak punya konsep urutan selain `sort_order` yang admin atur bebas. Secara Tahap 5 ini belum memberi apa pun (`FeatureResolver` tidak membaca `scheduled_plan_id`), tapi **Tahap 6 baris ketiga tabelnya** akan menerapkannya: `plan_id = scheduled_plan_id` tanpa invoice, tanpa `payments`. Itu paket berbayar gratis di akhir periode. Opsi: (a) `StoreDowngradeRequest` menolak paket yang harganya lebih tinggi dari paket aktif, (b) `ExpireSubscriptions` Tahap 6 menolak menerapkan `scheduled_plan_id` yang harganya di atas paket berjalan, (c) keduanya. **Rekomendasi: (b) wajib** — gerbang di tempat yang menulis `plan_id` menutup seluruh jalur, sementara (a) saja bisa dilewati kalau nanti ada penulis `scheduled_plan_id` kedua. Ini **bukan** kerentanan Tahap 5 (belum ada efek), tapi ia menjadi kerentanan di hari Tahap 6 mendarat — dicatat di sini supaya Tahap 6 tidak mewarisinya diam-diam.
3. **`subscription_history` tidak di-dedup.** Sekarang dibatasi 10/menit oleh throttle di atas, jadi ia bukan lagi vektor banjir. Apakah dua POST berurutan ke paket yang sama perlu satu baris atau dua tetap keputusan produk.

**Tidak bisa diverifikasi tanpa staging/production**: perilaku `throttle:10,1` di belakang nginx (`RateLimiter` memakai IP + user id; `X-Forwarded-For` yang tidak di-`trustProxies` dengan benar membuat semua request terlihat dari satu IP, yang untuk endpoint ber-`auth:api` tidak masalah karena kuncinya user id — tapi itu perlu dipastikan di konfigurasi nginx Tahap deploy), dan apakah `subscription_history` tumbuh wajar di beban nyata.

**Putusan: Tahap 5 backend AMAN untuk dianggap selesai dari sisi security**, dengan satu syarat yang tidak boleh hilang: **poin 2 di atas wajib dijawab sebelum Tahap 6 mendarat**, karena Tahap 6 yang mengubahnya dari "tidak ada efek" menjadi "paket berbayar gratis".

---

## Tahap 6 — Scheduler kedaluwarsa + notifikasi sebelum kadaluarsa

`backend` → `qa` → `devops`

**Berkas dibuat**
- `api/app/Console/Commands/ExpireSubscriptions.php` — direktori `app/Console/` **belum ada**, ini yang pertama
- `api/app/Console/Commands/NotifyExpiringSubscriptions.php`
- `api/app/Notifications/SubscriptionExpiringNotification.php`, `SubscriptionExpiredNotification.php` — direktori `app/Notifications/` **belum ada**
- `api/database/migrations/2025_01_01_000088_create_notifications_table.php` — ERD §10

**Berkas diubah**
- `api/routes/console.php` — Laravel 13 mendaftarkan jadwal di sini, bukan di `Kernel.php`. File itu saat ini hanya berisi command `inspire` bawaan
- `api/.env.example` — `MAIL_*` untuk production (dev `MAIL_MAILER=log`)
- `api/config/subscription.php` — `grace_days` sudah dibuat di Tahap 2; tahap ini **membacanya**, tidak membuat nilai kedua

**Apa yang command lakukan, sesudah keputusan user 2026-12-09** (grace 3 hari, downgrade akhir periode)

`ExpireSubscriptions` menyapu `(status, ends_at)` — index yang ERD §5 sediakan justru untuk ini — dan melakukan tiga transisi, bukan satu:

| `now()` relatif `ends_at` | Transisi | Efek |
|---|---|---|
| baru melewati `ends_at` | `active` → `grace` | fitur **tetap jalan**; notifikasi "masa aktif berakhir, 3 hari lagi turun" |
| melewati `ends_at + 3 hari`, `scheduled_plan_id` NULL | `grace` → `expired` | paket default; `subscription_history` ber-`reason = 'expiration'` |
| melewati `ends_at + 3 hari`, `scheduled_plan_id` terisi | `grace` → `active` paket baru | `plan_id = scheduled_plan_id`, `scheduled_plan_id = NULL`, periode baru; `reason = 'downgrade'` |

Baris ketiga adalah pekerjaan yang keputusan "downgrade akhir periode" tambahkan ke tahap ini. Downgrade terjadwal yang **tidak** diterapkan oleh scheduler berarti pelanggan yang meminta turun paket tetap ditagih paket lama selamanya — atau lebih buruk, jatuh ke paket default dan kehilangan paket menengah yang ia minta.

`grace` → `active` pada baris ketiga tidak mengubah `status` secara terlihat (keduanya berarti "berlangganan"), jadi test yang hanya memeriksa `status` **tidak akan merah** kalau penukaran paketnya tidak jalan. Yang diperiksa harus `plan_id`.

**Invarian yang mengikat**
- "Kedaluwarsa langganan ditangani scheduler, bukan dicek saat request." Ini **tidak** bertentangan dengan §0.2: scheduler yang **mencatat** (status, history, notifikasi, audit log), resolver yang **menurunkan akses** dari tanggal. Dua pekerjaan berbeda pada data yang sama. Kalau resolver bergantung pada scheduler, satu malam scheduler mati = satu malam langganan gratis untuk semua.
- "Deploy yang menjalankan `migrate` tanpa memastikan scheduler hidup membuat seluruh langganan berbayar terlihat abadi." Langkah deploy §Deployment poin 5 wajib.
- Command **idempotent**: jalan dua kali di hari yang sama tidak mengirim dua notifikasi dan tidak menulis dua baris `subscription_history`.
- Notifikasi memakai sistem notifikasi Laravel bawaan, bukan tabel + pengirim sendiri (`CLAUDE.md` "Jangan bangun dari nol"; ERD §10 sudah menetapkan "mengikuti bentuk notifikasi Laravel").

**Pasangan pembanding test** (daftar periksa `qa.md` baris "Kedaluwarsa langganan")
- Jalankan command dengan `ends_at` **sudah lewat vs belum lewat** → satu pindah ke `grace`, satu tetap `active`. Satu subjek akan hijau walau command-nya menyentuh semuanya.
- **Tiga transisi, tiga test terpisah** (tabel di atas): `active`→`grace`, `grace`→`expired`, `grace`→paket terjadwal. Satu test yang menegaskan ketiganya tidak memberi tahu mana yang rusak.
- Jalankan command **dua kali** → satu baris `subscription_history`, satu notifikasi. Sekali saja akan hijau walau tidak idempotent. Ulangi untuk ketiga transisi — idempotensi yang benar di satu cabang tidak berarti benar di cabang lain.
- Entitas kedaluwarsa: batas fitur turun ke default **dan** data masih ada. Dua assert, dua alasan gagal, dua test.
- **Grace masih berfitur**: entitas ber-`status = 'grace'` → `gallery_limit` **masih** nilai paket berbayar, dan upload foto ke-11 **berhasil**. Pembandingnya entitas `expired` → 403 + `feature`. Grace yang diam-diam sudah mencabut fitur adalah kegagalan keputusan user poin 2, dan test yang hanya memeriksa `status` tidak melihatnya.
- **Penukaran paket terjadwal diperiksa dari `plan_id`, bukan `status`** (alasan di tabel atas): `scheduled_plan_id` terisi, lewati grace, jalankan command → `plan_id` sama dengan paket terjadwal **dan** `scheduled_plan_id` jadi `NULL`. Pembandingnya `scheduled_plan_id` NULL → paket default.
- Notifikasi dua jenis, dua pemicu: **sebelum** `ends_at` ("akan berakhir") dan **saat masuk grace** ("sudah berakhir, 3 hari lagi turun"). `ends_at` di dalam jendela vs di luar jendela → terkirim vs tidak. Jendela H-berapa untuk notifikasi pertama belum ditetapkan user, tapi ia **tidak memblokir**: `config('subscription.notify_days_before')` dengan nilai awal `[7, 1]` bisa diubah tanpa deploy, dan angkanya bukan keputusan yang mengubah harga.
- **Scheduler mati**: jangan jalankan command sama sekali, majukan waktu melewati `ends_at` + 3 hari, lalu panggil `GET /api/entities/{ulid}` → `gallery_limit` **sudah** turun. Ini test §0.2, dan ia satu-satunya yang membuktikan akses tidak bergantung pada cron. Pasangannya: majukan waktu hanya 1 hari melewati `ends_at` → batas **belum** turun, walau `status` masih `active` karena tak ada yang menuliskannya.

**`devops`**: verifikasi `CONTAINER_ROLE=scheduler` benar-benar menjalankan `schedule:work`, dan alarm kalau ia berhenti.

**Status: selesai (backend), 2026-12-10.** Diverifikasi ulang independen (bukan cuma klaim agent): `composer test`, `pint --test`, `migrate:rollback` + `migrate` dijalankan langsung di container.

**Berkas dibuat**
- `api/app/Console/Commands/ExpireSubscriptions.php` — tiga transisi + dua gerbang anti-upgrade-gratis
- `api/app/Console/Commands/NotifyExpiringSubscriptions.php` — idempoten lewat cek `audit_logs` per hari
- `api/app/Notifications/SubscriptionExpiringNotification.php`, `SubscriptionExpiredNotification.php` — `Notification::send()` bawaan (mail + database), ke `Entity::ownerUser()` (method baru di `Entity.php`, memeriksa slug role karena ini soal **kepemilikan**, bukan wewenang — sesuai pengecualian yang diizinkan)
- `api/database/migrations/2025_01_01_000088_create_notifications_table.php` — bentuk stub Laravel resmi; satu penyimpangan disengaja: `data` tetap `text`/JSON cast bukan `jsonb`, alasan di docblock migration
- `api/tests/Feature/ExpireSubscriptionsTest.php` — 24 test

**Berkas diubah**
- `api/routes/console.php` — `Schedule::command(...)->daily()->withoutOverlapping()` untuk kedua command; `schedule:list` terverifikasi keduanya terdaftar
- `api/config/subscription.php` — `+ notify_days_before` (default `[7,1]`, dari env `SUBSCRIPTION_NOTIFY_DAYS_BEFORE`); `grace_days` dibaca, tidak diduplikasi (dibuktikan lewat sabotase — lihat di bawah)
- `api/.env.example` — `SUBSCRIPTION_NOTIFY_DAYS_BEFORE=7,1`
- `api/app/Models/Entity.php` — `+ ownerUser()`
- `api/app/Models/Plan.php` — `+ priceFor(string $billingPeriod): int`, penjawab tunggal perbandingan nominal paket
- `api/app/Services/SubscriptionChangeService.php` — `scheduleDowngrade()` diperluas: gerbang 1 (tolak target lebih mahal, 422), no-op (target = plan aktif), dedup (target = jadwal yang sudah tersimpan → tidak menulis apa pun)
- `api/tests/Feature/SubscriptionChangeTest.php` — +5 test
- `api/tests/Feature/VerifiedNotPurchasableProbeTest.php` — pemindai diperluas ke `ExpireSubscriptions.php`
- `api/tests/Feature/PaymentStatusSingleWriterTest.php` — daftar penulis `subscriptions`/`subscription_history` yang sah diperluas, `ExpireSubscriptions.php` sebagai penulis ketiga (scheduler) yang diizinkan

**Penjawab tunggal aturan baru**: `Plan::priceFor()` untuk perbandingan nominal (dipanggil dari dua gerbang, tidak dihitung ulang); `config('subscription.notify_days_before')` satu-satunya tempat jendela notifikasi hidup.

**Keputusan desain yang diambil backend, ditulis alasannya (sesuai permintaan)**
- Downgrade ke paket sama → **no-op 200**, bukan 422 — tidak ada akibat yang perlu ditangani frontend sebagai error.
- Dedup history: POST downgrade berulang ke target sama → **satu baris** `subscription_history`, bukan dua.

**Bentuk penolakan**: `422` dengan `errors.plan` di `POST .../subscription/downgrade` untuk target lebih mahal (gerbang 1, endpoint — bentuk ini sinkron dengan §0.4). Gerbang 2 (di dalam `ExpireSubscriptions`) tidak membalas HTTP — menolak diam-diam menerapkan plan mahal dan menulis baris `AuditLog` `actor_type = 'system'`.

**Perubahan bentuk response API publik**: nol. Tidak breaking bagi `web/`.

**Hasil test (diverifikasi ulang 2026-12-10)**: baseline 233 passed (850 assertions) → **276 passed (982 assertions)**, exit 0. Delta mencakup test Tahap 7 yang berjalan paralel di working tree yang sama (file terpisah, dikonfirmasi `git status`) — bukan murni Tahap 6.

**Pint**: `pint --test` → PASS, 267 file.

**Migration**: `migrate:rollback --step=1` lalu `migrate --step` untuk `2025_01_01_000088_create_notifications_table` → keduanya exit 0 DONE. Agent sebelumnya juga melaporkan `migrate:fresh --seed --force` 2× exit 0 (tidak diulang di verifikasi ini, migrate/rollback tunggal sudah cukup membuktikan `up()`/`down()` konsisten).

**Hasil sabotase** (dilaporkan backend, bentuknya konsisten dengan pola Tahap 1–5: setiap gerbang dibuktikan dengan memerahkan test yang tepat lalu dikembalikan)
| Sabotase | Hasil |
|---|---|
| Tulis status verifikasi di `expireToDefault()` | Merah — 2 test `VerifiedNotPurchasableProbeTest` |
| Hapus gerbang 1 (`SubscriptionChangeService`) | Merah — 2 test |
| Hapus gerbang 2 (`ExpireSubscriptions::applyScheduledDowngrade`) | Merah — `test_money_hole_b_...` |
| Hapus guard lock konkurensi | **Tidak merah** — keterbatasan PHPUnit satu-proses (sama seperti temuan Tahap 4 soal `lockForUpdate`), bukan gap tersembunyi; guard tetap ada di kode, hanya tidak bisa dibuktikan test. Dicatat untuk `security` |
| Hapus dedup/no-op `scheduleDowngrade()` | Merah — 2 test |
| **`grace_days` hardcode `3`, bukan dari config** | **TEMUAN awal: lolos tanpa memerahkan test** (semua test transisi lama kebetulan pakai nilai default 3). Ditutup dengan `test_grace_days_config_is_actually_read_by_scheduler_not_hardcoded`; sabotase ulang sesudah penutupan → merah, dikonfirmasi |

**Belum diuji, dengan alasan**
- Race dua proses `schedule:work` sungguhan pada baris yang sama — PHPUnit satu-proses tidak bisa mensimulasikan; guard (`withoutOverlapping()` + `lockForUpdate()`) ada tapi tidak dibuktikan test. Diserahkan ke `security`/`devops`.
- Isi surat SMTP sungguhan — test memakai driver `array`/`log`, bukan sandbox SMTP nyata.

**Catatan untuk `devops` (belum dikerjakan, perlu langkah terpisah)**
- Verifikasi `CONTAINER_ROLE=scheduler` menjalankan `schedule:work` di production dan alarm kalau proses berhenti.
- Isi kredensial SMTP nyata di `.env` production sebelum notifikasi langganan pertama terkirim — kalau kosong, surat gagal diam-diam.
- Kalau production menjalankan >1 replika scheduler: `withoutOverlapping()` + `lockForUpdate()` adalah dua lapis pertahanan yang ada tapi belum diuji dengan proses paralel nyata — masuk daftar `security` sebelum dianggap aman.

**Usulan kalimat untuk `CLAUDE.md`** (tidak diedit di sini, hanya usulan ke user): pada section "Pembayaran", setelah paragraf scheduler, tambah — "Paket efektif (akses) diturunkan dari tanggal lewat `FeatureResolver`, independen dari `status` yang ditulis scheduler; scheduler mencatat, tidak mengotorisasi."

---

## Tahap 7 — Riwayat langganan, riwayat pembayaran, halaman invoice

**Status BAGIAN API: selesai, 2026-12-10.** Bagian web (`web/app/dashboard/entitas/[ulid]/tagihan/*`) belum dikerjakan — itu Tahap 8. `qa` dan `security` **belum** jalan untuk tahap ini; yang ada di bawah adalah hasil `backend` beserta sabotase yang ia jalankan sendiri.

Dikerjakan **paralel** dengan Tahap 6 oleh agent terpisah. Keduanya tidak bertabrakan karena Tahap 7 hanya **membaca** `invoices`/`payments`/`subscription_history`, sedangkan Tahap 6 menulis scheduler dan notifikasi. Daftar berkas terlarang diberikan ke keduanya di muka — termasuk berkas ini, yang dua-duanya ingin tulis.

`backend` → `qa` → `frontend` → `qa` → `security`

### Hasil — bagian API

**Berkas dibuat**
- `api/app/Http/Controllers/Api/InvoiceController.php` — `GET /api/entities/{ulid}/invoices`, `GET /api/invoices/{ulid}`. Read-only.
- `api/app/Http/Controllers/Api/Admin/PaymentController.php` — `GET /api/admin/payments` (filter `?status=`), `GET /api/admin/payments/invoices/{ulid}`. Tidak ada `PUT`/`PATCH` — rutenya tidak terdaftar sama sekali.
- `api/app/Policies/InvoicePolicy.php` — `viewAnyForEntity()` (sumbu entitas, `entity.subscription.manage`) dan `view()` (dua jalur: `payments.view` platform **atau** `entity.subscription.manage` di entitas invoice itu).
- `api/app/Http/Resources/PaymentResource.php`, `api/app/Http/Resources/Admin/PaymentAdminResource.php`
- `api/app/Models/SubscriptionHistory.php`, `api/app/Http/Resources/SubscriptionHistoryResource.php`
- `api/tests/Feature/InvoiceAndPaymentHistoryTest.php` — 14 test

**Berkas diubah**
- `api/app/Http/Controllers/Api/SubscriptionController.php` — tambah `history()` (`GET /entities/{ulid}/subscription/history`), gate sama dengan `show()`
- `api/app/Providers/AppServiceProvider.php` — `Gate::define('viewAnyInvoicesForEntity', …)` eksplisit
- `api/routes/api.php` — lima rute baru
- `docs/api-contract.md` §6 — endpoint baru, **plus** `/subscription` dan `/subscription/downgrade` yang ternyata belum terdokumentasi sejak Tahap 5; ditutup sekaligus. §5 sudah memuat `payments.raw_response`/`payment_webhooks.*` sejak Tahap 4, diverifikasi masih ada

**Keputusan desain**
- Riwayat langganan jadi method baru di `SubscriptionController` yang sudah ada, bukan controller baru — gate-nya identik dengan `show()`, dan controller kedua berarti dua tempat yang harus diubah bersamaan saat gate-nya berubah.
- `InvoicePolicy` **dipisah** dari `SubscriptionPolicy` karena ia punya jalur masuk kedua (staf platform ber-`payments.view`) yang `SubscriptionPolicy` tidak punya. Menumpangkannya berarti satu policy menjawab dua sumbu.
- `SubscriptionHistory` dibuat sebagai model Eloquent supaya relasi paketnya bisa di-eager-load, tapi `$guarded = ['*']` menutup jalur tulis lewat model itu. Append-only tetap dijaga di service — model baru bukan alasan membuka penulis kedua.
- `SubscriptionHistoryResource` membaca nama paket dari **relasi saat ini**, bukan snapshot. Riwayat langganan menjawab "paket apa yang pernah dipakai"; nominal tagihan adalah urusan invoice, dan di sanalah snapshot wajib. Dua pertanyaan berbeda pada data yang bersebelahan.

**Tabel sabotase**

| # | Sabotase | Test yang merah |
|---|---|---|
| 1 | `InvoicePolicy::view()` → `return true` | 3 test, termasuk staf tanpa `payments.view` lolos |
| 2 | Hapus `orderByDesc` di `history()` | test urutan deterministik |
| 3 | `PaymentAdminResource` tambah `raw_response` | 2 test — key muncul + nomor kartu bocor |
| 4 | `InvoiceResource` baca dari relasi plan langsung (bukan snapshot) | test snapshot harga |
| 5 | Hapus `->can('viewAnyInvoicesForEntity', …)` | 2 test isolasi entitas |

Nol sabotase lolos diam-diam. Pembanding pesan middleware `platform.staff` ditahan test persis (pesannya, bukan statusnya) — konsisten dengan temuan `EnsurePlatformStaff` yang sudah tercatat di `CLAUDE.md`.

**Hasil verifikasi (2026-12-10)**
- `composer test`: **247 passed (887 assertions)** saat Tahap 7 selesai sendiri (baseline 233, +14 test baru). Sesudah Tahap 6 juga mendarat: **276 passed (982 assertions)**, diverifikasi ulang dari root repo.
- `./vendor/bin/pint --test`: `PASS`, 262 berkas saat tahap ini selesai; 267 berkas sesudah Tahap 6 ikut mendarat.
- Tidak ada migration baru — skema `invoices`/`payments`/`subscription_history` sudah lengkap dari Tahap 4.

**Belum diuji / di luar lingkup**
- `qa` dan `security` belum jalan untuk tahap ini. Yang ada di atas adalah sabotase yang `backend` jalankan sendiri — berguna, tapi bukan pengganti audit independen pada endpoint yang menampilkan uang.
- Admin belum punya endpoint lihat **riwayat langganan** per entitas (hanya invoice/payment lewat `/admin/payments*`). Dicatat sebagai gap, bukan kelupaan.
- Pagination belum diuji di atas 20 baris.
- Rate limiting pada GET baru belum diuji dengan serangan nyata.
- ~~Invoice PDF **tidak** dikerjakan — masih menunggu keputusan user~~ → **diputuskan user 2026-12-10: invoice perlu PDF.** Dikerjakan, lihat sub-bagian di bawah.

Tidak ada invarian baru yang perlu masuk `CLAUDE.md` — Tahap 7 menerapkan invarian yang sudah ada.

### Invoice PDF — keputusan user 2026-12-10

Menutup "Masih menunggu keputusan user" poin 2 dan PRD §7.2 poin 12 ("bukti transaksi"). Sebelumnya hanya halaman invoice yang bisa dicetak browser.

**Library: `barryvdh/laravel-dompdf` 3.1.2**, bukan `spatie/laravel-pdf`. Dicek lewat Context7 lebih dulu. Alasannya infrastruktur: `spatie/laravel-pdf` memakai Browsershot dan butuh Chrome/Puppeteer atau Gotenberg di samping PHP — image `php-fpm` kita tidak punya keduanya, dan menambahkannya berarti menambah ~300MB plus satu proses lagi untuk satu fitur unduhan. dompdf PHP murni, cocok Laravel 13/PHP 8.4 tanpa `--ignore-platform-reqs`.

**Berkas**
- `api/resources/views/pdf/invoice.blade.php` — font DejaVu Sans (dompdf butuh font yang punya glyph lengkap), membaca **hanya** kolom `*_snapshot`, tidak pernah join `plans`
- `api/app/Http/Controllers/Api/InvoiceController.php` — `downloadPdf(string $ulid): Response`
- `api/routes/api.php:211` — `GET /api/invoices/{ulid}/pdf` di grup `auth:api`
- `web/app/api/invoices/[invoice]/pdf/route.ts` — proxy biner, pola persis `qr/route.ts`: ambil token dari cookie httpOnly, panggil API dengan `Authorization: Bearer`, teruskan `Content-Type`/`Content-Disposition`/body mentah, **status asli (403/404) diteruskan**, tidak dibungkus 500
- `web/app/dashboard/entitas/[ulid]/tagihan/[invoice]/page.tsx` — tombol "Unduh PDF" memakai komponen `Button` yang sudah ada (anchor native `download`), pola sama dengan "Unduh QR Code"
- `docs/api-contract.md` §6 — endpoint dicatat

**Gate: nol gate baru.** Penjawabnya tetap `InvoicePolicy::view()`, persis sama dengan `GET /invoices/{ulid}`. Dua endpoint yang menjawab pertanyaan izin yang sama lewat dua jalur berbeda adalah cara selisih izin muncul tanpa test merah.

**Bukan breaking change bagi web yang sudah ter-deploy** — endpoint tambahan, nol perubahan bentuk response.

**Test: `InvoicePdfTest`, 7 test.** Pasangan pembandingnya:
- owner mengunduh invoice sendiri (200, magic byte `%PDF`) **vs** invoice entitas lain (403)
- platform staff **dengan** izin `payments.view` (200) **vs** tanpa izin (403)
- harga paket diubah **sesudah** PDF pertama → nominal di PDF tidak berubah (snapshot, bukan join)
- body PDF tidak pernah memuat `raw_response` atau nilai sensitif
- label status Indonesia berbeda untuk `pending` dan `paid`

**Hasil verifikasi (2026-12-10)**
- `composer test`: **289 passed (1028 assertions)**, naik dari baseline 282, nol regresi
- `InvoicePdfTest` sendiri: 7 passed (21 assertions)
- `./vendor/bin/pint --test`: `PASS`
- `bun run lint` dan `bun run build`: exit 0
- Sabotase: meng-comment `$this->authorize(...)` memerahkan tepat 3 test isolasi/authorization

**Belum diuji**
- Nama berkas di header `Content-Disposition` dan nama bulan Indonesia (`translatedFormat` locale `id`) jalan tanpa error tetapi belum di-assert eksplisit
- Belum dicoba manual di browser (`bun run dev` milik user)
- `qa`/`security` independen belum jalan untuk sub-bagian ini, sama seperti sisa Tahap 7

### Rencana awal (sebelum dikerjakan)

**Berkas dibuat**
- `api/app/Http/Controllers/Api/InvoiceController.php` — `GET /api/entities/{ulid}/invoices`, `GET /api/invoices/{ulid}`
- `api/app/Http/Controllers/Api/Admin/PaymentController.php` — PRD §8.6: lihat seluruh transaksi, filter status, lihat invoice & detail. **Tidak ada endpoint yang mengubah `pending` jadi `paid`** — PRD §8.6 melarangnya tanpa bukti sah, dan prosedurnya belum ada
- `api/app/Http/Resources/PaymentResource.php`, `Admin/PaymentAdminResource.php`

**Berkas diubah**
- `docs/api-contract.md` §5 — tambahkan ke daftar "yang tidak pernah ada di response": `payments.raw_response` (berisi payload gateway mentah, termasuk data kartu/VA dan nomor telepon) dan `payment_webhooks.*` seluruhnya. Serializer yang mengembalikan seluruh model `Payment` membocorkan ini, dan `raw_response` adalah kolom `JSONB` yang tidak bisa diaudit sekali lihat

**Invarian yang mengikat**
- PRD §2.2 aturan 11: riwayat tersimpan. `subscription_history` append-only, tidak pernah `UPDATE`, tidak pernah `DELETE`.
- "data formulir hanya untuk pengelola berizin" — prinsip yang sama berlaku untuk invoice. Invoice entitas hanya terlihat oleh pengelola berizin **di entitas itu**, dan oleh staf platform ber-`payments.view`.
- Snapshot: halaman invoice dirender dari kolom `_snapshot`, selalu.

**Pasangan pembanding test**
- Owner entitas A membuka invoice entitas **B** → 403/404. Pembandingnya invoice sendiri → 200. Ini `qa.md` baris "Isolasi antarentitas", diterapkan ke uang.
- Anggota **tanpa** `entity.subscription.manage` vs owner, di daftar invoice → tidak boleh vs boleh. Nominal pembayaran bukan data yang setiap operator perlu lihat.
- Staf platform **dengan** `payments.view` vs **tanpa** → 200 vs 403.
- Response invoice **tidak** memuat `raw_response`: assert key-nya **absen**, bukan assert key lain ada. "Assert nama paket muncul" akan hijau walau seluruh model ikut terkirim.
- Admin mencoba `PUT` status invoice jadi `paid` → tidak ada rutenya (404), bukan 403. Rute yang ada tapi ditolak adalah rute yang nanti seseorang buka gate-nya.

---

## Tahap 8 — Frontend: paket, checkout, sukses, riwayat, dashboard

`frontend` → `qa` → `security`

### Prasyarat: endpoint publik daftar paket — selesai 2026-12-10

Halaman harga publik tidak bisa di-render di server tanpa sumber datanya. Tahap 3 mencatat endpoint ini ditunda ke sini; ia dikerjakan lebih dulu, terpisah dari halamannya.

- [x] `GET /api/plans` — **P** tanpa token. `api/app/Http/Controllers/Api/PlanController.php` (namespace `Api`, terpisah dari `Api\Admin\PlanController` yang CRUD), resource **`PlanPublicResource`** terpisah dari `Admin\PlanResource`. Dua audiens berbeda: satu resource untuk keduanya adalah cara paling mudah membocorkan kolom internal ke publik saat seseorang menambah field untuk admin nanti. Rute di grup publik `api/routes/api.php`, sejajar `/api/categories`, di luar `auth:api` mana pun
- Hanya `Plan::active()` muncul, terurut `sort_order`. `FeatureResolver` **tidak disentuh** — entitas yang berlangganan paket yang admin matikan tetap mempertahankan fiturnya; menonaktifkan paket adalah aksi pemasaran, bukan pencabutan layanan (sudah diuji Tahap 3)
- Response menyertakan `features` per paket (`key`, `name`, `type`, `unit`, `value`, `enabled`) supaya halaman harga bisa membandingkan. `is_default` diterbitkan sebagai flag — frontend menandai paket gratis tanpa menebak namanya, dan **tidak ada nama paket di kode**
- Identifier publik `ulid` (field `id`), sama yang dipakai body checkout. Tidak ada PK auto-increment, `is_active`, `created_at`, `updated_at`
- `api/tests/Feature/PublicPlanListTest.php` — 5 test berpasangan: paket aktif vs nonaktif-tapi-masih-di-DB; dua paket feature key sama ber-`value` berbeda; perubahan `value` lewat `PUT /api/admin/plans/{ulid}/features` terlihat di request publik berikutnya **tanpa restart** ("tanpa deploy" diterapkan ke jalur publik); kolom internal absen; urutan deterministik. Plus satu baris di `PublicRouteNoGuardTest` yang mendaftarkan rute ini **sengaja** publik
- Sabotase: `Plan::active()` → `Plan::query()` memerahkan tepat test "only active plans appear" — gate ditegakkan, bukan kebetulan hijau
- `docs/api-contract.md` §6 — baris baru di tabel "Publik" + contoh bentuk response
- **Tidak breaking**: endpoint sepenuhnya baru, nol perubahan pada kontrak yang sudah ada
- `composer test`: **282 passed (1007 assertions)**, naik dari 276, nol regresi. `pint`: PASS 270 berkas. Tidak ada migration. Diverifikasi juga lewat HTTP nyata: `curl http://localhost:8000/api/plans` membalas 200 tanpa token
- Belum diuji: daftar kosong (`Plan::active()` nol baris) belum di-assert eksplisit — kemungkinannya kecil karena `is_default` selalu ada dan partial unique index menjaganya, tapi belum dibuktikan

### Hasil — bagian web, selesai 2026-12-10

**Status: `frontend` selesai. `qa` dan `security` independen BELUM jalan.** Pengukuran di bawah dijalankan sendiri lewat CDP terhadap build production (`bun run build` + `bun run start`), bukan dev server — `bun run dev` milik user dan tidak disentuh.

**Dua keputusan user 2026-12-10**
1. **Snap dibuka sebagai popup di halaman kita**, bukan redirect. `snap.js` dimuat dengan `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY`; user tidak meninggalkan flocity.id, dan yang menutup popup tetap di halaman checkout. Ini satu-satunya `"use client"` di alur pembayaran.
2. **Halaman sukses menampilkan status lalu memuat ulang sendiri** — polling `GET /api/invoices/{ulid}` sampai status berubah, lalu berhenti, dengan batas percobaan supaya tab yang ditinggal terbuka tidak polling selamanya.

**Berkas dibuat**
- `web/app/paket/page.tsx` — halaman harga publik, server-rendered
- `web/app/dashboard/entitas/[ulid]/langganan/page.tsx`, `langganan/checkout/page.tsx`, `langganan/selesai/page.tsx`, `langganan/actions.ts`
- `web/app/dashboard/entitas/[ulid]/tagihan/page.tsx` + `tagihan/[invoice]/page.tsx`
- `web/app/api/entities/[ulid]/checkout/route.ts`, `web/app/api/invoices/[ulid]/route.ts` — Route Handler, cookie httpOnly + `isSameOrigin`
- `web/components/dashboard/plan-comparison.tsx`, `snap-checkout-button.tsx`, `subscription-status-card.tsx`, `upgrade-picker.tsx`, `downgrade-picker.tsx`, `cancel-downgrade-button.tsx`, `invoice-status-poller.tsx`
- `web/lib/api/plans.ts`, `web/lib/api/subscriptions.ts`

**Berkas diubah**: `entity-sub-nav.tsx` (tab Langganan, Tagihan), `gallery-manager.tsx`, `web/app/page.tsx` (blok harga beranda dari DB), `web/lib/api/types.ts`, `web/lib/api/client.ts`, `web/lib/api/authed-client.ts`, `web/.env.example` (+`NEXT_PUBLIC_MIDTRANS_SNAP_URL`).

#### Pengukuran CDP — 20 pengukuran, semua OK

Build production, 390px dan 1280px, sepuluh halaman/keadaan: `/paket`; langganan untuk entitas **aktif**, **grace**, **downgrade terjadwal**, dan **Free**; tagihan berisi dan kosong; checkout dengan dan tanpa sisa periode; sukses `pending` dan `paid`.

Hasil tiap halaman: `scrollWidth` **sama persis** dengan viewport, nol emoji, nol `opacity: 0` tersangkut, nol error runtime, nol target sentuh <44px milik halaman.

Satu-satunya target <44px yang tersisa adalah lima tautan nav desktop (21px) di `/paket`. **Pra-ada, bukan dibawa Tahap 8** — diverifikasi muncul sama persis di `/` dan `/direktori` yang keduanya Phase 1. Di 390px nav jadi menu mobile dan lolos. Dicatat sebagai utang Phase 1, tidak diperbaiki di sini supaya perubahannya tidak menyelinap ke tahap yang salah.

#### Verifikasi perilaku, bukan hanya tampilan

- **Harga ada di HTML server**: `curl /paket` → enam nominal (`Rp20.000` … `Rp1.000.000`) ada di HTML mentah, bukan hanya DOM sesudah JS. SEO terpenuhi.
- **Tanpa rebuild**: `PUT /api/admin/plans/{ulid}` mengubah `price_monthly` jadi `27500` → `/paket` menampilkan `Rp27.500` **~30 detik** kemudian tanpa `bun run build`. `/paket` ter-render `○ Static` ber-ISR 1 menit, jadi perubahannya tertunda, bukan butuh deploy. Harga dikembalikan sesudah uji.
- **Tiga keadaan langganan, tiga tampilan berbeda** (terbaca dari teks halaman): aktif → "Berlaku sampai 4 Januari 2027" + Ganti paket; grace → "Masa tenggang" + "Masa aktif berakhir … fitur masih berjalan …" + Perpanjang sekarang; downgrade terjadwal → "Paket Anda turun ke Basic pada 4 Januari 2027" + Batalkan penurunan. Free → "belum pernah berlangganan paket berbayar" + Lihat paket.
- **Halaman sukses membedakan status**: `pending` → "Pembayaran sedang diproses. Untuk transfer bank atau gerai ritel, konfirmasi bisa memakan waktu beberapa …"; `paid` → "Pembayaran Rp20.000 dikonfirmasi … Paket aktif sampai …".
- **Halaman sukses TIDAK menulis `paid`**: invoice `pending` dibuka dua kali, lalu dibaca dari DB → `status` tetap `pending`, `paid_at` tetap `NULL`.
- **Konsekuensi upgrade dikatakan sebelum bayar**: checkout entitas yang masih punya sisa periode menampilkan "Paket Anda saat ini (Premium) masih berlaku sampai 4 Januari 2027. Membayar sekarang m…" — tanpa prorasi disebut di depan, bukan ditemukan sesudahnya.
- **Checkout menolak paket tak dikenal**: tanpa `?plan=` → 404, bukan halaman kosong.
- **Kunci server tidak bocor**: `grep MIDTRANS_SERVER_KEY web/` → nol hasil, termasuk di `web/.env.example`. Hanya `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY` dan `NEXT_PUBLIC_MIDTRANS_SNAP_URL` yang dibaca `snap-checkout-button.tsx`.

#### Temuan `unslop` dan perbaikannya

| # | Temuan | Perbaikan |
|---|---|---|
| 1 | **Dua tombol kuning di satu halaman.** `/` dan `/paket` sama-sama membalas `["Daftar Gratis", "Pilih Premium"]` — "Daftar Gratis" milik `SiteNav` yang muncul di setiap halaman publik, lalu kartu Premium menambah yang kedua. Melanggar CLAUDE.md "satu aksen kuning per halaman"; dibawa Tahap 8, karena beranda ikut memakai `PlanComparison` | Kartu unggulan berhenti memakai `variant="accent"`. Hierarkinya tetap terbaca: ia satu-satunya ber-`border-2 border-fc-primary` + bayangan `featured` + badge "Paling populer". Terukur sesudahnya: `/`, `/paket`, `/direktori` masing-masing **satu** tombol kuning |
| 2 | **Pita kosong besar.** Grid meregangkan keempat kartu menyamai Premium (17 fitur), jadi kartu Free yang punya satu fitur menyisakan ~600px kosong | `items-start` pada grid — kartu setinggi isinya. Tinggi sesudahnya 297/484/699/856px. Efek sampingnya disengaja dan menutup temuan kedua: keempat kartu berhenti terbaca seragam, tanda yang CLAUDE.md sebut sudah pernah terjadi |
| 3 | **Target sentuh 36px** pada tombol `upgrade-picker` (2) dan `downgrade-picker` (1). `size="sm"` tingginya 36px; pola repo selalu memasangkannya dengan `min-h-11`, tiga tombol ini melewatkannya | `className="min-h-11"` ditambahkan. Terukur: nol target <44px milik halaman |
| 4 | **Nominal rata kiri** di kolom Jumlah tabel tagihan. `tabular-nums` sudah ada tapi tanpa rata kanan, jadi ribuan dan puluhan ribu tidak sejajar | `text-right` pada header dan sel |

Tidak ada emoji di mana pun, nol gradient dekoratif, nol bayangan hitam — tidak ada yang perlu diperbaiki di tiga hal itu.

#### Catatan pengukuran yang sempat menyesatkan

Satu putaran pengukuran sempat melaporkan **500** pada halaman langganan ber-downgrade terjadwal dan target 36px yang "tidak hilang sesudah diperbaiki". Keduanya **artefak**: proses `next start` lama masih memegang port 3100 dan menyajikan build sebelum perbaikan, sedangkan server baru gagal start dengan `EADDRINUSE` yang tidak terlihat karena log-nya terpisah. Sesudah proses lama dimatikan, keduanya hilang. Dicatat di sini supaya angka "500" di riwayat tidak dibaca sebagai bug yang pernah ada di kode.

#### Hasil akhir

- `bun run lint`: **exit 0**. `bun run build`: **exit 0**, `/paket` ter-prerender.
- `composer test` (API, tidak disentuh tahap ini): **282 passed (1007 assertions)**. `pint`: PASS 270 berkas.
- Data uji (1 akun, 4 entitas, 2 invoice) **dihapus permanen** sesudah pengukuran — `entities` memakai `SoftDeletes`, jadi penghapusannya lewat query builder, bukan `Model::delete()`. Diverifikasi nol sisa.

#### Belum dikerjakan / belum diuji

- **`qa` dan `security` independen belum jalan** untuk Tahap 8. Alur yang menyentuh uang idealnya diaudit oleh mata yang tidak menulisnya.
- **Snap popup belum pernah dibuka sungguhan.** Tidak ada transaksi Midtrans sandbox yang ditembakkan dari UI — yang diuji baru halaman checkout sampai sebelum tombol ditekan. Butuh staging (sisa Phase 1).
- **Polling halaman sukses belum diuji sampai status berubah** — kedua keadaan diuji statis (`pending` dan `paid` sebagai invoice terpisah), bukan satu invoice yang berubah saat halaman terbuka. Itu butuh webhook nyata, jadi staging juga.
- Lima tautan nav desktop 21px — utang Phase 1, lihat di atas.
- Halaman `tagihan/[invoice]` detail belum diukur CDP (daftar tagihan sudah).

### Rencana (bagian web)

**Berkas dibuat**
- `web/app/paket/page.tsx` — halaman harga **publik**, server-rendered (SEO: ini halaman yang dicari orang sebelum mendaftar)
- `web/app/dashboard/entitas/[ulid]/langganan/page.tsx` — PRD §7.1
- `web/app/dashboard/entitas/[ulid]/langganan/checkout/page.tsx`
- `web/app/dashboard/entitas/[ulid]/langganan/selesai/page.tsx` — halaman sukses
- `web/app/dashboard/entitas/[ulid]/tagihan/page.tsx` + `tagihan/[invoice]/page.tsx`
- `web/components/dashboard/plan-comparison.tsx`, `snap-checkout-button.tsx` (satu-satunya `"use client"` di alur ini), `subscription-status-card.tsx`
- `web/app/api/entities/[ulid]/checkout/route.ts` — Route Handler, token di cookie httpOnly (kontrak §10)
- `web/lib/api/subscriptions.ts`, `web/lib/api/plans.ts`

**Berkas diubah**
- `web/components/dashboard/entity-sub-nav.tsx` — tab "Langganan", "Tagihan"
- `web/components/dashboard/gallery-manager.tsx` — pesan batas dari `gallery_limit`/`feature`, bukan hitungan sendiri
- `web/app/page.tsx` — blok harga beranda dari DB
- `web/lib/api/types.ts`

**Invarian yang mengikat**
- "daftar paket, harga, kategori, FAQ, dan nomor layanan darurat tidak hardcode." `referensi/landing-page.html` hardcode karena ia mockup; halaman `/paket` tidak. Satu angka harga yang ter-commit ke JSX adalah pelanggaran yang akan ditemukan oleh pelanggan pertama yang hargamu ubah.
- "halaman publik di-render di server." `/paket` wajib punya HTML berisi harga saat crawler mengambilnya. `"use client"` hanya pada tombol Snap, **tidak dinaikkan ke atas pohon**.
- "klien tidak menyusun ulang aturan server." Frontend membaca `gallery_limit`, `can_upload_photo`, `subscription_active`, `plan` — tidak pernah `if (plan.slug === 'premium')`, tidak pernah menghitung sisa kuota dari nama paket.
- "halaman sukses tidak pernah menulis status `paid`." Ia memanggil `GET` invoice dan **menampilkan apa yang ada**. Kalau masih `pending`, ia mengatakan "Pembayaran sedang diproses" — kalimat itu benar dan wajib ada, karena webhook bisa tiba beberapa detik sesudah user kembali. Halaman yang menulis "Berhasil!" tanpa memeriksa status adalah kebohongan ke user dan pelanggaran invarian sekaligus.
- `MIDTRANS_CLIENT_KEY` boleh `NEXT_PUBLIC_*`. `MIDTRANS_SERVER_KEY` **tidak pernah** ada di `web/`, termasuk tidak di `web/.env.example`.
- Skill `design-system` dipanggil sebelum komponen ditulis. `unslop` dijalankan pada lima halaman baru. Nol emoji. Satu aksen kuning per halaman — tabel perbandingan paket adalah tempat paling mudah menaruh empat tombol kuning sekaligus.
- Kartu paket: **radius berbeda menandai hierarki berbeda**. Empat kartu paket seragam adalah temuan `unslop` yang sudah terjadi di dashboard Phase 1.
- "belum diisi" ≠ "tidak tersedia di paket ini" — ini halaman tempat perbedaan itu paling penting.
- Target sentuh ≥44px, error field inline bukan toast, `scrollWidth` sama persis dengan viewport di 390px.

**Pasangan pembanding test / verifikasi**
- `curl https://.../paket` → harga ada di **HTML server**, bukan hanya di DOM sesudah JS. `qa.md` baris "Halaman publik terindeks": keduanya wajib.
- Ubah harga di dashboard admin → reload `/paket` → angka berubah **tanpa rebuild**. Kalau butuh `bun run build`, harganya hardcode atau cache-nya salah.
- Dashboard entitas Free **vs** entitas berlangganan, akun yang sama → dua tampilan berbeda (tombol upgrade vs status aktif + tanggal habis). Satu entitas saja akan hijau walau halamannya mengabaikan data langganan.
- Halaman sukses dengan invoice `pending` **vs** `paid` → dua kalimat berbeda. Hanya menguji `paid` akan hijau walau halamannya selalu mengatakan berhasil.
- Jalur penolakan dilihat sebagai pemilik warung: coba upload foto ke-11 di paket Basic → pesannya masuk akal dan menawarkan jalan keluar, bukan "403 Forbidden".
- Keadaan kosong: entitas tanpa invoice sama sekali → panel tidak menyisakan label sendirian.
- **Tiga keadaan langganan, tiga tampilan berbeda** (keputusan user 2026-12-09): aktif → tanggal habis + tombol downgrade; **grace** → peringatan "masa aktif berakhir, fitur masih jalan sampai <tanggal>" + tombol perpanjang; downgrade terjadwal → "paket Anda turun ke <nama> pada <tanggal>" + tombol batalkan. Menguji satu keadaan akan hijau walau halamannya menampilkan hal yang sama untuk ketiganya — dan grace yang terlihat identik dengan aktif berarti tidak ada yang memperpanjang sebelum terlambat.
- **Checkout wajib mengatakan konsekuensi upgrade sebelum user membayar** (keputusan user poin 3, tanpa proration): kalau entitas masih punya sisa periode, halaman checkout menyebut bahwa periode baru dimulai dari tanggal bayar dan sisa periode lama tidak dihitung. Verifikasi manual, bukan test: buat langganan bersisa 20 hari, buka checkout paket lain, dan baca halamannya sebagai pemilik warung. Angka yang hangus tanpa diberitahu adalah keluhan dukungan, bukan bug yang akan muncul di suite.

---

## Urutan deploy — langkah di luar `migrate`

Berurutan. API dulu, web menyusul (`CLAUDE.md` §Deployment).

**Sebelum Tahap 4 bisa dirilis sama sekali** (`devops`, sisa Phase 1):
1. nginx untuk `flocity.id` dan `api.flocity.id`, TLS **kedua** host dengan auto-renew. Satu sertifikat yang lupa `api.` mematikan seluruh aplikasi bagi browser.
2. `client_max_body_size` nginx + `upload_max_filesize`/`post_max_size` PHP sejalan dengan 10MB.
3. Staging hidup — webhook Midtrans tidak bisa diuji dari `localhost`.

**Rilis API Phase 2:**
1. `php artisan migrate` (kelompok ERD §12 nomor 5–6 + `notifications`).
2. **Seeder fitur & paket** — idempotent, tidak memangkas paket buatan admin. Jalankan sekali di production, lalu tidak lagi.
3. Seeder permission ulang (`plans.view`, `plans.manage`, `payments.view`, `entity.subscription.manage`). `payments.manage` **tetap tidak** di-seed.
4. `config:cache` + `route:cache` dibangun ulang — `config/midtrans.php` baru.
5. **Restart queue worker** — `ProcessPaymentWebhook` adalah kode baru; worker lama akan menjalankan kode lama dan gagal diam-diam.
6. **Verifikasi scheduler hidup** — `ExpireSubscriptions` tidak berguna kalau cron-nya mati.
7. **Daftarkan URL notifikasi di dashboard Midtrans**: `https://api.flocity.id/api/webhooks/midtrans`. Ini langkah di luar repo dan tidak ada test yang menangkapnya; tanpa langkah ini setiap pembayaran berhasil tapi tidak pernah aktif.
8. Variabel env baru di `api/.env` production: `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=true`, `MIDTRANS_MERCHANT_ID`, `SUBSCRIPTION_GRACE_DAYS=3`, `MAIL_*` nyata. `SUBSCRIPTION_GRACE_DAYS` yang tidak diset berarti `config` jatuh ke default-nya — pastikan default di `config/subscription.php` adalah `3`, bukan `0`, supaya env yang terlupa tidak diam-diam mencabut grace seluruh pelanggan.
9. **Alarm untuk webhook pembayaran yang gagal** — `CLAUDE.md` mewajibkannya, dan alasannya: pembayaran yang hilang tidak akan dilaporkan user. Monitor baris `payment_webhooks` ber-`processed_at IS NULL` lebih dari 5 menit.
10. Smoke test: satu endpoint publik (`GET /api/plans`), satu alur login, satu checkout sandbox sampai webhook mendarat.

**Rilis web Phase 2:**
1. `bun install --frozen-lockfile`.
2. `bun run build`.
3. Env baru `web/.env`: `NEXT_PUBLIC_MIDTRANS_CLIENT_KEY`, `NEXT_PUBLIC_MIDTRANS_SNAP_URL`.
4. Restart proses Node, reload nginx bila konfigurasinya berubah.
5. Smoke test: `curl /paket` dan cari angka harga di HTML server.

**Rilis yang WAJIB bersamaan — risiko deploy, bukan detail:** tidak ada di Phase 2, dan itu hasil rancangan. Setiap tahap hanya **menambah** field ke response yang ada (`plan`, `subscription_active`, `gallery_limit` yang nilainya berubah tapi tipenya tetap integer) dan **menambah** endpoint baru. Web lama tetap jalan di atas API baru. Urutan yang terbalik — web dulu — akan pecah, karena web baru membaca endpoint yang belum ada. Jadi: **API dulu, selalu.**

**Migration yang menyentuh tabel besar:** tidak ada. Seluruh tabel Phase 2 baru dan kosong. `plans.is_default` dan `invoices.period_*` adalah kolom pada tabel yang dibuat di tahap yang sama. Tidak ada `ALTER TABLE` pada `entities` maupun `entity_media`.

---

## Checklist acceptance Phase 2

Dari `CLAUDE.md` checklist Phase 2. Dicentang hanya kalau ada test atau verifikasi manual **tercatat**.

- [ ] Admin menambah/mengubah paket, harga, fitur, dan batas **tanpa deploy** — Tahap 3
- [ ] Alur pembayaran lengkap sampai paket aktif — Tahap 4
- [ ] Webhook terverifikasi tanda tangannya — Tahap 4
- [ ] Webhook idempotent; notifikasi kembar tidak menghasilkan dua aktivasi — Tahap 4
- [ ] Halaman sukses tidak pernah menulis status `paid` — Tahap 4 (API) + Tahap 8 (web)
- [ ] Upgrade dan downgrade berjalan; data tidak hilang saat downgrade — Tahap 5
- [ ] Invoice menyimpan snapshot; perubahan harga tidak mengubah tagihan lama — Tahap 4
- [ ] Scheduler menonaktifkan langganan kedaluwarsa dan mengirim notifikasi sebelumnya — Tahap 6
- [ ] Riwayat langganan dan pembayaran tersimpan — Tahap 7
- [ ] Upgrade ke Premium tidak mengubah status verifikasi — Tahap 4 (perluasan `VerifiedNotPurchasableProbeTest`)

Dokumen yang wajib diperbarui sebelum Phase 2 dinyatakan selesai: `docs/api-contract.md` (§4 flag, §5 kebocoran, §6 endpoint, §8 audit), `docs/erd.md` (§5, §11, §14), `docs/user-flow.md` (alur checkout), `docs/phase2-release-notes.md` (perubahan perilaku untuk pemilik entitas — lihat poin 6 keputusan user), dan section baru `CLAUDE.md` kalau ada invarian yang **belum** tercatat (sebagian besar sudah; jangan diulang, rujuk saja).

---

## Sengaja TIDAK dikerjakan di Phase 2

Ditulis supaya tidak terlihat seperti kelupaan.

1. **Alur refund.** `invoices.status` dan `payments.status` punya nilai `refunded` sejak Phase 0, tapi tidak ada kode yang menulisnya dan tidak ada endpoint yang memicunya. PRD §8.6 menyebut "prosedur yang sesuai" tanpa merincinya — prosedur itu keputusan bisnis (siapa menyetujui, dalam berapa hari, apakah langganan dicabut saat refund), bukan keputusan teknis. `payments.manage` tetap tidak di-seed ke role mana pun. ERD §14 poin 7 tetap terbuka.
2. **`subscription_items`.** Satu langganan punya persis satu paket. Tabel item baru berarti saat ada add-on yang dibeli terpisah. ERD §14 poin 5 tetap terbuka.
3. **Add-on dan pembelian satuan.** Tidak ada. Monetisasi Phase 2 adalah langganan paket, titik.
4. **Kupon, diskon, kode promo, trial.** Tidak ada di PRD §2. Menambahkannya berarti kolom di `invoices` dan aturan di snapshot — tunggu sampai ada yang memintanya.
5. **Proration otomatis.** Diputuskan tidak ada (keputusan user 2026-12-09 poin 3): upgrade = harga penuh, periode mulai ulang dari tanggal bayar, sisa periode lama hangus. Ini bukan gap terbuka lagi — ia keputusan, dan konsekuensinya wajib dikatakan ke user di halaman checkout (Tahap 8) dan di release notes.
6. **Pembayaran produk UMKM / marketplace.** Di luar scope MVP (PRD §17), dan ia pekerjaan yang sama sekali berbeda dari langganan.
7. ~~**Invoice PDF.**~~ **Sudah diputuskan user 2026-12-10: perlu PDF.** Tidak lagi gap — `GET /api/invoices/{ulid}/pdf` dengan `barryvdh/laravel-dompdf`, lihat Tahap 7 sub-bagian "Invoice PDF". PRD §7.2 poin 12 terpenuhi berkas, bukan lagi cetak browser.
8. **Dashboard pendapatan admin** (PRD §8.1 "Pendapatan langganan"). Datanya sudah lengkap sesudah Tahap 7; agregasinya pekerjaan analitik, dan analitik lanjutan adalah Phase 4.
9. **Peta & geolocation.** Tetap ditunda ke Phase 3 (keputusan user 2026-12-08). Jangan pasang Leaflet di Phase 2.
10. **Modul Phase 3–5 apa pun** — layanan publik, katalog produk, form builder, artikel, iklan. Permission-nya juga tidak di-seed; `PermissionSeeder` menambahkannya saat modulnya mendarat, dan seeder itu sudah menulis alasan kebijakan ini.

---

## Keputusan user yang sudah masuk (2026-12-09)

Empat pertanyaan yang sebelumnya memblokir Tahap 2, 5, dan 6 sudah dijawab user. Rinciannya di §0 "Keputusan user 2026-12-09"; ringkasnya:

| Pertanyaan | Jawaban user | Tahap yang tidak lagi menunggu |
|---|---|---|
| Downgrade berlaku kapan? | **akhir periode**, lewat `scheduled_plan_id` | Tahap 2 (kolom), 5, 6 |
| Grace period berapa hari? | **3 hari**, `config('subscription.grace_days')` | Tahap 6 |
| Proration saat upgrade? | **tidak ada** — harga penuh, periode mulai ulang | Tahap 5 |
| Harga tahunan? | **10× bulanan** (diskon dua bulan) | Tahap 1 |

**Tidak ada tahap yang masih diblokir.** Tahap 1–8 bisa dikerjakan berurutan.

---

## Masih menunggu keputusan user

Tidak satu pun dari ini boleh diputuskan tech lead — semuanya mengubah arah produk atau harga. Tidak ada yang memblokir Tahap 1–3.

### 1. `max_managers` — gate multi-pengelola (keputusan produk, belum dijawab)

**Pertanyaan diajukan saat Tahap 2 tiba, bukan sekarang.** Dicatat di sini supaya ia tidak diputuskan diam-diam oleh tahap teknis.

Masalahnya selisih antara PRD dan kode yang sudah dirilis:

- PRD §2.1.D menaruh "Beberapa admin pengelola" sebagai fitur **Premium**.
- Phase 1 **sudah dirilis** dengan undangan anggota tanpa batas apa pun, untuk semua entitas. `EntityMemberController` tidak pernah menanyakan paket.

| Pilihan | Konsekuensi |
|---|---|
| **(a) Pasang batasnya** | PRD terpenuhi. Tapi ini **mencabut kemampuan yang sudah dipakai orang** — entitas yang hari ini punya tiga pengelola akan melihatnya terbatas. Butuh keputusan tambahan: anggota yang sudah ada **tetap** atau dikeluarkan? (Satu-satunya jawaban yang sejalan invarian "downgrade menyembunyikan, tidak menghapus" adalah: tetap, dan hanya **penambahan** yang diblokir.) Wajib masuk `docs/phase2-release-notes.md` dengan kalimat yang pemilik entitas mengerti |
| **(b) Biarkan tanpa batas** | Tidak ada yang kehilangan apa pun, tidak ada release notes. Tapi PRD §2.1.D harus diubah — "Beberapa admin pengelola" berhenti jadi pembeda Premium, dan Premium kehilangan satu dari delapan butir nilai jualnya |

Sampai dijawab: `max_managers` di-seed sebagai feature key yang tidak membatasi apa pun, dan **tidak ada kode yang membacanya**. Jangan pasang gate-nya di Tahap 2 (lihat Tahap 1, catatan feature key).

### 2. Invoice bisa diunduh PDF? — **TERJAWAB 2026-12-10: ya**

Jawaban user: invoice perlu PDF. Sudah dikerjakan — `barryvdh/laravel-dompdf` 3.1.2 (dipilih lewat Context7; `spatie/laravel-pdf` gugur karena butuh Chrome/Gotenberg yang tidak ada di image `php-fpm`), `GET /api/invoices/{ulid}/pdf`, `InvoicePdfTest` 7 test. Ini **endpoint non-JSON kedua** sesudah QR Code, seperti yang diperkirakan di pertanyaan ini. Rinciannya di Tahap 7 sub-bagian "Invoice PDF — keputusan user 2026-12-10".

### 3. Metode pembayaran Midtrans + `custom_expiry`

Snap default menampilkan semuanya (kartu, VA, e-wallet, gerai ritel, akun langsung). Dua hal yang perlu diputuskan user:

- **Metode mana yang diaktifkan.** Masing-masing punya biaya merchant berbeda, dan beberapa (gerai ritel) punya jeda penyelesaian sampai beberapa hari — itu mengubah pengalaman "bayar lalu aktif" menjadi "bayar lalu tunggu", dan halaman sukses harus mengatakannya.
- **Berapa lama invoice kedaluwarsa** (`custom_expiry`). Default Midtrans 24 jam.

Tidak memblokir Tahap 1–3. Dibutuhkan **sebelum Tahap 4 dirilis** — nilainya masuk `config/midtrans.php`, jadi mengubahnya nanti tidak butuh perubahan kode, hanya env. Sampai dijawab, Tahap 4 dibangun dengan default Snap dan dicatat di sini sebagai sementara.

---

## Perbedaan PRD ↔ CLAUDE.md yang ditemukan saat menyusun rencana ini

Dilaporkan, tidak diputuskan sendiri.

1. **Tidak ada pertentangan arah** antara PRD §2, §7, §8.5–§8.7 dan section "Paket & batas fitur" + "Pembayaran" di `CLAUDE.md`. `CLAUDE.md` lebih ketat di tiga titik (snapshot wajib, idempotensi lewat unique constraint, Verified tidak pernah dari paket), dan ketiganya adalah "bagaimana" atas "apa" yang PRD minta — jadi keduanya berlaku bersamaan, bukan bertabrakan.
2. **PRD §2.1.A tidak menyebut galeri untuk Free**, jadi `gallery_max_photos` default = 0. Itu bacaan harfiah yang sudah ditulis di `PlanLimits.php` Phase 1 dan dipertahankan di seeder. Kalau maksud produk sebenarnya "Free dapat beberapa foto", itu perubahan PRD, bukan perubahan seeder.
3. **`max_managers` vs Phase 1 yang sudah dirilis** — lihat "Masih menunggu keputusan user" poin 1. Ini selisih antara apa yang PRD janjikan dan apa yang kode sudah berikan, dan menutupnya terasa seperti pencabutan fitur bagi user yang sudah memakainya. **Belum dijawab user; jangan putuskan di tahap teknis.**
4. **Grace 3 hari tidak ada di PRD.** PRD §7.4 hanya menulis "Jika tidak diperpanjang, sistem menerapkan paket Free" tanpa jendela toleransi, sedangkan ERD §5 sudah menyediakan `status = 'grace'` tanpa panjangnya. Keputusan user 2026-12-09 mengisi celah itu dengan 3 hari. Ini **penambahan**, bukan pertentangan — tapi PRD §7.4 sebaiknya diperbarui supaya dokumen produk dan perilaku sistem tidak berselisih saat orang lain membacanya nanti. Perubahan PRD bukan keputusan tech lead; diajukan ke user bersama release notes Phase 2.
