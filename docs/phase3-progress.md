# Phase 3 — Public Information: rencana bertahap & progress

Modul PRD §13 Phase 3: Emergency Directory, Public Services, Service Categories, Service Locations, Verification, Search & filter. **Map integration (modul 7) tidak dikerjakan** — lihat §0.0. Satu modul **di luar** daftar PRD ditambahkan atas keputusan user 2026-12-10: laporan warga atas data yang salah — lihat §0.0b dan Tahap 6.

Diperbarui **2026-12-10** dengan empat keputusan user (§0.0b).

Acceptance criteria: `CLAUDE.md` checklist Phase 3. Sumber produk: PRD §5.6, §8.4, §8.7, §12.2. Sumber skema: `docs/erd.md` §7, §11, §12 kelompok 7, §14. Kontrak HTTP: `docs/api-contract.md`.

> **Skema inti sudah ada sejak Phase 1, jangan rancang ulang.** `public_service_categories` dan `public_services` sudah termigrasi (`api/database/migrations/2025_01_01_000050_*`, `2025_01_01_000051_*`), lengkap dengan dua index ERD §11. Model `PublicService`, `PublicServiceCategory`, `PublicServicePolicy`, dan `PublicServiceCategorySeeder` ada. Permission `public_services.manage` dan `public_services.publish` sudah terdaftar di `PermissionSeeder`.
>
> **Yang belum ada sama sekali** (diverifikasi dengan grep 2026-12-10): controller (`api/app/Http/Controllers/Api/` dan `.../Api/Admin/` tidak punya satu pun berkas layanan publik), route (`api/routes/api.php` nol kecocokan), Form Request, Resource, service layer, `search_vector`, test, dan **seluruh** halaman web (`web/app/` tidak punya `layanan/` maupun `admin/layanan/`). Rencana ini mengisi itu.

> **Prasyarat fase yang masih terbuka.** Phase 1: nginx + TLS + `client_max_body_size`, staging, endpoint menerima undangan. Phase 2: audit `qa`/`security` independen Tahap 7–8, staging, scheduler production, URL notifikasi Midtrans, kredensial SMTP. Tidak satu pun memblokir **logika** Phase 3 — layanan publik tidak menyentuh uang, langganan, maupun upload berkas. Tapi satu konsekuensi mengikat: acceptance criteria "halaman publik < 2 detik" tidak bisa dicentang untuk `/layanan` dengan alasan yang sama ia belum tercentang untuk `/direktori` — **belum ada staging**. Jangan mengaku lulus dengan angka dari `localhost`.

---

## 0. Keputusan arsitektur yang ditetapkan sebelum kode

### 0.0 Keputusan user 2026-12-10 — peta ditunda lagi

Dicatat eksplisit supaya tidak terlihat terlupa.

1. **Provider peta & geolocation (PRD §18 poin 8) DITUNDA LAGI.** Phase 3 dikerjakan **tanpa modul map integration** (PRD §13 Phase 3 modul 7). Lokasi layanan = wilayah berjenjang `province_id` → `regency_id` → `district_id` → `village_id` + `address` teks, sama persis seperti lokasi entitas di Phase 1. Kolom `latitude`/`longitude` **tetap ada** di `public_services` tapi tidak diisi, tidak divalidasi sebagai wajib, dan tidak dipakai di query mana pun.
2. **Query radius "terdekat dari saya" belum perlu.** Tidak ada PostGIS, tidak ada haversine, tidak ada `ORDER BY` jarak. Filter wilayah berjenjang saja. **Image Docker postgres tidak diubah** — tidak ada extension baru selain `pg_trgm` yang sudah terpasang sejak Phase 1.

Konsekuensi yang harus diterima dan dinyatakan, bukan disembunyikan: PRD §5.6 mendaftar "Lokasi koordinat" dan "Tombol petunjuk arah" sebagai informasi tiap layanan. Keduanya **tidak terpenuhi** di Phase 3. "Tombol petunjuk arah" menunggu keputusan user — lihat §"Masih menunggu keputusan user" poin 1. Ini selisih PRD ↔ rencana, dan ia dilaporkan ke user, bukan diputuskan sendiri.

Kapan keputusan peta baru benar-benar perlu: saat ada permintaan "terdekat dari saya", atau saat halaman darurat dinilai tidak berguna tanpa peta oleh user yang memakainya.

### 0.0b Keputusan user 2026-12-10 (lanjutan) — empat blocker tertutup

Empat pertanyaan yang versi pertama rencana ini ajukan ke user sudah dijawab **2026-12-10**. Rinciannya di tahap masing-masing; ringkasnya:

| Pertanyaan | Jawaban user | Yang tidak lagi menunggu |
|---|---|---|
| `public_services.slug` ditambah sekarang? | **Ya.** URL publik `flocity.id/layanan/<slug>`, bukan ULID | Tahap 2, 4; ERD perubahan 4 + 5 |
| Tombol "Petunjuk arah" tanpa koordinat? | **Tautan keluar berbasis teks alamat**, tab baru. Nol SDK, nol API key, nol koordinat | Tahap 4 |
| Kedaluwarsa verifikasi? | **Tampilkan tanggalnya, jangan sembunyikan.** Tidak ada scheduler yang menurunkan `is_published` | §0.10; Tahap 5 (daftar bantuan admin) |
| Laporan warga "nomor ini salah"? | **Masuk Phase 3**, versi minimal | Tahap 6 — baru |

Catatan proses: poin 4 **di luar daftar modul PRD §13 Phase 3**. Itu sudah dikatakan ke user sebelum ia memilih, dan user tetap memilihnya — jadi ia scope Phase 3 yang sah sekarang, bukan scope creep yang menyelinap. Dicatat di sini supaya pembaca berikutnya tidak menyimpulkan sebaliknya dari PRD.

**Status penugasan saat dokumen ini diperbarui:** Tahap 1 dan Tahap 2 sudah **diserahkan ke `backend` secara paralel** dengan pembaruan ini. Keduanya tidak tersentuh keempat keputusan di atas kecuali satu hal — kolom `slug` dan tabel arsipnya, yang masuk migration Tahap 2. Urutan tahap di bawah tetap urutan **kerja**, bukan urutan penulisan dokumen: nomor tahap yang lebih besar tidak berarti belum diserahkan.

### 0.1 Satu-satunya penulis `is_published`: `PublicServicePublishingService`

Pertanyaan yang Phase 3 tambahkan: **"apakah layanan ini boleh tampil ke publik?"** Penjawab tunggalnya `app/Services/PublicServicePublishingService.php`. Kelayakannya dijawab `PublicService::isEligibleForPublishing()` yang **sudah ada** di model (`filled($this->source) && $this->last_verified_at !== null`) — service memanggilnya, tidak menulis ulang aturannya.

Tiga hal yang membuat penulis tunggal itu nyata, bukan konvensi:

1. **`is_published` dibuang dari `$fillable`.** Saat ini `api/app/Models/PublicService.php` menaruh `is_published`, `last_verified_at`, dan `verified_by` di `$fillable`. Itu lubang yang harus ditutup sebelum ada satu controller pun: `PUT /api/admin/public-services/{ulid}` dengan `is_published: true` menumpang di payload akan menerbitkan nomor ambulans yang belum diverifikasi, dan `verified_by` yang fillable berarti petugas bisa dicatat sebagai orang lain. Ketiganya pindah ke penulisnya masing-masing. Ini **perubahan kode Phase 3**, bagian Tahap 1.
2. **Verifikasi punya penulisnya sendiri**: `last_verified_at` + `verified_by` hanya ditulis `PublicServiceVerificationService`, dan `verified_by` **selalu** `auth()->id()`, tidak pernah dari request.
3. **Pemindai statis** `PublicServiceSinglePublisherTest` memindai `api/app/` untuk penulis `is_published` di luar service itu. Wajib dibaca bersama catatan `CLAUDE.md` Phase 2: pemindai yang hanya mengenal `$model->is_published = …` dilewati bentuk `PublicService::where(…)->update(['is_published' => true])`, dan itu bentuk yang paling mungkin ditulis. **Pemindainya wajib punya test pembanding yang membuktikan ia menangkap penulis dalam kedua bentuk** — bukan hanya test yang hijau saat tidak ada penulis.

### 0.2 Gate memeriksa permission, dan `manage` ≠ `publish`

`PublicServicePolicy` sudah benar: `create`/`update`/`delete` → `public_services.manage`, `publish` → `public_services.publish`. Tidak ada satu pun pemeriksaan nama role. Pembagian ini **bukan** detail implementasi — ia cara PRD §5.6 "layanan darurat wajib terverifikasi sebelum dipublikasikan" bisa ditegakkan: penyusun data dan penerbit data adalah dua wewenang, dan `PermissionSeeder` sudah merancangnya begitu ("admin konten" dapat `public_services.manage`, "admin verifikasi" dapat `public_services.publish`, keduanya role `admin` yang sama).

Konsekuensi untuk seeder: **tidak ada** permission layanan publik di lantai role `admin`. Super admin memberikannya per-anggota lewat `user_platform_permissions`. Jangan "memudahkan" dengan menaruhnya di lantai — itu membuat setiap admin baru bisa menerbitkan nomor darurat sejak menit pertama akunnya dibuat.

### 0.3 Tidak ada `entity_id`, dan tidak ada gate paket

`public_services` tidak punya `entity_id`, tidak punya pemilik, dan **tidak pernah** tersaring keanggotaan entitas. `accessibleEntities()`, `EntityPolicy`, dan `PermissionResolver::entityMember()` tidak relevan di modul ini. Kepemilikan di sini bukan "milik user/entity/subscription/baris" — ia **milik platform**.

Dua akibat yang harus ditulis supaya tidak dikerjakan salah oleh refleks:

- **`FeatureResolver` tidak pernah dipanggil di jalur layanan publik.** Tidak ada batas paket, tidak ada 402, tidak ada `can_*` flag. PRD §19 poin 3: informasi layanan publik gratis dan tanpa login. Gate paket yang menumpang di sini melanggar prinsip produk, bukan cuma aturan teknis.
- **Risiko kebalikannya yang nyata**: karena tidak ada sumbu entitas, satu-satunya yang menjaga endpoint admin adalah gate platform. Kalau ia hilang, tidak ada lapis kedua yang menyelamatkan — tidak seperti endpoint entitas yang punya scope keanggotaan di belakang policy.

### 0.4 Bentuk penolakan — pilih satu, konsisten

| Keadaan | Jawaban |
|---|---|
| Bukan staf platform (`platform_role_id` NULL, termasuk owner seratus entitas) | **403** dari `EnsurePlatformStaff`, pesan `Hanya staf platform yang dapat mengakses area ini.` |
| Staf platform tanpa `public_services.manage` | **403** dari Policy |
| Punya `manage`, tidak punya `publish` | **403** dari `PublicServicePolicy::publish` |
| Mau menerbitkan tapi `source` / `last_verified_at` kosong | **422** dengan field `source` dan/atau `last_verified_at` |
| Layanan tidak terbit / ulid tidak dikenal, diminta anonim | **404**, bukan 403 — sama seperti entitas draft di Phase 1 |

**402 tidak dipakai sama sekali di Phase 3.** Tidak ada yang berbayar di sini.

### 0.5 Satu pembaca publik, dan `published()` wajib dirangkai

`PublicService::scopePublished()` sudah ada dan **sengaja** tidak memanggil dirinya sendiri di tempat lain — jebakan yang sama seperti `Entity::scopeMatching()` (lihat `docs/api-contract.md` §7: "Query search yang lupa `published()` membocorkan draft"). Maka: seluruh jalur publik melewati satu titik, `app/Support/PublicServiceQuery.php`, yang **selalu** merangkai `published()` lalu menerapkan filter kategori/wilayah/`q`. Controller publik tidak menyusun query sendiri.

Yang membuktikannya bukan "daftar berisi layanan terbit", tapi dua layanan **bernama sama persis**, satu terbit satu tidak — assert hanya yang terbit muncul, di daftar **dan** di pencarian.

### 0.6 Search: `public_services` butuh `search_vector`, dan sanitizer-nya dipakai bersama

Keputusan 2026-12-08 berlaku: PostgreSQL FTS, kolom `tsvector` **generated + stored**, index GIN, config `simple`, plus `pg_trgm` untuk salah ketik ringan. `public_services` belum punya kolomnya → **migration baru Phase 3** (lihat "Perubahan ERD").

Satu hal yang wajib tidak di-copy: sanitasi input `to_tsquery`. `Entity::toTsQuery()` adalah `private static` hasil perbaikan bug nyata — `GET /api/directory?q='` membalas 500 berisi SQL mentah dan topologi DB (2026-12-09), ditutup dengan daftar-putih karakter. Menyalin logika itu ke `PublicService` berarti **menyalin bug yang akan kembali di salinan berikutnya**. Ia pindah ke `app/Support/TsQuery.php` dengan satu pemilik dan dua pemakai. Test `?q='` wajib ada di **kedua** endpoint — `/api/directory` (regresi) dan `/api/public-services` (baru).

### 0.7 Serializer publik vs serializer admin

Dua Resource, bukan satu dengan `if`:

- `PublicServiceResource` (publik). **Wajib ada**: `ulid`/`slug`, `name`, `category` (slug + nama + ikon), `description`, `phone`, `alt_phones`, `address`, wilayah sebagai nama + kode, `operating_hours`, **`source`**, **`last_verified_at`**. Dua yang terakhir adalah acceptance criteria, bukan hiasan.
- **Tidak pernah ada di response publik**: `id` numerik, `*_id` numerik, `verified_by` dalam bentuk apa pun (nama/email petugas verifikasi adalah data pribadi pegawai — warga perlu tahu **kapan** diverifikasi dan dari **sumber** apa, bukan **siapa**), `created_at`/`updated_at`, `search_vector`, `is_published`, `latitude`/`longitude` (kosong, dan tidak dipakai — §0.0).
- `Admin/PublicServiceResource` menambah `is_published`, `verified_by` sebagai nama, dan timestamp.

Daftar kolom terlarang itu masuk `PublicServiceLeakProbeTest`, bentuknya meniru `PublicLeakProbeTest` yang sudah ada.

### 0.8 Kategori darurat tidak dikenali dari slug-nya

"Emergency Directory" (PRD §13 modul 1) butuh tahu kategori mana yang darurat. Dua cara, satu salah:

- **Salah**: daftar slug di kode (`in_array($slug, ['ambulans', 'kepolisian', …])`). Itu melanggar invarian `CLAUDE.md` "daftar paket, harga, kategori … tidak hardcode", dan ia pecah begitu admin menambah kategori darurat baru lewat dashboard.
- **Dipakai**: kolom `public_service_categories.is_emergency`, diatur admin. Halaman darurat = filter `WHERE is_emergency = true`.

### 0.9 Aturan `source` + `last_verified_at` berlaku untuk **semua** layanan, bukan hanya darurat

Acceptance criteria hanya menyebut layanan darurat, tapi ERD §7 sudah menetapkannya untuk seluruh `is_published`, dan acceptance criteria keempat ("tiap layanan mencantumkan sumber data dan tanggal verifikasi terakhir") menyebut **tiap** layanan. Satu aturan untuk semua lebih sederhana dan tidak punya celah "kategori ini kan bukan darurat". Tidak ada pengecualian, tidak ada flag.

### 0.10 Verifikasi tua **tidak** pernah menurunkan `is_published` — jalur itu sengaja tidak ada

Keputusan user 2026-12-10. `last_verified_at` yang tua adalah **informasi untuk warga dan daftar tugas untuk admin**, bukan gerbang publikasi.

Sejalan dengan invarian `CLAUDE.md` yang sudah ada ("downgrade menyembunyikan, tidak menghapus" — tidak ada jalur yang menjalankan `DELETE` sebagai akibat otomatis), Phase 3 menambahkan pasangannya: **tidak ada jalur yang menjalankan `unpublish` sebagai akibat otomatis.** Konkretnya, yang sengaja TIDAK dibuat:

- tidak ada command/scheduler `public-services:expire-verification`
- tidak ada `is_published = false` di mana pun kecuali `PublicServicePublishingService::unpublish()` yang dipanggil **admin** secara sadar
- tidak ada filter `WHERE last_verified_at > …` di jalur publik mana pun

Alasannya satu kalimat, dan ia alasan produk: nomor ambulans yang tanggal verifikasinya setahun lalu masih mungkin benar; halaman kosong **pasti** tidak berguna. Maka halaman publik **selalu** mencantumkan tanggalnya dan membiarkan warga menilai.

Bantuan kerja admin tetap ada, dan ia bukan gerbang: daftar di dashboard admin yang bisa diurut/difilter `last_verified_at` **tertua lebih dulu**, termasuk yang `NULL`. Ia mengubah urutan baris di satu halaman admin, tidak pernah mengubah satu kolom pun.

Ujilah dengan **membandingkan** layanan ber-`last_verified_at` setahun lalu dengan layanan yang baru diverifikasi: keduanya wajib tetap tampil di response publik, dan keduanya wajib menampilkan tanggalnya masing-masing. Assert "layanan baru tampil" saja akan hijau walau ada filter umur yang menyembunyikan yang tua.

### 0.11 Slug layanan terikat invarian slug yang sudah ada

Keputusan user 2026-12-10 memberi layanan publik URL ber-slug, dan itu **menarik masuk** invarian `CLAUDE.md` "slug profil stabil; slug lama tetap hidup". Begitu sebuah URL bisa ditulis di spanduk, dibagikan di WhatsApp grup RT, atau dicetak di stiker posko, mengubah slug tanpa mengarsipkan yang lama memutus tautan yang sudah beredar.

Versi pertama rencana ini menyatakan arsip slug "sengaja tidak dibuat" dengan alasan tidak ada QR tercetak. **Alasan itu tidak cukup dan dibatalkan di sini** — QR hanya satu cara URL bocor ke dunia luar, bukan satu-satunya.

Bentuknya: **tabel `public_service_slugs` terpisah**, bukan kolom `old_slug`. Alasannya sudah terbukti di `entity_slugs`: satu kolom hanya menyimpan satu slug lama, dan layanan yang berganti nama dua kali akan mematikan URL generasi pertama tanpa ada yang tahu. Tabel juga memberi `created_at` per slug, yang berguna saat ada pertanyaan "URL ini dari kapan". Bentuk dan penamaannya mengikuti `entity_slugs` supaya tidak ada dua pola untuk satu masalah.

Penulis tunggalnya `PublicServiceSlugService`, meniru `EntitySlugService` yang sudah ada — **panggil ulang polanya, jangan tulis slugifier baru** (`CLAUDE.md` "Jangan bangun dari nol").

Respons untuk slug lama: **redirect permanen** ke slug baru. Keputusan bentuk yang harus konsisten: redirect dijawab **web** (`/layanan/<slug-lama>` → 308 ke `/layanan/<slug-baru>`) berdasarkan informasi dari API; API sendiri menjawab layanan yang benar untuk kedua slug beserta `canonical_slug`, sehingga web tahu kapan harus mengalihkan. Ini pola yang sama dengan profil entitas — jangan bikin pola kedua.

Ujilah dengan **membandingkan** slug lama dan slug baru sesudah layanan berganti nama: keduanya wajib membuka layanan yang benar, dan yang lama wajib mengalihkan. Assert slug baru saja akan hijau walau arsipnya tidak pernah ditulis. Tambahan yang khas tabel arsip: ganti nama **dua kali**, lalu uji slug generasi **pertama** — itu kasus yang membuktikan arsipnya tabel, bukan kolom.

---

## Perubahan ERD yang diperlukan

Enam, seluruhnya pada tabel yang **masih kosong** di production atau tabel yang sama sekali baru — jadi tidak ada migration berisiko, tidak ada tabel besar yang dikunci, tidak ada rencana mundur yang rumit. Catat di `docs/erd.md` §7 dan §11 saat mendarat.

1. **`public_service_categories.is_emergency BOOLEAN NOT NULL DEFAULT false`** — alasan di §0.8. `PublicServiceCategorySeeder` menandai `true` untuk Pemadam Kebakaran, Ambulans, Kepolisian, BPBD, SAR; `false` untuk Rumah Sakit, Puskesmas, PLN, Instansi Pemerintah, Layanan Publik Lainnya. Seeder sudah `upsert` ber-kunci `slug` — tambahkan kolomnya ke daftar kolom yang di-update, kalau tidak, nilai production tidak pernah berubah.
2. **`public_services.search_vector tsvector GENERATED ALWAYS AS (…) STORED` + `CREATE INDEX … USING GIN`** — isinya `name`, `description`, `address`. Nama kategori **tidak** masuk kolom generated (ia di tabel lain; generated column tidak boleh berisi subquery) — sama seperti `entities`, kecocokan nama kategori dirangkai di query lewat `orWhereHas`. Tambahkan juga index trigram pada `name` kalau pola `name % ?` dipakai, mengikuti apa yang sudah dilakukan untuk `entities`.
3. **Index wilayah diperluas**: yang ada hanya `(province_id, regency_id)`, sementara filter berjenjang mencapai `district_id` dan `village_id`. Usul: index partial `(province_id, regency_id, district_id) WHERE is_published = true` — partial karena seluruh query publik sudah tersaring `is_published`, dan baris draft tidak perlu ikut diindeks.
4. **`public_services.slug` UNIQUE** — **diputuskan user 2026-12-10: ya, ditambah sekarang.** URL publik `flocity.id/layanan/<slug>`. ULID 26 karakter di URL tidak bisa diindeks dengan baik maupun dibacakan lewat telepon, dan "dibacakan lewat telepon" benar-benar terjadi pada nomor darurat. Dibuat sekarang karena tabelnya kosong; sesudah ada data ia berarti backfill. ULID **tetap ada** dan tetap identifier yang dipakai endpoint admin — slug untuk publik, ULID untuk tulis. Slug di-generate `PublicServiceSlugService` dari `name`, dan tabrakan diselesaikan dengan sufiks, bukan ditolak: dua Puskesmas bernama sama di kabupaten berbeda adalah data normal.
5. **Tabel `public_service_slugs`** — `id`, `public_service_id BIGINT → public_services`, `slug UNIQUE`, `created_at`. Arsip slug lama, alasan dan bentuknya di §0.11. `UNIQUE` di tabel ini wajib **tidak bertabrakan** dengan `public_services.slug`: slug yang masih aktif tidak boleh bisa dipakai ulang oleh layanan lain, dan itu diperiksa aplikasi di `PublicServiceSlugService` karena constraint lintas-tabel tidak bisa menyatakannya. Ujilah dengan mencoba memberi layanan B slug yang sudah diarsipkan layanan A.
6. **Tabel `public_service_reports`** — laporan warga, keputusan user 2026-12-10. Rinciannya di Tahap 6; kolomnya: `id`, `ulid UNIQUE`, `public_service_id BIGINT → public_services` (`cascadeOnDelete`: laporan tentang layanan yang dihapus tidak punya arti), `issue_type` (enum: nomor tidak aktif / alamat salah / jam operasional salah / layanan sudah tutup / lainnya), `message TEXT`, `reporter_name NULL`, `reporter_contact NULL`, `status` (`pending` → `resolved`/`rejected`), `handled_by BIGINT NULL → users`, `handled_at TIMESTAMPTZ NULL`, `admin_note TEXT NULL`, `ip_hash`, timestamps. Index: `(public_service_id, status)` dan `(status, created_at)` untuk antrean moderasi.

Yang **sengaja tidak** ditambahkan, dan alasannya (lanjutan `docs/erd.md` §14):

| Tidak dibuat | Diganti | Kenapa |
|---|---|---|
| `public_service_contacts`, `public_service_locations` | kolom + `alt_phones JSONB` | sudah diputuskan ERD §14; join di halaman yang dibuka saat panik adalah biaya tanpa manfaat |
| `service_verifications` (tabel pengajuan berstatus) | `source`, `last_verified_at`, `verified_by` | verifikasi layanan publik adalah pembaruan berkala oleh admin, bukan pengajuan dari pemilik seperti `entity_verifications` |
| kolom `public_services.old_slug` | tabel `public_service_slugs` | satu kolom hanya menyimpan satu generasi; layanan yang berganti nama dua kali mematikan URL generasi pertama (§0.11) |
| `public_service_report_attachments` | — | laporan tidak menerima berkas. Nol permukaan upload anonim di Phase 3, dan itu disengaja (Tahap 6) |

---

## Tahap 1 — Fondasi: penulis tunggal `is_published`, verifikasi, `is_emergency`

Pemilik: `backend` → `qa` → `security`.
Menyentuh: `api/` saja.

**Berkas:**
- `api/app/Models/PublicService.php` — buang `is_published`, `last_verified_at`, `verified_by` dari `$fillable`.
- `api/app/Services/PublicServicePublishingService.php` — baru. `publish(PublicService, User): void`, `unpublish(…)`. Menolak dengan `ValidationException` ber-field kalau `isEligibleForPublishing()` false.
- `api/app/Services/PublicServiceVerificationService.php` — baru. Satu-satunya penulis `last_verified_at` + `verified_by`.
- `api/database/migrations/…_add_is_emergency_to_public_service_categories_table.php` — baru.
- `api/database/seeders/PublicServiceCategorySeeder.php` — tandai lima kategori darurat, tambahkan kolom ke daftar update `upsert`.
- `api/app/Models/AuditLog.php` tidak berubah; action baru dicatat lewat `AuditLog::record()`: `public_service.published`, `public_service.unpublished`, `public_service.verified`. Ketiganya wajib ber-aktor — "log tanpa aktor tidak berguna saat insiden".

**Test pembanding (`qa`):**
- `PublicServiceSinglePublisherTest` — pemindai statis, **plus** test yang membuktikan pemindainya menangkap penulis dalam dua bentuk: `$service->is_published = true; $service->save()` **dan** `PublicService::where(…)->update(['is_published' => true])`.
- Publish tanpa `source` → 422 + field, **vs** publish dengan `source` + `last_verified_at` → terbit. Dua subjek, satu perbedaan.
- Verifikasi oleh aktor X lalu payload yang mengirim `verified_by: Y` → tersimpan X. Pembandingnya: baris yang sama tanpa payload curang.

**Selesai berarti:** tidak ada jalur di `api/app/` yang menulis `is_published` selain service itu, pemindainya terbukti bisa merah, dan `migrate:fresh --seed` exit 0 dengan lima kategori ber-`is_emergency = true`.

---

## Tahap 2 — Endpoint publik + FTS + filter wilayah

Pemilik: `backend` → `qa`.
Menyentuh: `api/` saja. Response **baru**, tidak mengubah response yang ada → aman untuk web yang sudah ter-deploy.

**Berkas:**
- `api/database/migrations/…_add_search_vector_to_public_services_table.php` — baru (ERD perubahan 2 + 3).
- `api/database/migrations/…_add_slug_to_public_services_table.php` + `…_create_public_service_slugs_table.php` — baru (ERD perubahan 4 + 5). `slug` masuk `search_vector`? **Tidak** — ia sudah berisi `name` yang jadi asal slug; menambahkannya hanya menggandakan bobot.
- `api/app/Services/PublicServiceSlugService.php` — baru; penulis tunggal `public_services.slug` dan `public_service_slugs`. Pola mengikuti `EntitySlugService`; jangan tulis slugifier baru.
- `api/app/Support/TsQuery.php` — baru; isi dipindahkan dari `Entity::toTsQuery()`, dan `Entity` memanggilnya. Jangan tinggalkan dua salinan.
- `api/app/Support/PublicServiceQuery.php` — baru; satu-satunya penyusun query publik (§0.5).
- `api/app/Models/PublicService.php` — `scopeMatching()`, memanggil `TsQuery`.
- `api/app/Http/Controllers/Api/PublicServiceController.php` — `index`, `show`.
- `api/app/Http/Controllers/Api/PublicServiceCategoryController.php` — `index` (urut `sort_order`, membawa `is_emergency`).
- `api/app/Http/Resources/PublicServiceResource.php`, `PublicServiceCategoryResource.php`.
- `api/routes/api.php` — **di luar setiap grup `auth:api`**, bersebelahan dengan `/directory` dan `/categories`, dengan docblock yang menyatakan kenapa.

**Endpoint (tanda P = publik tanpa token):**

| | Route |
|---|---|
| P | `GET /api/public-services` — `?q=`, `?category=<slug>`, `?emergency=1`, `?province=`, `?regency=`, `?district=`, `?village=`, berhalaman |
| P | `GET /api/public-services/{slug}` — menerima slug **aktif maupun yang diarsipkan**, dan membalas `canonical_slug` supaya web tahu kapan mengalihkan (§0.11) |
| P | `GET /api/public-services/categories` |

Rate limit: `throttle:60,1` pada `index`. Alasannya bukan brute force — FTS + trigram pada query acak adalah permintaan mahal, dan endpoint ini anonim. Angka ini longgar untuk manusia yang mengetik di kotak pencarian.

**Test pembanding (`qa`):**
- Anonim **vs** ber-token: keduanya 200, badan response identik. Lalu **sabotase**: pasang `auth:api` pada grup itu — test wajib merah. Kalau tidak merah, test-nya yang salah.
- Dua layanan **bernama sama persis**, satu `is_published` satu tidak: muncul di daftar? hanya satu. Muncul di `?q=<nama>`? hanya satu. Dibuka langsung lewat ulid-nya? yang draft **404**.
- `?q='` → 200 dengan hasil kosong, **bukan** 500. Dijalankan pada `/api/public-services` **dan** `/api/directory` (regresi sanitizer bersama).
- Filter wilayah: layanan di regency A **vs** regency B, satu filter → satu hasil. Diulang untuk `district`.
- `?emergency=1` **vs** tanpa parameter: jumlahnya berbeda, dan yang muncul hanya kategori ber-`is_emergency`. Pembandingnya penting — assert "ada hasil" akan hijau walau filternya tidak pernah jalan.
- **Slug lama vs slug baru** (§0.11): ganti nama layanan, lalu panggil `show` dengan slug lama **dan** slug baru — keduanya membuka layanan yang benar, yang lama membawa `canonical_slug` berbeda dari slug yang diminta. Lalu ganti nama **sekali lagi** dan uji slug generasi **pertama** — itu yang membuktikan arsipnya tabel, bukan kolom. Assert slug baru saja akan hijau walau arsipnya tidak pernah ditulis.
- **Slug tidak bisa dibajak**: layanan B diberi slug yang sudah diarsipkan layanan A → ditolak. Pembandingnya slug yang benar-benar bebas → diterima.
- **Umur verifikasi tidak menyembunyikan** (§0.10): layanan ber-`last_verified_at` setahun lalu **vs** layanan yang baru diverifikasi — keduanya tampil, keduanya membawa tanggalnya. Plus layanan ber-`last_verified_at` tua yang `is_published` tetap `true` sesudah seluruh skenario dijalankan.
- `PublicServiceLeakProbeTest`: daftar kolom terlarang §0.7, dicek di `index` **dan** `show`.
- Invarian data: query `WHERE is_published AND (source IS NULL OR last_verified_at IS NULL)` wajib nol baris, dan test ini dijalankan sesudah seluruh skenario Tahap 1–3.

---

## Tahap 3 — Admin CRUD + verifikasi + terbitkan

Pemilik: `backend` → `qa` → `security`.
Menyentuh: `api/` saja.

**Berkas:**
- `api/app/Http/Controllers/Api/Admin/PublicServiceController.php` — `index` (termasuk draft), `store`, `show`, `update`, `destroy`, `publish`, `unpublish`, `verify`.
- `api/app/Http/Controllers/Api/Admin/PublicServiceCategoryController.php` — `index`, `store`, `update`, `destroy`.
- `api/app/Http/Requests/Admin/PublicService/{StoreRequest,UpdateRequest,VerifyRequest}.php`, `.../PublicServiceCategory/{StoreRequest,UpdateRequest}.php`.
- `api/app/Http/Resources/Admin/PublicServiceResource.php`.
- `api/routes/api.php` — di dalam grup `admin` yang sudah ada (`auth:api` + `platform.staff`).

**Validasi yang bukan formalitas:**
- `operating_hours` dan `alt_phones` adalah `jsonb`. Keduanya datang dari internet. Pelajaran Phase 2 Tahap 4 berlaku: payload bertipe tak terduga membalas 500 berisi isi perut aplikasi, dan kolom JSONB tanpa batas menerima payload megabyte. Maka bentuknya **ditetapkan dan divalidasi**: `operating_hours` objek ber-kunci `mon`…`sun`, tiap nilai `null` (tutup) atau `{"open":"HH:MM","close":"HH:MM"}`, plus `always_open` boolean opsional; `alt_phones` array string, maksimal 5, tiap elemen panjang terbatas. Kunci yang tidak dikenal **ditolak**, bukan disimpan.
- `category_id` punya `restrictOnDelete`. Menghapus kategori yang masih dipakai akan melempar `QueryException` → 500. Tangkap dan balas **422 + field** dengan pesan untuk manusia, dan ujilah: hapus kategori terpakai **vs** kategori kosong, dua hasil berbeda.
- `phone` wajib. Ia alasan tabel ini ada.

**Test pembanding (`qa`):**
- **"Dikelola admin tanpa akun pemilik entitas"**: (a) user yang `owner` di sebuah entitas, `platform_role_id` NULL → 403 dengan **pesan** `Hanya staf platform yang dapat mengakses area ini.`; (b) admin platform ber-`public_services.manage` yang **tidak punya entitas sama sekali** → 200 dan bisa CRUD penuh. Assert pesannya, bukan hanya statusnya — `CLAUDE.md` mencatat `EnsurePlatformStaff` pernah bisa dikosongkan total tanpa satu test merah, karena Policy di belakangnya menghasilkan 403 yang sama.
- **`manage` vs `publish`**: dua admin ber-role `admin` **identik**, satu diberi `public_services.manage`, satu diberi `public_services.publish`, pada layanan yang **sama**. Yang pertama boleh `update` tapi 403 di `publish`; yang kedua kebalikannya. Ini pembanding yang menuntut tabel override benar-benar dibaca — test satu admin akan hijau walau izinnya diambil dari role.
- **Mass assignment**: `PUT /api/admin/public-services/{ulid}` dengan `is_published: true` dan `verified_by: <user lain>` menumpang di payload → keduanya tidak tertulis. Pembandingnya jalur sah lewat `publish` dan `verify`.
- **Sumbu role tidak tercampur**: owner/operator entitas tidak pernah lolos ke mana pun di `/api/admin/public-services/*`, dan super admin tanpa izin layanan publik juga tidak lolos ke `publish`. Dua arah.
- Hapus layanan terbit → hilang dari response publik; hitung baris **vs** hitung yang tampil.

---

## Tahap 4 — Web publik: `/layanan` dan halaman darurat

Pemilik: `frontend` → `qa`.
Menyentuh: `web/` saja. **Butuh API Tahap 2 sudah ter-deploy lebih dulu.**

Panggil skill `design-system` sebelum menulis komponen. Jalankan `unslop` pada setiap halaman baru sebelum melaporkan selesai.

**Halaman (semuanya server-rendered — PRD §11.3, §19 poin 4):**
- `web/app/layanan/page.tsx` — daftar + pencarian + filter kategori + filter wilayah berjenjang. Pola `<Suspense>` seperti `app/direktori`, **bukan** `instant = false` (itu untuk halaman di balik login).
- `web/app/layanan/darurat/page.tsx` — halaman darurat. Ini halaman yang dibuka saat panik: nomor besar, tombol telepon `tel:` sebagai aksi utama, nol animasi masuk, tanpa pencarian yang harus diketik lebih dulu. Satu aksen kuning per halaman tetap berlaku — di sini ia milik tombol telepon.
- `web/app/layanan/[slug]/page.tsx` — detail satu layanan. Tiga hal yang mengikat di halaman ini:
  - **Wajib menampilkan `source` dan `last_verified_at`** sebagai teks yang dibaca manusia ("Sumber: Dinas Kesehatan Kota Kupang · Terakhir diverifikasi 3 Desember 2026"), bukan metadata kecil di pojok. Itu acceptance criteria, dan ia juga satu-satunya hal yang membuat warga bisa menilai apakah nomornya layak dipercaya. Tanggal tua **tetap ditampilkan apa adanya** (§0.10) — tidak disembunyikan, dan tidak dibungkus peringatan merah yang membuat warga takut menelepon nomor yang mungkin masih benar.
  - **Slug lama → redirect permanen** ke `canonical_slug` (§0.11). Dijawab di sini, bukan di API, dan memakai pola yang sama dengan profil entitas. Jangan bikin pola kedua.
  - **Tombol "Petunjuk arah"** — keputusan user 2026-12-10: **tautan keluar ke aplikasi peta, query-nya teks alamat**, dibuka di tab baru (`target="_blank"` + `rel="noopener noreferrer"`). Nol SDK peta, nol API key, nol embed, nol koordinat, nol izin geolocation browser — lokasi warga tidak pernah diminta maupun dikirim oleh Flo City. **Ini bukan "modul peta"**: modul peta (PRD §13 Phase 3 modul 7, PRD §18 poin 8) tetap ditunda, dan tautan keluar tidak menutupnya. Akurasinya bergantung sepenuhnya pada kualitas `address` yang admin isi — alamat yang kabur menghasilkan arah yang kabur, dan itu tidak bisa diperbaiki dari sisi web. Konsekuensi untuk Tahap 5: panduan isian alamat di dashboard admin bukan hiasan. Tombolnya **tidak ditampilkan** kalau `address` kosong — tautan arah ke string kosong mendarat di peta dunia.
- `web/lib/api/public-services.ts` — klien fetch; tipe TypeScript ditulis di `web` sebagai cerminan kontrak, **tidak** diturunkan dari berkas PHP.
- `web/components/site/site-nav.tsx` — `Layanan Publik` yang sekarang `#layanan` diarahkan ke `/layanan`.
- `web/app/sitemap.ts` — tambahkan `/layanan`, `/layanan/darurat`, dan tiap layanan terbit. Tag cache baru.

**Caching — risiko yang perlu diputuskan di tahap ini, bukan nanti:** halaman darurat yang di-cache lama bisa menampilkan nomor yang admin sudah cabut. Cache panjang = halaman cepat tapi berpotensi salah; cache pendek = beban API. Pilihan rencana: ISR pendek **plus** revalidate tag saat admin `publish`/`unpublish`/`verify` (Tahap 5 memanggilnya). Nomor darurat yang salah lebih berbahaya daripada halaman yang sedikit lebih lambat.

**Verifikasi (`qa`) — bukan hanya test:**
- **HTML dari server vs DOM sesudah JS** (tabel pembanding `qa.md`): `curl /layanan/<slug>` dan cari nama layanan, nomor telepon, **dan teks sumber** di output. Shell kosong = SEO gagal tanpa satu error pun.
- 390px **dan** 1280px, lewat CDP: nol emoji, `scrollWidth` sama persis dengan viewport, nol target sentuh < 44px, nol `opacity: 0` tersangkut, nol error runtime.
- Keadaan kosong, sebagian, penuh: kategori tanpa layanan, layanan tanpa `operating_hours`, layanan **tanpa `address`** (tombol arah wajib hilang, bukan mengarah ke peta dunia), pencarian nol hasil, dan — penting — **"belum diisi" ≠ "tidak tersedia"**.
- **Redirect slug**: `curl -I /layanan/<slug-lama>` → 308 ke slug baru, **vs** `curl -I /layanan/<slug-baru>` → 200. Dua subjek. Lalu buka slug lama di browser sungguhan dan pastikan yang mendarat adalah layanan yang benar, bukan 404 yang kelihatan seperti layanan dihapus.
- Anonim sungguhan: browser/sesi yang benar-benar tidak ber-cookie.

---

## Tahap 5 — Dashboard admin: Layanan Publik

Pemilik: `frontend` → `qa` → `security`.
Menyentuh: `web/` saja. **Butuh API Tahap 3 ter-deploy lebih dulu.**

- `web/app/admin/layanan/page.tsx` (daftar + filter status + filter kategori + **urut `last_verified_at` tertua lebih dulu, `NULL` paling atas**), `.../baru/page.tsx`, `.../[ulid]/page.tsx` (ubah, verifikasi, terbitkan), `actions.ts`.
- **Daftar "perlu verifikasi ulang"** (keputusan user 2026-12-10) adalah **urutan dan filter di halaman admin ini**, bukan fitur terpisah dan bukan gerbang. Ia tidak menulis satu kolom pun dan tidak punya scheduler di belakangnya — §0.10. Ujilah dengan membandingkan urutan baris yang keluar untuk dua layanan ber-`last_verified_at` berbeda, dan pastikan `is_published` keduanya **tidak berubah** sesudah halaman dibuka.
- **Panduan isian `address`** di form, bukan placeholder kosong. Alasannya di Tahap 4: tombol "Petunjuk arah" seakurat alamat yang diisi di sini, dan admin tidak punya cara tahu itu kalau tidak dikatakan.
- `web/components/admin/admin-nav.tsx` — item `Layanan Publik` (PRD §12.2 sudah mendaftarkannya).
- `web/app/admin/layanan/*/form-state.ts` — nilai awal form **di berkas terpisah**. Catatan `CLAUDE.md`: berkas `"use server"` hanya boleh mengekspor fungsi async; `export const initialFormState = {…}` lolos `bun run build` dan pecah di runtime. Sudah terjadi dua kali.
- Tulis CSRF `isSameOrigin` di setiap Route Handler/action tulis, sama seperti enam handler yang sudah ada. `Origin` yang hilang **ditolak**.
- UI wajib membedakan tiga keadaan dengan jujur: belum layak terbit (`source`/`last_verified_at` kosong), layak tapi belum terbit, terbit. Tombol "Terbitkan" yang mati wajib mengatakan **kenapa** — pemilik masalahnya di sini adalah petugas, bukan developer.
- Admin yang hanya punya `manage` melihat tombol "Terbitkan" tidak aktif, bukan tombol yang 403 saat diklik. Tapi gate sungguhannya tetap di API — klien tidak menyusun ulang aturan server.

**Verifikasi (`qa`):** dua akun admin ber-role identik, izin berbeda, membuka **halaman yang sama** — satu bisa menerbitkan, satu tidak, dan yang tidak bisa melihat alasannya. Lalu akun non-staf membuka URL yang sama: "tidak berhak" dan **nol data**.

---

## Tahap 6 — Laporan warga "nomor ini salah" (versi minimal)

Pemilik: `backend` → `qa` → `frontend` → `qa` → **`security` wajib** (data pribadi + permukaan anonim).
Menyentuh: `api/` **dan** `web/`. API dulu, web menyusul — tidak wajib bersamaan.

Keputusan user 2026-12-10. **Di luar daftar modul PRD §13 Phase 3**, dan itu sudah dikatakan ke user sebelum ia memilih — sekarang ia scope Phase 3 yang sah. Dikerjakan **sesudah** Tahap 3 dan 5 mendarat: tanpa antrean moderasi yang bisa ditindak, laporan hanya menumpuk di tabel dan membuat warga merasa didengar padahal tidak.

Kenapa ia layak ada: satu formulir "nomor ini sudah tidak aktif" memberi kualitas data yang verifikasi berkala oleh admin saja tidak akan mencapai. Warga yang menelepon nomor mati tahu lebih dulu daripada siapa pun di Flo City.

### Aturan yang menentukan bentuknya

> **Laporan tidak pernah menulis apa pun ke `public_services`.**

Ini aturan terpenting di tahap ini. Laporan adalah **masukan**, bukan koreksi. Tidak ada jalur — tidak otomatis, tidak "kalau tiga laporan sepakat", tidak sebagai efek samping `resolved` — yang membuat baris `public_service_reports` mengubah `phone`, `address`, `operating_hours`, `last_verified_at`, atau `is_published`. Hanya admin yang memperbaiki data layanan, lewat endpoint Tahap 3 yang sudah ada, dan ia melakukannya sebagai keputusan terpisah dari menindak laporan.

Kalau aturan ini hilang, permukaan anonim tanpa login jadi jalur tulis ke nomor darurat. Itu bukan risiko teoretis — itu bentuk serangan yang paling jelas dari fitur ini.

Pemindai statis `PublicServiceReportIsNotAWriterTest`: tidak ada penulis kolom `public_services` di `app/Services/PublicServiceReport*` maupun di controller laporan. Dan — pelajaran Phase 2 — **pemindainya wajib punya test pembanding yang membuktikan ia menangkap penulis**, termasuk bentuk `PublicService::where(…)->update(…)`.

### Anonim, dan karena itu permukaan serangan baru

Formulirnya **tanpa login** (warga yang menemukan nomor mati tidak akan mendaftar dulu). Konsekuensinya mengikat:

- **Rate limit per IP**: `throttle:3,10` pada endpoint kirim — tiga laporan per sepuluh menit. Pakai `RateLimiter` bawaan Laravel, bukan implementasi sendiri. Angkanya longgar untuk orang yang benar-benar melaporkan dua layanan, ketat untuk skrip.
- **Batas ukuran payload ditegakkan server**: `message` maksimal 1000 karakter, `reporter_name` 100, `reporter_contact` 100, dan request ditolak di Form Request — bukan dipotong diam-diam. Pelajaran Phase 2 Tahap 4 berlaku penuh: `payment_webhooks` menerima payload megabyte dari siapa pun sampai audit menemukannya, dan tabel ini punya bentuk risiko yang sama.
- `issue_type` adalah **daftar tertutup**, divalidasi `in:` — bukan teks bebas. Teks bebasnya satu kolom saja, `message`.
- **`ip_hash`, bukan IP mentah.** Yang dibutuhkan moderasi adalah "apakah ini pelapor yang sama", bukan alamatnya. Hash ber-salt aplikasi, dan ia **tidak pernah** keluar di response mana pun.
- **Tidak menerima berkas.** Nol permukaan upload anonim di Phase 3, disengaja — upload anonim berarti seluruh invarian upload (`WebP`, magic byte, 10MB, R2) harus dipertahankan di jalur yang tidak punya pemilik untuk dimintai pertanggungjawaban.
- Tidak ada CAPTCHA. Rate limit + daftar tertutup + batas panjang sudah cukup untuk volume yang realistis, dan CAPTCHA berarti dependensi pihak ketiga di halaman yang dibuka saat darurat. Kalau spam nyata muncul, itu keputusan baru dengan data di tangan.

### Data pribadi — UU PDP (PRD §11.4)

`reporter_name` dan `reporter_contact` **opsional** dan diminta sebagai opsional secara jujur di formulir ("isi kalau admin boleh menghubungi Anda"). Keduanya, plus `message`, `ip_hash`, `admin_note`, dan `handled_by`, masuk daftar `docs/api-contract.md` §5 — **tidak pernah ada di response publik mana pun**. Tidak ada endpoint publik yang membaca laporan, termasuk hitungannya: "layanan ini dilaporkan 7 kali" adalah sinyal yang mempermalukan layanan tanpa verifikasi, dan ia juga memberi penyerang umpan balik atas spam-nya.

Yang boleh membaca: staf platform ber-`public_services.manage`. **Tidak** permission baru — laporan adalah bagian pekerjaan mengelola data layanan, dan permission baru berarti satu gerbang lagi yang bisa lupa dipasang. Menindak laporan (`resolved`/`rejected`) juga `public_services.manage`, **bukan** `publish`: menindak laporan tidak menerbitkan apa pun.

**Audit log beraktor wajib** saat admin menindak: action `public_service_report.resolved` dan `public_service_report.rejected`, dengan aktor, subject laporan, dan `public_service_id`. Log tanpa aktor tidak berguna saat ada pertanyaan "siapa yang menolak laporan bahwa nomor ambulans ini mati".

### Berkas

- `api/database/migrations/…_create_public_service_reports_table.php` (ERD perubahan 6).
- `api/app/Models/PublicServiceReport.php`, `api/app/Policies/PublicServiceReportPolicy.php`.
- `api/app/Services/PublicServiceReportService.php` — penulis tunggal `status`/`handled_by`/`handled_at`.
- `api/app/Http/Requests/PublicServiceReport/StoreRequest.php`, `.../Admin/PublicServiceReport/HandleRequest.php`.
- `api/app/Http/Controllers/Api/PublicServiceReportController.php` (`store` saja), `.../Api/Admin/PublicServiceReportController.php` (`index`, `show`, `handle`).
- `api/app/Http/Resources/Admin/PublicServiceReportResource.php` — **tidak ada** Resource publik, karena tidak ada response publik.
- `web/app/layanan/[slug]/laporkan/page.tsx` + `actions.ts` (atau dialog di halaman detail — keputusan `frontend` bersama skill `design-system`; yang mengikat: `isSameOrigin` di handler tulis, dan nilai awal form di berkas terpisah dari `"use server"`).
- `web/app/admin/layanan/laporan/page.tsx` — antrean moderasi, urut `status` lalu `created_at`.
- `web/components/admin/admin-nav.tsx` — laporan masuk sebagai sub-halaman Layanan Publik, bukan item nav baru. Satu modul, satu item.

**Endpoint:**

| | Route |
|---|---|
| P | `POST /api/public-services/{slug}/reports` — `throttle:3,10` |
| A | `GET /api/admin/public-service-reports` — `?status=`, `?public_service=` |
| A | `GET /api/admin/public-service-reports/{ulid}` |
| A | `POST /api/admin/public-service-reports/{ulid}/handle` |

### Test pembanding (`qa`)

- **Laporan masuk vs layanan tidak berubah**: kirim laporan, lalu bandingkan seluruh kolom `public_services` sebelum dan sesudah — **identik**. Diulang untuk jalur `handle` dengan `resolved`: laporan berubah status, layanan tetap tidak tersentuh. Assert "laporan tersimpan" saja akan hijau walau ia juga menulis nomor telepon.
- **Anonim bisa mengirim vs anonim tidak bisa membaca**: `POST` tanpa token → 201; `GET /api/admin/public-service-reports` tanpa token → 401; dengan token owner entitas → 403 ber-pesan `EnsurePlatformStaff`; dengan token admin ber-`public_services.manage` → 200. Empat subjek, satu endpoint.
- **Pelapor tidak bisa membaca laporan orang lain**: tidak ada endpoint publik yang membacanya sama sekali — dibuktikan dari `route:list`, bukan dari ingatan. Dan `POST` membalas konfirmasi tanpa `ulid` laporan, supaya tidak ada pegangan untuk menebak.
- **Rate limit lewat HTTP nyata**: empat `POST` berurutan dari satu klien → yang keempat **429**. Pembandingnya klien kedua yang masih 201 — itu yang membuktikan batasnya per pelapor, bukan global (batas global akan membuat satu penyerang membungkam seluruh warga).
- **Batas panjang**: `message` 1001 karakter → 422 + field, **vs** 1000 karakter → 201. Dan `message` bertipe array → 422, bukan 500 (pelajaran Phase 2: 500 pada input yang penyerang kendalikan membocorkan isi perut aplikasi).
- **`issue_type` di luar daftar** → 422, vs nilai sah → 201.
- **Kebocoran**: `reporter_name`, `reporter_contact`, `message`, `ip_hash`, `admin_note` tidak muncul di `GET /api/public-services/{slug}`, tidak di `index`, dan **tidak di HTML hasil server** halaman detail. Tiga tempat.
- **Audit log**: `handle` menghasilkan satu baris ber-aktor; nol `actor_id: null`.
- **`handled_by` tidak bisa dipalsukan**: payload `handled_by: <user lain>` → tersimpan aktor sungguhan.

**Selesai berarti:** warga bisa melaporkan tanpa login, admin bisa menindak, dan tidak ada satu jalur pun dari laporan ke kolom `public_services` — dibuktikan pemindai yang terbukti bisa merah.

---

## Tahap 7 — Audit `security` independen + dokumen

Pemilik: `security`, lalu `tech-lead`.

Serangan HTTP nyata, bukan baca kode. Yang wajib dicoba:
1. Guard global: apakah ada jalur yang membuat `/api/public-services` meminta token? Cek dari `route:list`, bukan dari ingatan.
2. Kebocoran serializer: `verified_by`, `*_id`, timestamp internal — di `index`, `show`, dan di HTML hasil server web.
3. Draft: cari lewat `?q=`, buka lewat ulid, buka lewat slug, tebak ulid berurutan. Empat jalur.
4. Terbitkan tanpa `publish`; terbitkan lewat `update`; terbitkan lewat payload yang menumpang; terbitkan lewat endpoint kategori.
5. Injeksi pada `?q=` — tanda kutip, `<->`, `|`, `!`, string 10KB.
6. JSONB: `operating_hours` bertipe array, string, angka, dan objek 1MB.
7. **Slug**: bajak slug yang diarsipkan layanan lain; slug berisi `../`, `%2e%2e`, dan 300 karakter; slug yang bentrok dengan route statis (`/layanan/darurat` — layanan bernama "Darurat" tidak boleh bisa menempati URL halaman darurat).
8. **Laporan warga** (Tahap 6): kirim laporan yang mencoba menulis `phone`/`is_published` lewat field yang menumpang; lewati rate limit dengan ganti `X-Forwarded-For`; `message` 10MB; baca laporan sebagai anonim, sebagai owner entitas, dan sebagai admin tanpa `public_services.manage`; tebak `ulid` laporan berurutan; `handle` laporan dua kali (idempotensi status).
9. Sabotase wajib: kosongkan `PublicServicePolicy::publish`, kosongkan `EnsurePlatformStaff`, cabut `published()` dari `PublicServiceQuery`, kosongkan `isEligibleForPublishing()`, cabut penulisan arsip di `PublicServiceSlugService`, cabut `throttle` dari endpoint laporan. **Setiap sabotase harus memerahkan test yang tepat.** Sabotase yang tidak memerahkan apa pun adalah temuan, dan ia ditulis di dokumen ini — bukan diperbaiki diam-diam.

**Dokumen yang wajib diperbarui sebelum Phase 3 dinyatakan selesai:**
- `docs/erd.md` — §7 (enam perubahan, termasuk dua tabel baru), §11 (index baru), §14 (tabel yang sengaja ditunda).
- `docs/api-contract.md` — bagian endpoint Phase 3, §5 (daftar kolom yang tidak pernah publik: tambahkan `verified_by` dan **seluruh** `public_service_reports.*`), §7 (sanitizer bersama `TsQuery`), §8 (lima action audit baru).
- `docs/user-flow.md` — alur warga mencari layanan darurat, alur warga melaporkan data salah, dan alur admin menyusun → memverifikasi → menerbitkan → menindak laporan.
- `docs/phase3-release-notes.md` — untuk pemilik entitas dan admin. Perubahan perilaku yang dirasakan: ada menu Layanan Publik baru; admin dengan izin `public_services.manage` **tidak** bisa menerbitkan; layanan tidak bisa terbit tanpa sumber dan tanggal verifikasi; warga sekarang bisa melaporkan data yang salah dan laporan itu muncul di antrean moderasi — **bukan** langsung mengubah data; URL layanan yang diubah tetap bisa dibuka lewat alamat lamanya.
- Section `CLAUDE.md` **hanya** untuk invarian yang belum tercatat. Tiga kandidat: §0.1 (penulis tunggal `is_published` + aturan `source`/`last_verified_at`), §0.10 (verifikasi tua tidak pernah meng-`unpublish` — pasangan invarian "downgrade menyembunyikan, tidak menghapus"), dan aturan Tahap 6 (laporan warga tidak pernah menulis ke `public_services`). §0.11 **tidak** masuk — ia penerapan invarian slug yang sudah ada section-nya; rujuk saja. Jangan ulang invarian dua sumbu role, pemindai statis, atau guard publik. Suntingan `CLAUDE.md` hanya kalau user meminta, dengan diff ditunjukkan.

---

## Acceptance criteria → test pembandingnya

Dicentang hanya kalau ada test atau verifikasi manual **tercatat**.

- [ ] **Layanan publik dapat diakses tanpa login dan tanpa biaya** — Tahap 2. Pembanding: (a) anonim **vs** ber-token, badan response identik; (b) akun berlangganan **vs** akun langganan `expired` **vs** akun tanpa entitas, ketiganya melihat daftar yang sama; (c) sabotase `auth:api` pada grup publik wajib memerahkan test. "Assert 200" tanpa (a) akan hijau walau route-nya kebetulan tidak terjaga karena alasan lain.
- [ ] **Data layanan dikelola admin tanpa perlu akun pemilik entitas** — Tahap 3. Pembanding: owner entitas (`platform_role_id` NULL) → 403 **dengan pesan** `EnsurePlatformStaff`, **vs** admin platform tanpa entitas sama sekali → CRUD penuh.
- [ ] **Layanan darurat terverifikasi sebelum dipublikasikan** — Tahap 1 + 3. Tiga pembanding, bukan satu: (a) `source` kosong → 422 **vs** terisi → terbit; (b) admin `manage` → 403 **vs** admin `publish` → 200, role identik, layanan sama; (c) `is_published: true` menumpang di payload `update` → tidak tertulis **vs** jalur `publish` sah → tertulis.
- [ ] **Tiap layanan mencantumkan sumber data dan tanggal verifikasi terakhir** — Tahap 2 + 4. Pembanding: (a) invarian data — nol baris `is_published` tanpa `source`/`last_verified_at`; (b) HTML dari **server** (`curl`) **vs** DOM sesudah JS — teks sumber dan tanggal ada di keduanya.

Dua hal yang **bukan** acceptance criteria `CLAUDE.md` tapi tetap wajib terbukti sebelum Phase 3 dinyatakan selesai, karena keduanya datang dari keputusan user 2026-12-10 dan punya invariannya sendiri:

- [ ] **Slug lama tetap hidup** — Tahap 2 + 4. Pembanding: slug generasi pertama, kedua, dan ketiga sesudah dua kali ganti nama; semuanya membuka layanan yang benar, dua yang lama mengalihkan (§0.11).
- [ ] **Laporan warga tidak pernah mengubah data layanan** — Tahap 6. Pembanding: seluruh kolom `public_services` sebelum vs sesudah laporan masuk dan sesudah laporan ditindak — identik, plus pemindai statis yang terbukti bisa merah.

Yang **tidak akan** tercentang di Phase 3, dan alasannya: "halaman publik < 2 detik" — belum ada staging. Angka dari `localhost` bukan angka.

---

## Urutan deploy — langkah di luar `migrate`

Berurutan. API dulu, web menyusul.

**Rilis API:**
1. `php artisan migrate` — lima migration baru: `is_emergency`, `search_vector` + GIN + index wilayah partial, `public_services.slug`, `public_service_slugs`, `public_service_reports`. Seluruhnya pada tabel kosong atau tabel baru: tidak mengunci tabel besar, tidak ada rencana mundur yang rumit, `rollback` cukup.
2. **`PublicServiceCategorySeeder` dijalankan ulang** — idempotent (`upsert` ber-kunci `slug`), dan ia yang mengisi `is_emergency`. Tanpa langkah ini halaman darurat kosong di production walau migration-nya sukses, dan tidak ada test yang menangkapnya.
3. **`PermissionSeeder` dijalankan ulang** — `public_services.manage` dan `public_services.publish` sudah ada di daftar permission tapi **tidak** di lantai role `admin` (itu disengaja, §0.2). Konsekuensinya: sesudah deploy, **belum ada satu orang pun** selain super admin yang bisa mengelola layanan publik. Super admin memberikan izinnya per-anggota lewat dashboard. Langkah ini manual dan tidak ada test-nya — tulis di release notes.
4. `config:cache` + `route:cache` dibangun ulang — ada route baru.
5. **Tidak ada** queue worker baru dan **tidak ada** scheduler baru di Phase 3 — termasuk tidak ada scheduler kedaluwarsa verifikasi (§0.10, keputusan user 2026-12-10). Restart worker tetap dilakukan sesuai prosedur, tapi tidak ada job baru yang bergantung padanya. Yang perlu **diperiksa** justru kebalikannya: pastikan tidak ada entri baru di `routes/console.php` yang menyentuh `public_services`.
6. Smoke test: `GET /api/public-services` **tanpa token** dari host luar, `GET /api/public-services?q='` → 200 bukan 500, dan `POST /api/public-services/{slug}/reports` empat kali berurutan → yang keempat 429. Rate limit yang jalan di test dan mati di production (karena cache driver berbeda) adalah kegagalan yang tidak dilaporkan siapa pun — **periksa `CACHE_STORE` production mendukung `RateLimiter`**, bukan `array`.

**Rilis web:**
1. `bun install --frozen-lockfile`.
2. `bun run build`.
3. Tidak ada env baru. Kalau sebuah tahap memperkenalkan env baru, ia ditambahkan ke `web/.env.example` **dan** `api/.env.example` yang relevan pada tahap yang sama.
4. Restart proses Node, reload nginx bila konfigurasinya berubah.
5. Smoke test: `curl https://flocity.id/layanan/darurat` dan cari nomor telepon **dan** teks sumber di HTML hasil server. Shell kosong berarti SEO gagal.

**Rilis yang wajib bersamaan:** tidak ada — dan itu hasil rancangan, bukan kebetulan. Tahap 2 dan 3 hanya **menambah** endpoint; Tahap 4 dan 5 membaca endpoint yang sudah mendarat. Urutan terbalik (web dulu) **pecah**: halaman `/layanan` memanggil endpoint yang belum ada. Satu commit monorepo yang mengubah `api/` dan `web/` sekaligus **tidak** berarti keduanya mendarat bersamaan.

---

## Sengaja TIDAK dikerjakan di Phase 3

Ditulis supaya tidak terlihat seperti kelupaan.

1. **Map integration (PRD §13 Phase 3 modul 7).** Keputusan user 2026-12-10, §0.0. Tidak ada Leaflet, tidak ada Google Maps SDK, tidak ada embed, tidak ada tile provider, tidak ada izin geolocation browser. PRD §18 poin 8 **tetap terbuka**.
2. **Query radius dan "terdekat dari saya".** Keputusan user 2026-12-10. Tidak ada PostGIS, tidak ada haversine, tidak ada `ORDER BY` jarak. Image Docker postgres tidak diubah.
3. **`latitude`/`longitude`.** Kolomnya ada, tidak diisi, tidak divalidasi wajib, tidak dikeluarkan di response publik. Ia menunggu poin 1.
4. ~~**Arsip slug layanan publik.**~~ **Dibatalkan 2026-12-10** — user memutuskan URL ber-slug, jadi arsipnya wajib ada. Lihat §0.11 dan ERD perubahan 5. Alasan lama ("tidak ada QR tercetak") ternyata tidak cukup: QR hanya satu cara URL beredar.
5. **Foto, galeri, dan logo layanan publik.** PRD §5.6 tidak menyebutnya. Berarti juga: **nol** permukaan upload baru di Phase 3, **termasuk** di formulir laporan warga yang anonim. Upload anonim berarti mempertahankan seluruh invarian upload di jalur tanpa pemilik yang bisa dimintai pertanggungjawaban.
6. **Pengajuan verifikasi oleh pihak luar.** Layanan publik tidak punya pemilik, jadi tidak ada yang mengajukan. Admin menyusun, admin memverifikasi. `entity_verifications` tidak tersentuh. Laporan warga (Tahap 6) **bukan** pengajuan verifikasi — ia masukan yang tidak mengubah status apa pun.
7. **Scheduler kedaluwarsa verifikasi, dan `unpublish` otomatis apa pun.** Keputusan user 2026-12-10: tanggal **ditampilkan**, tidak pernah menyembunyikan. Ini jalur yang sengaja tidak ada, bukan pekerjaan yang tertunda — §0.10.
8. **Agregat laporan di halaman publik.** "Layanan ini dilaporkan 7 kali" tidak ditampilkan ke siapa pun kecuali admin: ia mempermalukan layanan tanpa verifikasi, dan ia memberi penyerang umpan balik atas spam-nya.
9. **Tindak lanjut laporan secara otomatis.** Tidak ada "tiga laporan sepakat → nomor ditandai salah". Ambang otomatis pada data darurat adalah keputusan produk yang belum diminta, dan ia menjadikan laporan penulis — yang Tahap 6 justru melarang.
10. **Seluruh modul Phase 4.** Katalog produk, katalog layanan, form builder, artikel, galeri lanjutan, analitik, iklan. Permission-nya juga tidak di-seed; `PermissionSeeder` menambahkannya saat modulnya mendarat. Catatan pembeda yang penting: `public_service_reports` **bukan** form builder Phase 4 — ia satu formulir berbentuk tetap dengan `issue_type` daftar tertutup, bukan formulir yang bisa dirancang pemilik entitas, dan datanya bukan `form_submissions`.
11. **Flo Event (Phase 5)** dan modul "Laporan" (pelaporan statistik) di dashboard admin PRD §12.2 — bukan bagian daftar modul Phase 3, dan jangan tertukar dengan laporan warga Tahap 6.

---

## Keputusan user yang sudah masuk (2026-12-10)

Empat pertanyaan yang versi pertama rencana ini ajukan sudah dijawab. Ringkasnya di §0.0b; di sini jawabannya beserta apa yang berubah di rencana.

### 1. Tombol "Petunjuk arah" — **TERJAWAB: tautan keluar berbasis teks alamat**

Buka aplikasi peta eksternal di tab baru dengan query alamat. Nol SDK, nol API key, nol koordinat, nol izin geolocation. Rincian dan konsekuensinya di Tahap 4. Dua hal yang wajib tetap terbaca sebagai batasan, bukan fitur: **akurasinya bergantung penuh pada kualitas `address`** yang admin isi, dan **ini bukan modul peta** — PRD §13 Phase 3 modul 7 dan PRD §18 poin 8 tetap terbuka.

### 2. `public_services.slug` — **TERJAWAB: ya, ditambah sekarang**

URL publik `flocity.id/layanan/<slug>`. Konsekuensi yang mengikat dan tidak bisa ditawar: slug layanan masuk ke invarian slug yang sudah ada di `CLAUDE.md`, lengkap dengan tabel arsip `public_service_slugs` dan redirect permanen. Lihat §0.11, ERD perubahan 4 + 5, Tahap 2, Tahap 4.

### 3. Kedaluwarsa verifikasi — **TERJAWAB: tampilkan tanggalnya, jangan sembunyikan**

Tidak ada scheduler, tidak ada `unpublish` otomatis, tidak ada filter umur di jalur publik. Halaman publik selalu mencantumkan tanggal verifikasi. Admin dapat daftar/filter "perlu verifikasi ulang" di dashboard, urut `last_verified_at` tertua — **bantuan kerja admin, bukan gerbang publikasi**. Lihat §0.10 dan Tahap 5.

### 4. Laporan warga "nomor ini salah" — **TERJAWAB: masuk Phase 3, versi minimal**

Satu tabel, satu formulir publik anonim, satu antrean moderasi. Lihat Tahap 6. User sudah diberi tahu bahwa ini **di luar daftar modul PRD §13 Phase 3** dan tetap memilihnya.

---

## Masih menunggu keputusan user

Satu, dan ia tidak memblokir tahap mana pun di Phase 3.

### Provider peta & geolocation (PRD §18 poin 8)

Tetap terbuka, dan sekarang **dua kali ditunda** (2026-12-08 ke Phase 3, lalu 2026-12-10 keluar dari Phase 3). Tautan keluar berbasis alamat (keputusan 1) **tidak** menutupnya — ia tidak memberi peta di halaman, tidak memberi "terdekat dari saya", dan tidak mengisi `latitude`/`longitude`.

Kapan ia benar-benar perlu dijawab: saat ada permintaan query radius, saat `address` teks terbukti tidak cukup akurat untuk arah, atau saat user yang memakai halaman darurat menilainya tidak berguna tanpa peta. Sampai salah satu terjadi, menundanya adalah pilihan yang benar, bukan hutang.

---

## Perbedaan PRD ↔ CLAUDE.md ↔ rencana ini

Dilaporkan, tidak diputuskan sendiri.

| | PRD | CLAUDE.md | Rencana ini |
|---|---|---|---|
| Map integration | §13 Phase 3 modul 7: ada | checklist Phase 3: **tidak** disebut | **tidak** dikerjakan (keputusan user 2026-12-10) |
| Lokasi koordinat per layanan | §5.6: ada | — | kolomnya ada, **tidak** diisi |
| Tombol petunjuk arah | §5.6: ada | — | **tautan keluar berbasis alamat** (keputusan user 2026-12-10) — ada, tapi bukan lewat peta |
| Verifikasi sebelum publikasi | §5.6: hanya layanan **darurat** | acceptance: hanya layanan **darurat** | **semua** layanan (§0.9) — lebih ketat, tanpa celah kategori |
| Sumber + tanggal verifikasi | §5.6: informasi tiap layanan | acceptance: tiap layanan | **wajib terisi sebelum terbit**, bukan sekadar ditampilkan |
| Laporan warga data salah | tidak ada di §5.6 maupun §13 | tidak ada | **dikerjakan** (keputusan user 2026-12-10, Tahap 6) — penambahan scope yang disetujui sadar, bukan creep |

Empat baris pertama adalah selisih yang berasal dari keputusan user dan sudah dicatat. Baris 5–6 adalah rencana yang **lebih ketat** dari yang diminta — disengaja, alasannya di §0.9: nomor darurat yang salah lebih berbahaya daripada nomor darurat yang tidak ada. Baris terakhir adalah satu-satunya yang **menambah** scope di luar PRD; ia dicatat di sini supaya pembaca berikutnya menemukan persetujuannya, bukan menyimpulkan ada modul liar.

---

## Checklist tahap

- [x] Tahap 1 — penulis tunggal `is_published`, verifikasi, `is_emergency` (`backend` → `qa` → `security`)
- [x] Tahap 2 — endpoint publik, FTS, filter wilayah, slug + arsip slug (`backend` → `qa`)
- [x] Tahap 3 — admin CRUD, verifikasi, terbitkan (`backend` → `qa` → `security`)
- [x] Tahap 4 — web publik `/layanan` + `/layanan/darurat` + detail + redirect slug (`frontend` → `qa`)
- [x] Tahap 5 — dashboard admin Layanan Publik + daftar perlu verifikasi ulang (`frontend` → `qa` → `security`)
- [x] Tahap 6 — laporan warga, versi minimal (`backend` → `qa` → `frontend` → `qa` → `security`)
- [x] Tahap 7 — audit `security` independen (`security`) — **12 temuan, semua ditutup**; dokumen penutup = section di bawah
- [~] `devops` — binding port & queue restart ditutup; staging untuk angka "< 2 detik" **masih belum ada**

---

## Status penutup 2026-12-10

**Angka terverifikasi**, dijalankan di dalam container (bukan host):

| | Hasil |
|---|---|
| `composer test` | **351 lulus, 1375 assertion, 0 gagal** |
| `./vendor/bin/pint --test` | PASS, 320 berkas |
| `bun run lint` / `bun run build` | exit 0 |
| `bun run start` | hidup, tiap route baru ditembak `curl`, nol error di log |
| `docker compose ps` | `api`, `postgres`, `queue`, `redis`, `scheduler` semua `running` |

### Acceptance criteria Phase 3

- [x] Layanan publik diakses **tanpa login dan tanpa biaya** — anonim vs ber-token vs langganan `expired` vs tanpa entitas: badan response identik, nol 402, `FeatureResolver` nol kemunculan di seluruh modul
- [x] Data layanan dikelola admin **tanpa akun pemilik entitas** — owner entitas 403 dengan pesan `EnsurePlatformStaff` (di-assert **pesannya**, bukan statusnya) vs admin platform tanpa entitas CRUD penuh
- [x] Layanan darurat **terverifikasi sebelum dipublikasikan** — `source`/`last_verified_at` kosong vs terisi; admin `manage` vs `publish` role identik layanan sama; payload menumpang vs jalur sah
- [x] Tiap layanan mencantumkan **sumber data dan tanggal verifikasi** — invarian data (nol baris terbit tanpa keduanya) + HTML mentah `curl` memuat keduanya pre-hydration
- [ ] Halaman publik < 2 detik — **belum ada staging**, alasan sama dengan `/direktori` sejak Phase 1

### Temuan audit yang ditutup di Phase 3

Tiga putaran audit (`qa` ×2, `security` ×1) menemukan 12 hal. Yang **tidak** berasal dari Phase 3 ikut ditutup karena Phase 3 membuat sebagiannya bisa dipicu tanpa akun.

**Kritis:**
1. **Rate limit satu bucket untuk semua route** — `ThrottleRequests` memakai `domain()|ip()` tanpa URI, jadi 8 pencarian anonim mematikan **login seluruh situs**. Ditutup dengan 9 limiter bernama (`AppServiceProvider`) + nol throttle tak bernama tersisa di `routes/api.php`. Terbukti sesudah perbaikan: 8× pencarian → `200`, login sesudahnya → `401` (bukan 429), dan dua limiter tetap menggigit di batasnya masing-masing
2. **`TRUSTED_PROXIES` default `'*'`** — `X-Forwarded-For` diputar meloloskan brute force login (`401 ×12` alih-alih 429) dan `201 ×15` di endpoint laporan yang batasnya 3; `ip_hash` sepenuhnya dikendalikan penyerang. Default diubah jadi **daftar kosong** (fail-loud). Gejala "tidak percaya siapa pun" adalah rate limit yang terasa global — terlihat jelas, tidak merusak keamanan; gejala `'*'` tidak terlihat dan merusak keamanan
3. **XSS tersimpan lewat JSON-LD** — `JSON.stringify` tidak meng-escape `<`, jadi `</script>` di dalam data menutup tag. XSS di origin `flocity.id` **mematikan seluruh pertahanan CSRF project** karena `isSameOrigin` meloloskan apa pun dari origin sendiri. Ditutup dengan satu helper `web/lib/json-ld.ts` di **tiga** sink (`/layanan/[slug]`, `/[kategori]/[slug]`, `/paket`). Varian di profil entitas lebih berat dan **sudah ada sejak Phase 1**: payload-nya bisa ditanam pemilik entitas mana pun yang mendaftar sendiri
4. **Slug soft-delete → 500 SQL mentah** — `isTaken()` tersaring global scope `SoftDeletes` sementara kolomnya `UNIQUE` polos; nama layanan yang operator kendalikan menjatuhkan 500. Ditutup `withTrashed()`

**Penting:**
5. `PublicServicePolicy::viewAny()` = `return true` — staf platform tanpa satu permission layanan publik pun membaca daftar **draft** (nomor darurat belum terverifikasi, `verified_by`, timestamp internal). Daftar lebih terbuka dari detailnya
6. Admin `publish`-only tidak bisa memakai dashboard sama sekali — `view()` menuntut `manage`, padahal halaman detail satu-satunya tempat tombol Terbitkan ada. "Admin verifikasi" hanya bisa menerbitkan lewat panggilan API langsung
7. Parameter query bertipe array → **500 anonim** di 5 endpoint Phase 3 + 3 pra-Phase-3; `/api/directory` tanpa throttle berarti pengisi disk anonim (log dev sudah 6.8MB). Ditutup **satu** helper `QueryParam`, dipakai 7 tempat
8. `ip_hash` tanpa salt (ruang IPv4 4.3 miliar, tabel pelangi penuh bisa dihitung di muka) → `hash_hmac` berkunci
9. `ip_hash` dari jalur web satu nilai untuk semua pengguna — IP klien tidak pernah diteruskan. Ditutup `web/lib/client-ip.ts` di 4 auth handler + jalur laporan + pencarian SSR
10. `Promise.all` membuat 403 kategori menjatuhkan **seluruh** halaman detail bagi admin `publish`-only — persis kasus yang perbaikan nomor 6 seharusnya menutup
11. Slug `darurat` bisa dibuat dan **permanen tak terbuka** (route statis selalu menang atas `[slug]`) → daftar reserved di `PublicServiceSlugService`
12. NUL byte memotong `message` diam-diam — pelapor bisa menyembunyikan isi dari admin

**Catatan proses — dua sabotase yang lolos dengan 351 test tetap hijau** (keduanya sekarang punya test):
- `PublicServicePolicy::view()` → `return true`: nol test membuktikan admin tanpa izin ditolak di detail
- `config/trustedproxy.php` mengabaikan env dan mengembalikan `'*'`: jalur env yang jadi **satu-satunya pengaman production** tidak diuji. Pelajaran yang sama seperti `grace_days` di Phase 2 — nilai yang "hidup di satu tempat" butuh test yang **mengubah** tempat itu, bukan test yang menyuntik nilainya lewat `Config::set`

Test sabotase S1 juga **diubah premisnya**, bukan dibuat hijau: sesudah `viewAny()` dikeraskan, melepas `EnsurePlatformStaff` tidak lagi membuka akses — dan itu hasil yang benar. Yang masih diuji sekarang adalah bahwa guard itu bukan kode mati, dibandingkan lewat **pesan** (middleware vs Policy), bukan lewat angka 403 yang dua-duanya hasilkan.

### Terbukti aman dengan serangan HTTP nyata — jangan diaudit dua kali

Pemisahan `manage` vs `publish` di 8 endpoint admin + 3 endpoint laporan; sumbu entitas ditolak di seluruh `/api/admin/public-service*`; mass assignment (`is_published`, `verified_by`, `last_verified_at`, `slug`, `id`, `ulid`, `search_vector`, `handled_by`, `status`, `admin_note`, `ip_hash`); penulis tunggal termasuk bentuk `Model::where()->update()`; validasi laporan (array/bool/int/null/`[]`, `message` 1001 vs 1000, `issue_type` di luar daftar, `Content-Type: text/plain`, payload 2MB) semua 422 nol 500; injeksi `?q='`, `');--`, `' or 1=1--`, 3000 karakter di dua endpoint; draft 404 lewat slug/ULID/id numerik; oracle laporan (slug draft dan slug tak dikenal dua-duanya 404 di GET maupun POST); open proxy di Route Handler laporan (`..%2F`, `%2e%2e%2f`) → 404; data pelapor nol di daftar/`publish`-only/`plain`/`owner`/log aplikasi/audit log; XSS ke dashboard admin di-escape React; audit log beraktor nol `actor_id: null`.

### Masih terbuka

- **Halaman publik < 2 detik** — butuh staging. Angka dari `localhost` bukan angka
- **`proxy.ts` memanggil API dua kali per request** `/layanan/<slug>` — **terukur 2 panggilan untuk satu request halaman** (bukan lagi dugaan). Endpoint `show` sendiri tidak di-throttle, jadi satu request dari luar = dua ke API tanpa batas. Belum diperbaiki: pilihannya cache pendek slug→kanonik atau throttle `show`, dan keduanya menyentuh jalur publik terpanas — perlu keputusan sadar, bukan tambalan
- **Soft-404**: slug tak dikenal membalas `200` + `<meta robots noindex>`, bukan 404 sungguhan. Ada sejak Phase 1 di profil entitas, Next.js menganggap `noindex` mitigasi resminya. Belum diperbaiki, bukan regresi Phase 3
- **Target sentuh `SiteNav` desktop** lima link 21px — isu lama, sengaja tidak disentuh di Phase 3
- **`web/` nol runner test.** Konsekuensinya mengikat dan harus dinyatakan: `isSameOrigin` di **tujuh** Route Handler tulis — satu-satunya pertahanan CSRF project ini — bisa dihapus tanpa satu test merah. Begitu juga gate `AccessDenied` di halaman admin, redirect 308 `proxy.ts`, dan keputusan "jangan render data pelapor di halaman daftar". Pertahanan sungguhannya tetap API, dan itu benar; tapi "`isSameOrigin` dipasang di setiap handler tulis" adalah **konvensi, bukan invarian** — handler kedelapan yang lupa memanggilnya akan mendarat hijau
- **Butuh VPS, tidak bisa ditutup dari sini**: apakah port API benar-benar tak terjangkau langsung dari internet (ini yang menentukan apakah temuan 2 "kritis" atau "sudah ditutup infrastruktur" — sampai ada yang membuktikan, kode mengasumsikan terjangkau); apakah nginx **menimpa** atau **menambah** `X-Forwarded-For` (menambah berarti temuan 2 tetap hidup walau nilainya benar); `client_max_body_size`; TLS kedua host; scheduler production
- **Provider peta & geolocation (PRD §18 poin 8)** — dua kali ditunda. Tautan keluar berbasis alamat **tidak** menutupnya
