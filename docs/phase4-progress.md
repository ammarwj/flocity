# Phase 4 — Business Features: rencana bertahap & progress

Modul PRD §13 Phase 4: product catalog, service catalog, form builder, article management, advanced gallery, analytics, advertising management.

Ditulis **2026-12-10** oleh `tech-lead`, **sebelum** satu baris kode Phase 4 ada.

Diperbarui **2026-12-10** dengan **enam** keputusan user (§0.0): unggah dokumen formulir dihapus dari scope, iklan dikelola admin manual, garis analitik ditetapkan beserta retensinya, runner test `web/` masuk sebagai Tahap 4b, artikel tidak masuk pencarian internal, dan kiriman formulir hanya boleh dihapus owner tanpa retensi otomatis.

Diperbarui **2026-12-17** dengan **lima** keputusan user tambahan (§0.0g): staf platform tidak pernah menulis konten entitas (**mengubah perilaku Phase 1**), iklan di slot terpisah berlabel "Sponsor", ekspor kiriman dibangun dengan gate owner, Basic nol formulir, dan klik iklan kedaluwarsa dialihkan tanpa dihitung.

### Keadaan per 2026-12-17

**Tahap 1–7 mendarat. Tahap 8 terbuka.**

| | |
|---|---|
| Test API | **713 lulus, 3434 assertion** (angka gabungan Phase 1–4) — diverifikasi user sendiri, bukan dari laporan agent |
| Test web | **109 lulus** (`bun run test` dari `web/`, Vitest) — diverifikasi user sendiri |
| `pint` | PASS |
| Audit `security` independen Tahap 5–7 | **SELESAI** — **lima temuan, nol kritis**, dan **nol perubahan pada kode produksi**: seluruh perbaikannya berupa **test** |

**Nol perubahan kode produksi dari audit adalah hasil yang perlu dibaca dengan benar.** Ia tidak berarti "audit tidak menemukan apa-apa" — ia berarti lima temuannya adalah **test yang tidak ada**, bukan gerbang yang bocor. Itu bentuk temuan yang paling mudah diabaikan dan paling mahal dibiarkan: gerbang yang benar hari ini tanpa test yang menjaganya adalah gerbang yang akan dilepas orang berikutnya tanpa satu test merah. Rinciannya di **Hasil audit Tahap 8**.

Satu temuan (**T4**) **sengaja tidak diperbaiki** karena ia bukan milik kode: ia `devops` + satu baris env, dan verifikasinya butuh VPS. Ia sekarang **langkah deploy yang mengikat** — deploy §13.

Satu modul mendarat **hanya di API**, dan itu bukan kelalaian pencatatan — Tahap 7 belum punya permukaan web sama sekali:

| Yang belum ada di `web/` | Akibatnya |
|---|---|
| `app/admin/iklan/*`, item nav **Iklan** | iklan hanya bisa dikelola lewat HTTP langsung, bukan dari dashboard admin |
| `components/ads/sponsored-slot.tsx`, pemanggilan `GET /api/ads` | **nol slot iklan dirender di halaman mana pun**, jadi acceptance "label ada di HTML hasil server, diuji dari `curl`" **belum bisa diuji** |
| Tombol/halaman ekspor kiriman | ekspor hanya lewat endpoint API; UI-nya belum ada |

**Kelima keputusan scope itu sudah ditulis user sendiri ke checklist Phase 4 `CLAUDE.md`** (unggah dokumen, iklan manual, garis analitik, artikel di luar pencarian internal, hapus kiriman hak owner). Dokumen ini **tidak** mengulangnya sebagai aturan baru — ia merinci cara menegakkannya dan pasangan test pembandingnya. Kalau keduanya terlihat berbeda, `CLAUDE.md` yang menang dan dokumen ini yang salah.

Acceptance criteria `CLAUDE.md` Phase 4 baru **dua baris** — sementara modulnya tujuh. Itu bukan berarti lima modul lain tanpa gerbang: kedua baris itu adalah yang paling mudah dilanggar, sisanya terikat invarian yang sudah ada (paket dinamis, downgrade menyembunyikan, SSR halaman publik, upload WebP, isolasi antarentitas). Rencana ini memetakan keduanya ke test pembanding, lalu menuliskan invarian lain yang mengikat per tahap.

Sumber produk: PRD §2.1, §5.4, §5.5, §6.5–§6.10, §8.8, §9.1, §11.3, §11.4. Sumber skema: `docs/erd.md` §6, §8, §9, §11, §13, §14. Kontrak HTTP: `docs/api-contract.md`. Pelajaran yang mengikat: bagian temuan audit `docs/phase2-progress.md` dan `docs/phase3-progress.md`.

---

## Pelajaran Phase 4

Ini bagian yang paling berharga dari Phase 4, dan ia **bukan** catatan perbaikan. Yang sudah diperbaiki ada di git history; yang di bawah ini adalah **kelas kesalahan** yang akan terulang di Phase 5 kalau tidak dibaca. Tiap poin ditulis sebagai pelajaran: apa polanya, kenapa suite hijau diam, dan apa yang sekarang mengikat.

### Pelajaran 1 — Argumen constructor kedua pada Resource ditempati kunci koleksi

`FormSubmissionResource($resource, bool $detail = false)` dipakai lewat `::collection()`. Laravel `mapInto` mengirim **kunci koleksi** sebagai argumen kedua. Jadi:

- baris indeks `0` → argumen kedua `0` → falsy → bentuk daftar → **benar, kebetulan**
- baris indeks `1` dan seterusnya → argumen kedua `1`, `2`, … → truthy → **bentuk detail**

Artinya endpoint yang kontraknya menjanjikan "daftar tanpa isi kiriman" mengembalikan **nama, email, dan telepon warga** mulai dari baris kedua. Ini bukan kebocoran kolom internal — ini persis data yang acceptance criteria Phase 4 ada untuk melindungi.

**Kenapa 707 test hijau di atasnya**: nol test memeriksa baris **kedua**. Setiap test daftar membuat satu kiriman, mengambil `data[0]`, dan assert bentuknya benar. Baris indeks 0 adalah satu-satunya baris yang kebetulan benar, dan ia satu-satunya yang pernah diperiksa.

**Pola yang sama ditemukan di tempat kedua** — `EntityArticlePublicResource`, `body` artikel penuh di daftar publik — dan ia ditemukan **hanya karena seluruh `app/Http/Resources/` disapu** sesudah temuan pertama. Satu temuan dari kelas ini berarti seluruh kelasnya wajib disapu; memperbaiki yang satu lalu berhenti adalah cara kedua tinggal hidup.

Yang sekarang mengikat:

1. **Bentuk daftar vs detail tidak dipilih lewat argumen posisi.** Dua Resource terpisah (`FormSubmissionListResource`, `FormSubmissionDetailResource`), bukan satu dengan flag. Flag apa pun di constructor Resource adalah jebakan yang menunggu `::collection()`.
2. **Setiap test daftar memakai minimal dua baris.** Test satu baris pada endpoint koleksi tidak menguji bentuk koleksi — ia menguji bentuk baris pertama.

### Pelajaran 2 — Permission yang dibuang dari seeder tidak hilang dari database

`PermissionSeeder` hanya **upsert**. Membuang `entity.forms.submissions.delete` dari daftarnya membuat database **baru** benar, dan database yang **sudah ter-seed** — yaitu production dan setiap dev yang tidak `migrate:fresh` — tetap memilikinya. Izin itu tetap muncul di UI pemberian izin, tetap bisa diberikan owner ke operator, dan **nol pembacanya** (gate hapus kiriman adalah kepemilikan, §0.0f).

Izin yang bisa diberikan tetapi tidak berefek apa pun adalah **UI yang berbohong**, dan itu lebih buruk daripada izin yang tidak ada: owner mengira ia sudah mendelegasikan sesuatu.

Yang sekarang mengikat: **membuang baris dari seeder butuh migration tersendiri.** `2025_01_01_000100_drop_form_submissions_delete_permission.php` ada justru untuk itu. Berlaku untuk permission, feature key, dan setiap baris referensi lain yang seeder-nya upsert. Pelajaran ini sepasang dengan `form_fields_max` Basic (§0.0g-4), yang **belum** punya migration-nya dan karena itu masih hidup di DB dev.

### Pelajaran 3 — Gate yang lolos sabotase tanpa satu test merah

**Enam** gate lolos sabotase: **2 di Tahap 5**, **4 di Tahap 7**. Semuanya ketahuan hanya karena disabotase satu per satu — bukan karena dibaca, bukan karena suite.

Dua yang paling layak dinamai:

- **`AdvertisementPolicy::pause()`** — bisa dikosongkan total, suite hijau. `pause` adalah satu-satunya cara menghentikan iklan yang bermasalah; gate yang tidak dijaga berarti siapa pun yang bisa `manage` bisa menghentikan kampanye orang lain.
- **`is_live` dihitung dari `status`, bukan dari `scopeLive`** — dua penjawab untuk satu pertanyaan "iklan ini tayang?". Keduanya setuju di semua test, karena semua test memakai tanggal yang konsisten dengan statusnya. Selisihnya baru muncul pada iklan `status = 'active'` yang `ends_at`-nya sudah lewat: resolver tidak menayangkannya, dashboard mengatakan ia tayang. Admin yang melihat "tayang" lalu tidak menerima keluhan pengiklan tidak akan pernah tahu.

Yang sekarang mengikat: **setiap ability Policy baru butuh sabotase sendiri**, bukan sabotase satu ability yang dianggap mewakili policy-nya. Dan **status turunan punya satu penjawab**: `is_live` membaca `scopeLive()` yang **sama** dengan resolver slot, bukan menghitung ulang dari kolom.

### Pelajaran 4 — Sabotase yang gagal diam-diam memberi rasa aman palsu

Kesimpulan "gate ini dijaga" hanya sah kalau sabotasenya **benar-benar masuk**. Tiga cara ia gagal diam-diam, ketiganya terjadi di Phase 4:

- **`sed` di macOS** — BSD `sed -i` menuntut argumen sufiks; bentuk GNU lewat tanpa mengubah berkas, lalu suite hijau dibaca sebagai "gate dijaga".
- **Suntikan ke baris yang tidak pernah terbaca** — kode sabotase ditaruh sesudah `return`, atau di cabang yang test-nya tidak lewati. Berkas berubah, perilaku tidak.
- **`find -newermt` mengembalikan kosong padahal berkasnya ada** — dipakai untuk "berkas apa yang baru disentuh", lalu kekosongannya dibaca sebagai "tidak ada yang berubah".

Yang sekarang mengikat: **buktikan sabotase masuk sebelum mempercayai kesimpulannya.** `git diff` sesudah menyuntik, dan satu assert yang membuktikan jalurnya benar-benar dieksekusi. Suite hijau sesudah sabotase punya dua tafsir — "gate tidak dijaga test" dan "sabotase tidak masuk" — dan yang kedua jauh lebih sering.

### Pelajaran 5 — Dua agent berbagi satu database test menghasilkan kegagalan palsu

Satu putaran menghasilkan **138 kegagalan palsu**, plus "tabel tidak ada" dan deadlock. Semuanya hilang begitu database dipisah. Biayanya bukan waktu yang terbuang menjalankan ulang — biayanya adalah **waktu yang terbuang mencari bug yang tidak ada**, dan risiko yang lebih besar: kegagalan nyata yang ikut terkubur di antara 138 yang palsu.

Yang sekarang mengikat: **database test sendiri per agent.** Dua agent yang bekerja paralel tidak pernah berbagi `DB_DATABASE`.

### Pelajaran 6 — Database dev `flocity` terhapus karena `$E` tidak ter-split di zsh

Override `DB_DATABASE` diberikan lewat variabel yang di zsh **tidak** mengalami word splitting seperti di bash. Override-nya karena itu tidak terpakai, dan `migrate:fresh --seed` berjalan pada database **dev yang sungguhan**. Data uji user hilang.

Yang mengikat, dan ini **langkah wajib**, bukan saran: **cetak nama database sebelum menjalankan perintah yang merusak.**

```
docker compose exec -T api php artisan tinker --execute="echo config('database.connections.pgsql.database');"
```

Baca keluarannya, lalu jalankan `migrate:fresh`. Perintah destruktif yang nama targetnya belum pernah dibaca dengan mata adalah perintah yang targetnya ditebak. Dan jangan mengandalkan word splitting untuk menyampaikan env ke perintah panjang — zsh dan bash berbeda di sini, dan perbedaannya mahal justru karena perintahnya tetap berhasil.

### Pelajaran 7 — `php artisan serve` tidak meneruskan `DB_DATABASE` ke child `php -S`-nya

Putaran serangan **pertama** audit Tahap 8 menembak **database dev**, bukan database serangan. Balasannya 404 dan 401 di mana-mana, dan hasil itu terbaca persis seperti **"semuanya aman"**. Auditor menyadarinya dan mengulang dengan env di-inject ke proses `php -S` sendiri, di database `flocity_sec`.

Yang mengikat: **sebelum mempercayai hasil, buktikan alatnya menembak sasaran yang benar.** Satu request yang **harus** berhasil (login yang sah, satu baris yang diketahui ada) dijalankan lebih dulu; kalau ia 401 juga, yang salah alatnya.

Pelajaran ini sepasang dengan 4 dan 6, dan bersama ketiganya ia satu aturan: sabotase yang tidak masuk, `find` yang mengembalikan kosong, dan serangan yang menembak database kosong **semuanya hijau** — dan ketiganya berarti **"belum diuji"**, bukan "aman". Hijau yang berasal dari nol tidak bisa dibedakan dari hijau yang berasal dari pertahanan, kecuali kalau ada yang memaksanya merah lebih dulu.

---

## Status kode nyata — diverifikasi dengan grep 2026-12-10

Jangan merencanakan di atas tabel yang diduga ada. Yang **benar-benar** ada dan dipakai ulang:

| Sudah ada | Berkas | Dipakai Phase 4 untuk |
|---|---|---|
| Penjawab batas paket | `api/app/Support/FeatureResolver.php` | semua gate paket Phase 4. **Tidak** ada resolver kedua |
| Penjawab wewenang | `api/app/Support/PermissionResolver.php` + `PermissionOverrideService` | izin per-anggota untuk katalog, artikel, formulir, analitik |
| Bentuk 403 + `feature` | `api/app/Exceptions/FeatureLimitException.php` | penolakan batas katalog/artikel/formulir |
| Konversi WebP + unggah R2 | `api/app/Services/ImageConversionService.php`, pola di `EntityMediaController::store()` | gambar produk, gambar artikel, gambar iklan |
| Validasi upload 10MB + magic byte | `api/app/Http/Requests/Media/StoreEntityMediaRequest.php` | semua unggahan baru |
| Galeri + `collection` | tabel `entity_media` (`logo`,`cover`,`gallery`,`product`,`article`), `MediaResource` | galeri lanjutan, gambar katalog & artikel |
| Pemotongan tampil saat downgrade | `EntityPublicResource` `->take(FeatureResolver::limit(...))` | **pola**-nya dipakai ulang, tapi pindah ke satu helper — lihat §0.2 |
| Slug stabil + arsip | `EntitySlugService`, tabel `entity_slugs`, redirect 301 di `DirectoryController::show()` | URL artikel bersarang di bawah slug entitas |
| FTS + sanitizer | `api/app/Support/TsQuery.php`, `Entity::scopeMatching()` | **tidak** dipakai Phase 4 — lihat "Sengaja TIDAK dikerjakan" poin 6 |
| Audit log beraktor | `AuditLog::record()` | publikasi artikel, hapus submission, perubahan status iklan |
| Named rate limiter | `AppServiceProvider::registerRateLimiters()` (9 limiter) | limiter baru Phase 4 **wajib bernama**, tidak pernah `throttle:60,1` literal |
| IP klien diteruskan web→API | `web/lib/client-ip.ts` | ingest analitik & submit formulir. Tanpa ini semua pengunjung jadi satu `visitor_hash` |
| JSON-LD aman | `web/lib/json-ld.ts` | structured data artikel |
| CSRF Route Handler | `web/lib/auth/same-origin.ts` | setiap handler tulis baru |
| Sesi server-only | `web/lib/auth/session.ts`, `web/lib/api/authed-client.ts` | halaman dashboard baru |
| Feature key terpasang | `FeatureSeeder` 18 key | `catalog`, `articles`, `custom_forms`, `gallery_max_photos`, `basic_analytics`, `advanced_analytics`, `no_third_party_ads`, `custom_cover`, `custom_cta`, `multi_category` sudah ada — **jangan buat key duplikat** |

Yang **belum ada sama sekali** (nol kecocokan grep di `api/`): tabel dan kode untuk `entity_products`, `entity_services`, `entity_articles`, `entity_forms`, `form_fields`, `form_submissions`, `profile_events`, `daily_analytics`, `search_logs`, `advertisers`, `advertisements`, `advertisement_stats`. Phase 4 **greenfield** untuk tujuh modulnya; yang tidak greenfield adalah gerbangnya.

Di `web/` belum ada: `katalog/`, `artikel/`, `formulir/`, `statistik/` di dashboard entitas, `admin/iklan/`, dan halaman artikel publik. `components/dashboard/gallery-manager.tsx` sudah ada (unggah + hapus), **tanpa** urutkan dan tanpa ubah keterangan.

---

## Prasyarat fase yang masih terbuka — dan mana yang benar-benar memblokir

PRD §16 dan `CLAUDE.md` melarang modul fase berikutnya dikerjakan sebelum fase sekarang lulus. Keadaannya:

| Sisa | Fase | Memblokir Phase 4? |
|---|---|---|
| Halaman publik < 2 detik (butuh staging) | 1 & 3 | **Tidak memblokir logika**, tetapi Phase 4 menambah tiga halaman publik baru (artikel, katalog di profil, slot iklan) yang angkanya juga tidak bisa diukur. Hutangnya bertambah, bukan tertutup |
| nginx + TLS + `client_max_body_size` di server nyata | 1 | **Tidak memblokir Phase 4.** Unggah dokumen dihapus dari scope (§0.0a), jadi batas unggah terbesar Phase 4 tetap 10MB — sama dengan Phase 1/2. Tetap hutang Phase 0 |
| Endpoint menerima undangan (`accepted_at` tidak pernah terisi) | 1 | **Memblokir uji nyata izin per-anggota** untuk `entity.forms.submissions.view`: operator yang diundang tidak pernah jadi anggota aktif, jadi pembanding "operator diberi izin vs tidak" hanya bisa diuji lewat factory, bukan lewat alur sungguhan |
| Snap popup & webhook sungguhan belum pernah end-to-end | 2 | **Tidak memblokir Phase 4.** Iklan dikelola manual (§0.0b), nol jalur uang baru. Prasyarat ini hidup kembali hanya kalau iklan berbayar diputuskan nanti |
| URL notifikasi Midtrans + kredensial SMTP | 2 (`devops`) | Midtrans **tidak** relevan lagi untuk Phase 4 (§0.0b). SMTP menyentuh notifikasi "ada kiriman formulir baru" (pertanyaan terbuka 7) |
| `proxy.ts` dua panggilan API per request | 3 | Phase 4 menambah beban ke jalur publik yang sama. Keputusannya sebaiknya diambil **sebelum** slot iklan menambah panggilan ketiga |
| `web/` nol runner test | 3 | **Ditutup sebagai Tahap 4b** (keputusan user 2026-12-10, §0.0d). Wajib mendarat sebelum Tahap 5 — form builder adalah permukaan klien terbesar project ini, dan satu-satunya pertahanan CSRF-nya (`isSameOrigin`) tidak punya satu test pun |

Yang tidak boleh dilakukan: mencentang acceptance Phase 1/3 karena Phase 4 jalan. Angka dari `localhost` tetap bukan angka.

---

## 0. Keputusan arsitektur yang ditetapkan sebelum kode

### 0.0 Keputusan user 2026-12-10 — enam keputusan, nol blocker sisa

Dicatat eksplisit supaya tidak terlihat terlupa, dan supaya tidak dinegosiasi ulang per tahap.

| Pertanyaan | Jawaban user | Yang tidak lagi menunggu |
|---|---|---|
| Unggah dokumen di formulir? | **Tidak. Dihapus dari scope Phase 4.** Formulir hanya field teks & pilihan | Tahap 5b **dihapus**; `'file'` tidak masuk `CHECK` `form_fields.type` |
| Iklan dijual lewat Midtrans? | **Tidak. Dikelola admin platform manual**, penagihan di luar sistem | Tahap 7 tidak lagi diblokir; nol jalur uang baru |
| Sejauh mana analitik? | **Dasar + rincian per jenis & periode.** Event mentah 90 hari, agregat harian selamanya | Tahap 6; pertentangan PRD §17 ↔ §2.1.C/D ditutup — §0.0c |
| Runner test `web/` sebelum Tahap 5? | **Ya** | Tahap 4b — baru |
| Artikel masuk pencarian internal? | **Tidak.** Pencarian Flo City tetap mencari **entitas** saja | Tahap 3 — nol FTS multi-tabel; §0.0e |
| Siapa boleh menghapus kiriman formulir? | **Hanya owner.** Bukan operator walau berizin, bukan admin platform. Nol retensi otomatis | Tahap 5; §0.0f |

#### 0.0a Unggah dokumen formulir: tidak dikerjakan, dan ini keputusan — bukan pekerjaan tertunda

PRD §6.8 mendaftar "Upload dokumen" sebagai jenis field. Ia **tidak** dibangun di Phase 4. Alasan user: permukaan UU PDP terkecil; ditambah hanya kalau ada permintaan nyata dari pemilik entitas.

Konsekuensi yang mengikat, dan yang dengan sengaja **tetap** tidak ada sesudah keputusan ini:

- `'file'` **tidak** masuk daftar `CHECK` pada `form_fields.type`. Daftar `CHECK` yang memuat nilai yang kodenya belum menangani adalah undangan untuk field yang tersimpan tapi tidak bisa dirender.
- Tidak ada tabel `form_submission_attachments`, tidak ada kolom lampiran di `form_submissions`.
- **Nol permukaan unggah anonim di Phase 4** — melanjutkan keputusan Phase 3 yang sama, dengan alasan yang sama: seluruh invarian unggah (WebP, magic byte, 10MB, R2) harus dipertahankan di jalur yang tidak punya pemilik untuk dimintai pertanggungjawaban.
- Tidak ada presigned URL baru, tidak ada CORS bucket R2 baru, dan `client_max_body_size` nginx **tidak** perlu diubah untuk Phase 4.

Ujilah dengan mengirim field `type: "file"` ke endpoint susunan field → **422**, bukan 500 dan bukan diterima lalu tidak bisa dirender. Pembandingnya `type` yang sah → 200.

#### 0.0b Iklan dikelola manual: nol kolom untuk varian yang belum diputuskan

Admin platform mencatat pengiklan, mengunggah banner, mengatur penempatan, jadwal, dan status. **Nol** penagihan di dalam sistem: tidak ada invoice iklan, tidak ada langganan iklan, tidak ada `order_id` iklan, tidak ada webhook kedua, dan **Midtrans tidak tersentuh sama sekali** oleh modul ini.

Yang mengikat dan mudah dilanggar dengan niat baik: **jangan menyiapkan kolom "untuk nanti"**. Tidak ada `price`, `billing_period`, `invoice_id`, `paid_until`, maupun `status = 'unpaid'` di `advertisements`. Kolom yang ada tanpa penulis dan tanpa pembaca akan diisi setengah oleh orang berikutnya, lalu jadi sumber kebenaran kedua tentang apakah sebuah iklan boleh tayang — sementara satu-satunya jawaban yang sah adalah **tanggal + status** (§0.7).

Kalau nanti iklan dijual lewat Midtrans, itu keputusan baru dengan tahapnya sendiri, audit `security`-nya sendiri, dan prasyarat yang sudah diketahui: Snap + webhook sungguhan harus pernah diuji end-to-end di staging (sisa Phase 2).

Yang **tidak** berubah karena keputusan ini: **label Sponsor/Iklan tetap wajib** (§0.7, acceptance criteria `CLAUDE.md`). Iklan yang tidak dibayar lewat sistem kita tetap iklan bagi pembacanya.

#### 0.0c Garis analitik — ditulis eksplisit supaya tidak dinegosiasi ulang

PRD bertentangan dengan dirinya sendiri: §2.1.C/D menjual "statistik pengunjung lanjutan" dan "analitik lanjutan" ke pelanggan Advance & Premium, sementara §17 menyatakan "advanced analytics" di luar MVP. Keputusan user 2026-12-10 menarik garisnya di sini, dan garis ini **yang menang** untuk seluruh Phase 4:

**Dikerjakan** — ini isi penuh `advanced_analytics`, tidak ada tafsiran lain:
- jumlah kunjungan profil
- pengunjung unik (per hari, §0.6c)
- klik kontak **per jenis**: WhatsApp, telepon, lokasi, katalog, artikel
- kiriman formulir
- **unduh QR Code**
- semuanya **per periode waktu**, dengan panjang periode digerbangi `analytics_history_days`

**Tidak dikerjakan, dan bukan "belum"**: funnel, kohort, atribusi sumber, perbandingan antarentitas, ekspor kejadian mentah, segmentasi pengunjung, dan apa pun yang menuntut mengikuti satu pengunjung lintas hari.

Pembagian gate-nya tetap tiga, dari `plan_features`, nol nama paket: `basic_analytics` → menunya ada dan angka kunjungan tampil; `advanced_analytics` → **rincian per jenis kejadian**; `analytics_history_days` → panjang periode.

**Retensi** (jawaban user, sekaligus menutup `docs/erd.md` §14 poin 6 yang terbuka sejak Phase 0): `profile_events` disimpan **90 hari**, partisi yang lebih tua di-drop; `daily_analytics` disimpan **selamanya** — ia agregat, nol data pribadi. Konsekuensinya: perbandingan tahun-ke-tahun tetap mungkin dari agregat, sementara data yang bisa menunjuk ke satu kunjungan hidup paling lama 90 hari.

Konsekuensi teknis yang ikut tertutup: command `analytics:drop-old-partitions` (harian, idempotent, hanya menyentuh partisi yang **seluruh** rentangnya lebih tua dari 90 hari) masuk Tahap 6 — dan ia satu-satunya jalur yang pernah menghapus data analitik. Tidak ada `DELETE` per baris: menghapus 90 hari kejadian dengan `DELETE` adalah operasi yang mengunci tabel, dan itu persis alasan tabelnya dipartisi.

#### 0.0d Runner test `web/` dipasang sebelum Tahap 5

Sisa Phase 3 yang ditutup sebagai tahap tersendiri: **Tahap 4b**. Alasannya ada di `docs/phase3-progress.md` "Masih terbuka" dan tidak berubah — `isSameOrigin` di tujuh Route Handler tulis adalah satu-satunya pertahanan CSRF project ini dan bisa dihapus tanpa satu test merah. Phase 4 menambah Route Handler tulis baru di setiap tahap web; handler kedelapan yang lupa memanggilnya akan mendarat hijau.

Cakupan minimalnya ditetapkan di Tahap 4b, bukan "test sebanyak mungkin".

#### 0.0e Artikel dapat diindeks Google, tetapi **tidak** masuk pencarian internal

Keputusan user 2026-12-10, menutup pertanyaan terbuka 10. Dua hal yang sering dikira satu, dan di sini sengaja dipisah:

- **Diindeks mesin pencari: ya.** Artikel tetap server-rendered dengan meta lengkap, canonical, Open Graph, structured data, dan masuk `sitemap.xml` (PRD §11.3, §19 poin 4). Tidak ada yang dikurangi dari Tahap 3 soal SEO.
- **Pencarian Flo City: tidak.** Kotak pencarian dan `GET /api/directory` tetap mencari **entitas** saja.

Alasannya produk, bukan teknis: Flo City adalah **direktori dan pusat informasi, bukan portal berita** (PRD §19 poin 1). Pencarian yang mengembalikan artikel bercampur entitas menggeser arti halaman hasil, dan peringkat antarjenis hasil ("artikel ini di atas warung itu, kenapa?") adalah masalah yang belum ada yang meminta untuk diselesaikan. Pencarian multi-jenis tetap **Phase 5** (advanced search, PRD §13).

Konkretnya, yang Tahap 3 **tidak** boleh lakukan:

- tidak menambah `search_vector` ke `entity_articles`, tidak menambah index GIN atau trigram di tabel itu
- tidak menyentuh `entities.search_vector` untuk memasukkan judul/isi artikel
- tidak menambah `orWhereHas('articles')` atau join apa pun ke `Entity::scopeMatching()` dan ke `DirectoryController`
- tidak membuat endpoint pencarian kedua yang menggabungkan hasil

Ujilah dengan **membandingkan**: artikel terbit berjudul kata yang unik dan tidak ada di nama entitas mana pun, dicari lewat `GET /api/directory?q=<kata itu>` → **nol hasil**; pembandingnya nama entitasnya sendiri → **ada**. Dua subjek, satu endpoint. Assert "pencarian entitas masih jalan" saja akan hijau walau artikel ikut terindeks diam-diam — dan assert "artikel tidak muncul" saja akan hijau walau endpoint pencariannya rusak total.

#### 0.0f Kiriman formulir: hanya **owner** yang boleh menghapus, dan nol retensi otomatis

Keputusan user 2026-12-10, menutup pertanyaan terbuka 9. **Ini pengecualian sadar terhadap model izin per-anggota**, dan alasannya ditulis di sini supaya tahap berikutnya tidak "mengonsistenkannya" kembali ke pola umum.

Yang berlaku:

- **Hanya `owner` entitas** yang boleh menghapus kiriman. **Bukan** operator walau diberi izin, dan **bukan** admin platform — termasuk super admin.
- Boleh menghapus **satu-satu atau sekaligus** (pilihan banyak). Keduanya lewat satu jalur dan satu penulis.
- **Nol retensi otomatis.** Tidak ada scheduler, tidak ada job, tidak ada `DELETE` yang berjalan karena waktu. Tidak ada jalur yang menghilangkan data warga tanpa ada yang meminta.

Kenapa ini **tidak** melanggar invarian "wewenang datang dari izin per-anggota, bukan dari nama role": `CLAUDE.md` sendiri menyebut pengecualiannya — "yang boleh memeriksa slug hanya soal **kepemilikan**: hapus entitas, transfer kepemilikan, dan lindungi baris owner". Menghapus korespondensi warga secara permanen berada di kelas yang sama dengan menghapus entitas: ia tidak bisa dibatalkan, tidak punya jejak isi yang bisa dipulihkan, dan orang yang datanya hilang bukan pengguna Flo City yang bisa mengeluh ke dashboard. Maka gate-nya **kepemilikan**, bukan izin — `$member->isRole('owner')`, pola yang sudah dipakai `EntityPolicy::delete()`.

Kenapa **berbeda sengaja** dari analitik yang punya retensi 90 hari (§0.0c): kiriman formulir adalah **korespondensi** — warga menulis sesuatu dan mengharap dibalas; pengelola yang menjawabnya butuh isinya selama percakapan itu hidup, dan Flo City tidak tahu kapan itu selesai. Kejadian analitik tidak dikirim siapa pun ke siapa pun. Membuang korespondensi lewat scheduler berarti Flo City menghapus pesan yang mungkin belum dijawab, dan tidak ada yang akan tahu bahwa itu terjadi.

Konsekuensi yang ikut lahir dan harus dikerjakan di Tahap 5: permission `entity.forms.submissions.delete` **sudah ter-seed di Tahap 1**, dan sesudah keputusan ini ia tidak punya pembaca. Izin yang bisa diberikan owner ke operator tetapi tidak berefek apa pun adalah **UI yang berbohong**, dan itu lebih buruk daripada izin yang tidak ada. Maka ia **dibuang dari `PermissionSeeder` di Tahap 5**, bukan dibiarkan ada "untuk nanti". Membuangnya tidak mencabut apa pun dari owner: lantai `owner` memang seluruh permission entitas, tetapi gate hapusnya kepemilikan, bukan izin itu.

### 0.0g Keputusan user 2026-12-17 — lima, diambil saat tahap berjalan

Keempat yang pertama lahir dari temuan tahap berjalan, bukan dari daftar pertanyaan terbuka. Ditulis di sini supaya tahap berikutnya tidak menegosiasinya ulang.

| Pertanyaan | Jawaban user | Yang berubah |
|---|---|---|
| Staf platform boleh menulis konten entitas? | **Tidak pernah** | **Mengubah perilaku Phase 1** — empat `before()` ditutup |
| Iklan disisipkan di hasil pencarian? | **Tidak. Slot terpisah, label "Sponsor"** | Tahap 7; nol `is_sponsored` di hasil direktori |
| Ekspor kiriman formulir? | **Dibangun** — owner saja, audit log beraktor + jumlah baris | Tahap 5; membalik poin 9 "sengaja TIDAK dikerjakan" |
| Basic dapat formulir? | **Tidak. Nol formulir** | `form_fields_max` dibuang dari Basic |
| Klik iklan sesudah masa tayang habis? | **Dialihkan, tanpa dihitung**, dengan tenggang | `ADS_CLICK_REDIRECT_GRACE_HOURS`, default **24** |

#### 0.0g-1 Staf platform tidak pernah menulis konten entitas — dan ini **mengubah perilaku Phase 1**

Pola `before()` yang meloloskan `hasPlatformPermission('entities.manage')` ke **seluruh** ability ditemukan di **empat** policy: `EntityMediaPolicy`, `EntityCatalogItemPolicy`, `EntityArticlePolicy`, `EntityMemberPolicy`. Keempatnya ditutup.

Yang terberat `EntityMemberPolicy`, dan bentuknya layak ditulis utuh karena ia bukan pelanggaran isolasi biasa: satu akun platform ber-`entities.manage` bisa **mengundang dirinya sendiri** jadi pengelola entitas mana pun. Sesudah undangan itu diterima, ia bukan lagi penyusup — ia anggota yang sah, dengan akses sah ke `form_submissions` warga, dan audit log akan mencatat akses itu sebagai akses yang wajar. Kebocoran yang jejaknya terlihat normal lebih mahal daripada kebocoran yang terlihat sebagai serangan.

`EntityPolicy` dan `EntityVerificationPolicy` **tetap** punya jalur admin platform. Itu moderasi dan verifikasi — dua hal yang memang tugas platform (PRD §3.1, §8.4) — bukan menulis konten atas nama pemilik. Garisnya: platform boleh **menilai** dan **menghentikan**, tidak pernah **menulis**.

**Nol test merah selama lubang ini hidup**, sepanjang Phase 1 sampai Phase 4 Tahap 7. Yang menemukannya audit yang menyerang lewat HTTP.

#### 0.0g-2 Iklan di slot terpisah, label "Sponsor"

Direktori dan pencarian tetap **murni relevansi**. Alasannya PRD §19 poin 9 (kualitas data prioritas): warga yang mencari "puskesmas terdekat" tidak boleh mendapat yang membayar di atas yang benar. PRD §5.5 mengizinkan "penempatan khusus"; user memilih bentuk yang paling sempit dari izin itu.

Konsekuensi yang mengikat: **nol `is_sponsored` di hasil direktori** — diverifikasi, nol kemunculan di `api/app/`. Entitas bersponsor diwujudkan sebagai iklan ber-`target_entity_id` di slot, bukan sebagai baris direktori yang diangkat. Satu kata label, `Advertisement::LABEL = 'Sponsor'`, satu-satunya tempat kata itu ditulis di backend.

#### 0.0g-3 Ekspor kiriman dibangun — membalik keputusan sebelumnya

Dokumen ini sebelumnya menaruh ekspor di "sengaja TIDAK dikerjakan" poin 9 dengan alasan "jalur keluar data pribadi dalam jumlah besar yang butuh keputusan dan audit sendiri". User memutuskannya, dan alasan itu tidak dibatalkan — ia dipenuhi:

- **Gate `owner` saja**, sama dengan hapus kiriman (§0.0f). Bukan `submissions.view`: membaca satu kiriman di layar dan menarik seluruhnya jadi berkas yang bisa dikirim ke mana saja adalah dua tindakan berbeda.
- **Audit log beraktor yang mencatat jumlah baris**, bukan hanya "ekspor dilakukan". Saat insiden, pertanyaannya "berapa banyak yang keluar", dan log yang tidak bisa menjawab itu tidak berguna.
- **Batas ditolak, bukan dipotong**: lebih dari `forms.export_max_rows` membalas **422** yang menyuruh mempersempit rentang. Ekspor yang diam-diam terpotong membuat penerimanya mengira ia punya semuanya.
- Limiter bernama `forms-export`, **5 ekspor per 10 menit**.

Angka 5000 baris dan 5-per-10-menit adalah **usulan agent, belum dikonfirmasi user** — pertanyaan terbuka 11.

#### 0.0g-4 Basic nol formulir — dan `form_fields_max` ikut dibuang

Basic tidak punya `custom_forms`, jadi ia tidak punya formulir sama sekali. `form_fields_max` untuk Basic **dibuang dari `PlanSeeder`**: batas field pada paket yang tidak punya formulir adalah angka tanpa pembaca, dan angka tanpa pembaca akan dibaca orang berikutnya sebagai janji.

**Jebakan deploy yang lahir dari ini, dan ia sudah pernah terjadi bentuknya di Phase 4 (Pelajaran 2):** membuang baris dari seeder **tidak** membuangnya dari database yang sudah ter-seed. `form_fields_max` Basic **masih hidup di DB dev**. Ia tidak berbahaya (nol pembaca karena `custom_forms` Basic tidak ada), tetapi ia terlihat di `/admin/paket` sebagai batas yang berlaku. Terbuka, bukan selesai.

#### 0.0g-5 Klik iklan kedaluwarsa: dialihkan, tidak dihitung

Halaman publik di-cache ISR, jadi slot iklan yang masa tayangnya baru habis masih terlihat sebentar. Tiga pilihan, dan dua di antaranya salah:

| Pilihan | Akibatnya |
|---|---|
| Klik → 404 | pengunjung yang tidak melakukan kesalahan apa pun mendapat halaman mati |
| Klik → dialihkan **dan** dihitung | pengiklan ditagih (nanti) untuk klik di luar masa tayang yang ia bayar |
| **Dialihkan, tidak dihitung, dengan tenggang** | pengunjung mendarat di tujuan; statistik tetap jujur |

`ADS_CLICK_REDIRECT_GRACE_HOURS`, default **24 jam**. Angka 24 adalah **usulan agent, belum dikonfirmasi user** — pertanyaan terbuka 11.

Yang mengikat dan mudah dilanggar: ini **bukan perpanjangan tayang**. `Advertisement::scopeLive()` tidak membaca nilai ini sama sekali — iklan kedaluwarsa tidak muncul kembali di slot mana pun. Satu nilai config, dua pembaca yang terpisah sengaja: `scopeLive()` menjawab "boleh tayang", tenggang menjawab "klik yang sudah terlanjur ada di halaman orang masih boleh mendarat".

### 0.1 Pertanyaan baru Phase 4, dan satu-satunya penjawabnya

| Pertanyaan | Penjawab tunggal | Catatan |
|---|---|---|
| "Berapa item katalog / artikel / formulir boleh entitas ini?" | `FeatureResolver::limit()` / `::enabled()` | **tidak ada** resolver baru. Hanya feature key baru |
| "Apa yang masih tampil ke publik sesudah paket turun?" | `app/Support/PlanVisibleSlice.php` — **baru** | §0.2 |
| "Siapa yang boleh membaca data pengirim formulir?" | `app/Policies/FormSubmissionPolicy.php` + `entity.forms.submissions.view` | §0.5 |
| "Artikel ini boleh tampil ke publik?" | `app/Services/EntityArticlePublishingService.php` — penulis tunggal `entity_articles.status` | §0.4 |
| "Kejadian ini boleh dicatat sebagai kunjungan?" | `app/Services/ProfileEventService.php` — penulis tunggal `profile_events` | §0.6 |
| "Iklan apa yang tayang di slot ini?" | `app/Support/AdSlotResolver.php` — penjawab tunggal pemilihan + pelabelan | §0.7 |
| "Entitas ini bersponsor?" | `AdSlotResolver` yang **sama**, lewat flag `is_sponsored` di response | §0.7 |

Di web, satu pembaca per pertanyaan juga: `web/lib/api/catalog.ts`, `articles.ts`, `forms.ts`, `analytics.ts`, `ads.ts`. Tipe TypeScript ditulis di `web` sebagai cerminan kontrak, **tidak** diturunkan dari berkas PHP (`CLAUDE.md` monorepo).

### 0.2 Downgrade menyembunyikan — dan sekarang ada **empat** koleksi, bukan satu

Invarian `CLAUDE.md` sudah ada. Yang Phase 4 ubah adalah jumlah pembacanya: Phase 1 punya satu pemotongan (`->take()` galeri di `EntityPublicResource`), Phase 4 menambah katalog, artikel, dan formulir. Empat `->take()` yang tersebar di tiga Resource adalah empat pembaca satu aturan, dan selisihnya tidak terlihat sampai ada yang mengeluh.

Maka: `app/Support/PlanVisibleSlice.php`, satu-satunya tempat yang menjawab "dari koleksi ini, berapa baris yang tampil ke publik untuk entitas ini". `EntityPublicResource` memanggilnya untuk galeri juga — pemotongan yang ada sekarang **pindah**, tidak diduplikasi.

Yang mengikat dan sering salah:

- Batas ditegakkan saat **tambah** (403 + `feature`) **dan** saat **tampil** (potong). Dua tempat, satu sumber angka.
- Tidak ada satu pun jalur yang menjalankan `DELETE` sebagai akibat downgrade. Tidak ada `soft delete` otomatis, tidak ada `is_visible` yang ditulis scheduler.
- Urutan potong **deterministik** (`sort_order`, lalu `id`). Tanpa pembanding kedua, item yang `sort_order`-nya sama berpindah urutan tiap request dan "foto ke-31 yang hilang" jadi foto yang berbeda-beda.
- **Pengecualian yang disengaja: `form_submissions` tidak pernah dipotong.** Data pribadi yang sudah dikumpulkan tetap bisa dibaca pengelola berizin walau paketnya turun ke Free. Menyembunyikan data orang dari pengendali datanya sendiri bertentangan dengan kewajiban koreksi & penghapusan (PRD §11.4). Yang dibatasi paket adalah **menerima kiriman baru**, bukan membaca yang lama.

Ujilah dengan **membandingkan** jumlah baris di database dengan jumlah yang tampil di halaman publik, untuk **masing-masing** dari empat koleksi, sesudah downgrade; lalu upgrade lagi dan assert yang tersembunyi kembali muncul. Assert satu koleksi akan hijau walau tiga lainnya memotong dengan angka yang salah. Plus satu test khusus: sesudah downgrade, `form_submissions` tetap **utuh dan terbaca** pengelola berizin.

### 0.3 Gate paket dan gate wewenang adalah dua sumbu — dan Phase 4 menambah keduanya

Nol nama paket di kode. `if ($plan->slug === 'advance')` melanggar PRD §2.2 aturan 4 dan §9.2 aturan 12; yang dibaca selalu feature key.

Feature key yang **sudah terpasang** dan dipakai apa adanya: `catalog`, `articles`, `custom_forms` (limit), `gallery_max_photos` (limit), `basic_analytics`, `advanced_analytics`, `no_third_party_ads`, `custom_cover`, `custom_cta`, `multi_category` (limit).

Feature key **baru** yang diusulkan Phase 4 — bentuknya keputusan teknis, **angkanya keputusan produk** (pertanyaan terbuka 5):

| Key | Tipe | Menjawab |
|---|---|---|
| `catalog_max_items` | limit | berapa produk + layanan boleh tampil |
| `articles_max` | limit | berapa artikel boleh tampil |
| `form_fields_max` | limit | berapa field per formulir (membedakan "formulir sederhana" Basic dari "formulir kustom lanjutan" Premium, PRD §2.1) |
| `analytics_history_days` | limit | periode yang bisa dilihat pemilik (PRD §6.10 "berdasarkan periode waktu") |

`articles` dan `catalog` tetap boolean (ada/tidak), `*_max` yang menentukan berapa. Dua key untuk satu fitur **bukan** duplikasi: boolean menjawab "menu ini ada di dashboard?", limit menjawab "berapa". Paket yang `catalog = false` tidak perlu `catalog_max_items`, dan `FeatureResolver::limit()` sudah mengembalikan `0` untuk key yang tidak punya baris.

Permission **entitas** baru (scope `entity`):

| Slug | Untuk |
|---|---|
| `entity.catalog.manage` | tambah/ubah/hapus produk & layanan |
| `entity.articles.manage` | tulis & ubah artikel (termasuk `draft`) |
| `entity.articles.publish` | **mengubah status jadi `published`** — sengaja terpisah |
| `entity.forms.manage` | merancang formulir dan field-nya |
| `entity.forms.submissions.view` | **membaca data pengirim** — sengaja terpisah |
| ~~`entity.forms.submissions.delete`~~ | **dibuang di Tahap 5** — sesudah keputusan user 2026-12-10 (§0.0f) penghapusan kiriman digerbangi **kepemilikan** (`owner`), bukan izin. Ia ter-seed di Tahap 1 sebelum keputusan itu ada |
| `entity.analytics.view` | membuka statistik entitas |

Permission **platform** baru: `ads.manage` (CRUD pengiklan & iklan), `ads.publish` (mengubah status iklan jadi tayang). Pembagian `manage` vs `publish` sudah terbukti di layanan publik: penyusun dan penerbit adalah dua wewenang, dan di sini penerbit menentukan apa yang dilihat seluruh pengunjung.

Konsekuensi seeder yang harus diterima, bukan "dimudahkan":

- `owner` otomatis dapat semuanya (`PermissionSeeder` memberi lantai `owner` = `array_keys($entityPermissions)`). Itu benar: owner adalah pengendali data entitasnya.
- `operator` lantainya tetap **hanya** `entity.qrcode.view`. Artinya sesudah deploy, **tidak ada satu operator pun** yang bisa membaca data formulir sampai owner memberinya izin satu per satu. Itu default yang benar untuk data pribadi — jangan taruh `submissions.view` di lantai operator.
- `ads.manage`/`ads.publish` **tidak** masuk lantai role `admin`, sama seperti `public_services.*`. Super admin memberikannya per-anggota.

Ujilah dengan **membandingkan** dua anggota ber-role **identik**, satu diberi izin dan satu tidak, pada entitas yang **sama** — untuk `catalog.manage`, `articles.publish`, dan `submissions.view`. Lalu satu lagi dengan `deny` walau role-nya mengizinkan. Test satu anggota akan hijau walau tabel override tidak pernah dibaca.

### 0.4 Artikel: penulis tunggal status, dan slug yang tidak pernah berubah sesudah terbit

`entity_articles.status` (`draft` → `published`) punya satu penulis: `EntityArticlePublishingService`. `status` dan `published_at` **dibuang dari `$fillable`** sejak migration pertama — pelajaran Phase 3 §0.1: `PUT` dengan `status: "published"` menumpang di payload adalah jalur terbit tanpa izin `articles.publish`.

Pemindai statis `ArticleSinglePublisherTest` memindai `api/app/`, dan — pelajaran Phase 2 — **pemindainya wajib punya test pembanding yang membuktikan ia menangkap penulis dalam kedua bentuk**: `$article->status = 'published'; $article->save()` **dan** `EntityArticle::where(...)->update(['status' => 'published'])`. Pemindai tanpa test pembanding sudah pernah dilewati satu baris di `SubscriptionPolicy` sementara 202 test hijau.

**Slug artikel dibuat sekali dan tidak pernah berubah sesudah `published`.** Mengubah judul tidak mengubah slug. Ini pilihan yang **berbeda** dari slug entitas (yang punya tabel arsip `entity_slugs`), dan alasannya ditulis supaya tidak terlihat tidak konsisten:

- URL artikel beredar di WhatsApp dan media sosial — jadi ia **wajib stabil**, persis alasan Phase 3 membatalkan "tidak ada QR berarti tidak perlu arsip".
- Stabilitas bisa dicapai dua cara: arsip slug lama + redirect, atau slug yang tidak pernah berubah. Yang kedua lebih murah dan tidak punya kelas bug "slug dibajak dari arsip entitas lain" yang audit Phase 3 temukan.
- Harganya: artikel yang judulnya salah ketik akan hidup dengan slug yang salah ketik. Itu harga yang murah dibanding tautan mati, dan pemiliknya bisa membuat artikel baru.

URL-nya bersarang di bawah entitas: `flocity.id/<kategori>/<slug-entitas>/artikel/<slug-artikel>`. Konsekuensi yang mengikat: ketika **slug entitas** berubah, URL artikel ikut berubah — dan itu sudah tertangani arsip `entity_slugs` + redirect permanen yang ada, **asal redirect-nya menyalurkan sisa path**, bukan hanya mengarahkan ke akar profil. Itu perubahan pada jalur yang sudah ada, dan ia punya test-nya sendiri (Tahap 3).

### 0.5 `form_submissions` — invarian terberat Phase 4

> **Data formulir hanya untuk pengelola berizin di entitas itu.** (`CLAUDE.md`, PRD §6.8, §11.4)

Ini satu dari dua acceptance criteria Phase 4, dan satu-satunya tempat Flo City menyimpan data pribadi **warga** yang bukan penggunanya sendiri. Yang mengikat:

1. **Nol response publik.** Tidak ada endpoint publik yang membaca kiriman — termasuk hitungannya. "Formulir ini sudah dikirim 12 kali" tidak ditampilkan ke siapa pun kecuali pengelola berizin. Dibuktikan dari `route:list`, bukan dari ingatan.
2. **`POST` membalas konfirmasi tanpa `ulid` kiriman.** Tidak ada pegangan untuk menebak, dan pengirim tidak bisa membaca kembali kirimannya sendiri (tidak ada akun yang mengikatnya).
3. **`entity_id` redundan di baris** (bisa diturunkan lewat `form_id`) — ERD §6 sudah memutuskannya: gate otorisasinya keanggotaan entitas, dan satu join yang lupa di sini adalah kebocoran data pribadi, bukan bug tampilan.
4. **`ip_hash`, bukan IP**, dan ber-salt `hash_hmac` — audit Phase 3 menemukan hash tanpa salt bisa dibalik dengan tabel pelangi penuh ruang IPv4. Dan ia **tidak pernah** keluar di response mana pun, termasuk ke pengelola.
5. **IP yang di-hash harus IP pengunjung**, bukan IP proses Next.js — `web/lib/client-ip.ts` wajib dipakai di jalur submit. Temuan Phase 3 nomor 9 persis ini: satu nilai untuk semua pengguna.
6. **Field `file` tidak ada** — keputusan user 2026-12-10 (§0.0a). Formulir hanya field teks & pilihan, dan Phase 4 melanjutkan nol permukaan unggah anonim yang Phase 3 tetapkan.
7. **Penghapusan**: hard delete + baris audit log beraktor (`form_submission.deleted`), bukan soft delete. Soft delete pada permintaan penghapusan data pribadi berarti datanya masih ada — dan itu kebalikan dari yang diminta UU PDP. **Hanya `owner`** yang boleh menghapus, dan **nol retensi otomatis** — keputusan user 2026-12-10, §0.0f.
8. Serializer kiriman **tidak pernah** mengembalikan seluruh model; `ip_hash` dan `form_id` numerik tidak ada di dalamnya. Daftar kolom terlarang masuk `docs/api-contract.md` §5 dan diuji `FormSubmissionLeakProbeTest`, bentuknya meniru `PublicLeakProbeTest` yang sudah ada.

Pembandingnya di §Tahap 5.

### 0.6 Analitik — tiga jebakan yang sudah bisa diramalkan

**(a) Partisi.** `profile_events` adalah tabel dengan pertumbuhan tercepat di sistem (ERD §9), dipartisi bulanan pada `occurred_at`. Dua konsekuensi teknis yang kalau terlewat baru muncul di production:

- Primary key tabel terpartisi di PostgreSQL **wajib menyertakan kolom partisi** → PK `(id, occurred_at)`, bukan `id`. Model Eloquent-nya karena itu tidak boleh mengandalkan `find($id)`.
- Partisi bulan depan **harus sudah ada sebelum tanggal 1**. Tanpa itu, `INSERT` pertama di bulan baru gagal — tengah malam, tanpa deploy, tanpa perubahan kode. Maka: command `analytics:ensure-partitions` yang membuat partisi **dua bulan ke depan**, dijalankan scheduler harian, idempotent. Ujilah dengan menyisipkan kejadian bertanggal bulan depan **dan** dua bulan depan; assert keduanya masuk. Test yang hanya menyisipkan kejadian hari ini akan hijau selamanya sampai tanggal 1.

**(b) ISR membunuh penghitungan di server.** Halaman profil publik di-cache (ISR) — jadi menghitung kunjungan di dalam render server berarti satu hit cache = nol kunjungan tercatat, dan halaman populer justru paling salah hitung. Keputusan: kunjungan dicatat dari **klien**, oleh komponen daun `"use client"` sekecil mungkin yang mem-`POST` sekali per muat halaman ke Route Handler Next.js, yang meneruskannya ke API bersama IP pengunjung.

Konsekuensi yang harus dinyatakan jujur ke pemilik entitas di dashboard: angka ini **batas bawah**, bukan kebenaran. Pemblokir skrip, JS mati, dan prarender mesin pencari tidak terhitung. Label "perkiraan" di UI bukan hiasan — pemilik warung yang membandingkan angka ini dengan angka platform lain berhak tahu kenapa berbeda.

Yang **tidak** boleh dilakukan untuk mengakalinya: menaikkan `"use client"` ke atas pohon halaman profil. Itu mengubah halaman publik jadi CSR dan melanggar PRD §11.3 + §19 poin 4 — bayaran yang jauh lebih mahal daripada angka kunjungan yang kurang presisi.

**(c) Data pribadi pengunjung.** `visitor_hash` = `hash_hmac` dari IP + user agent + **salt harian**, dan salt-nya tidak disimpan lebih lama dari masa pakainya. Yang tidak pernah disimpan: IP mentah, user agent mentah, `referrer` yang mengandung query string (dipotong ke origin + path), dan apa pun yang bisa mengikat satu kunjungan ke satu orang lintas hari. Konsekuensi yang disengaja: "pengunjung unik" berarti **unik per hari**, dan dua kunjungan di dua hari adalah dua pengunjung unik harian — itu definisi yang harus tertulis di dashboard, bukan diasumsikan pembaca. Definisi ini **berlaku** (keputusan user 2026-12-10 menerima usulan rencana ini); ia juga yang membuat retensi 90 hari bermakna — tanpa kemampuan mengikat kunjungan lintas hari, kejadian yang lebih tua dari itu tidak punya nilai analitik yang hilang saat partisinya di-drop.

Dashboard membaca `daily_analytics` (agregat), **tidak pernah** `profile_events` (ERD §9). Agregasi dari tabel kejadian akan melambat seiring data bertambah, dan pemiliknya hanya akan tahu bahwa halamannya makin lama.

### 0.7 Iklan — label bukan pilihan desain

> **Entitas bersponsor wajib berlabel Sponsor atau Iklan.** (`CLAUDE.md`, PRD §5.5)

Ini acceptance criteria kedua Phase 4. Cara menegakkannya supaya tidak bergantung pada ingatan orang yang menulis halaman berikutnya:

1. **Satu komponen yang menggambar iklan**, `web/components/ads/sponsored-slot.tsx`. Label ada **di dalam** komponen itu, bukan di pemanggil. Slot iklan yang digambar tanpa komponen ini adalah pelanggaran, dan itu yang diperiksa saat review.
2. **API tidak pernah mengirim iklan tanpa penandanya.** `AdSlotResolver` mengembalikan objek yang `label`-nya wajib terisi (`Sponsor` atau `Iklan` — kata finalnya pertanyaan terbuka 4), dan entitas bersponsor di hasil direktori selalu membawa `is_sponsored: true`. Tidak ada bentuk response yang bisa menyatakan "iklan tanpa label".
3. **Label wajib ada di HTML hasil server**, bukan ditambahkan JS sesudah hidrasi. Diuji dengan `curl`, bukan dengan DOM.
4. `no_third_party_ads` (feature key yang **sudah** ada): profil entitas yang paketnya mencakup fitur ini **tidak** menampilkan iklan pihak ketiga. Itu janji berbayar PRD §2.1.B, jadi ia gate paket, dibaca `FeatureResolver::enabled()` — bukan `if` nama paket.
5. **`target_url` divalidasi saat tulis** (`http`/`https` saja, host bukan `flocity.id`) dan endpoint klik **tidak pernah** mengalihkan ke URL dari parameter request. Endpoint kliknya menerima `ulid` iklan, membaca `target_url` dari database, lalu mengalihkan. Open redirect yang menumpang domain `flocity.id` merusak reputasi domain sekaligus memberi penyerang halaman phishing beralamat kita.
6. Impresi & klik diagregasi harian di `advertisement_stats` (`UNIQUE (advertisement_id, date)`), **bukan** satu baris per impresi — ERD §8. Penambahannya lewat `UPDATE … SET impressions = impressions + 1` atau `INSERT … ON CONFLICT DO UPDATE`, tidak pernah baca-lalu-tulis: audit Phase 2 sudah menemukan baca-tanpa-lock menghasilkan hitungan yang salah pada dua request bersamaan.

### 0.8 Bentuk penolakan — pilih satu, konsisten

Melanjutkan `docs/api-contract.md` §4 dan `docs/phase2-progress.md` §0.4. **402 tidak dipakai di mana pun.**

| Keadaan | Jawaban |
|---|---|
| Bukan anggota entitas itu | **403** polos (konteks dashboard) |
| Anggota tanpa izin yang diperlukan | **403** polos, tanpa `feature` |
| Paket tidak mencakup / batas terlampaui | **403** + `{feature, limit}` lewat `FeatureLimitException` |
| Input salah | **422** + field |
| Artikel `draft` diminta anonim | **404**, bukan 403 — sama seperti entitas draft Phase 1 |
| Formulir tidak aktif / paket entitas tidak lagi mencakup formulir | **404** untuk formulirnya, bukan 403 — pengunjung bukan pihak yang perlu tahu alasan bisnisnya |
| Kiriman formulir dibaca tanpa `submissions.view` | **403** polos. **Tidak** 404 — di konteks dashboard, menyamarkan keberadaan data dari anggota entitas yang sah hanya membingungkan |

### 0.9 Halaman publik tetap server-rendered

Artikel, katalog di profil, dan slot iklan adalah permukaan publik → SSR, dan `"use client"` hanya di daun. Yang paling mudah salah di Phase 4: komponen pelacak kunjungan (§0.6b), tombol salin tautan artikel, dan carousel galeri. Ketiganya butuh JS, dan ketiganya **tidak boleh** menarik halamannya jadi CSR.

Verifikasi wajib: `curl` halaman artikel, cari judul + isi + label iklan di output. Shell kosong = SEO gagal tanpa satu error pun.

### 0.10 `bun run start`, bukan `bun run build`

Pelajaran Phase 3 yang berlaku penuh di Phase 4: `build` hijau tidak membuktikan production hidup. Dua nama parameter dinamis berbeda untuk segmen yang sama membuat `bun run start` mati di request pertama, dan `dev` + `build` dua-duanya hijau.

Phase 4 menambah segmen dinamis bersarang paling dalam di project ini (`/[kategori]/[slug]/artikel/[artikelSlug]`) **plus** route handler untuk ingest analitik dan klik iklan. Maka verifikasi web setiap tahap **wajib**: `bun run start` + `curl` tiap route baru + baca log server. Tanpa itu, rilis berikutnya ke VPS gagal boot tanpa satu test merah.

---

## Perubahan ERD yang diperlukan

Sepuluh. Semuanya tabel baru atau tabel yang **masih kosong**, kecuali satu perluasan `CHECK` pada `entity_media`. Catat di `docs/erd.md` §6, §8, §9, §11, §13, §14 saat mendarat.

1. **`entity_catalog_items`** — **menggantikan** `entity_products` + `entity_services` yang ERD §6 rencanakan terpisah. `id`, `ulid`, `entity_id → entities CASCADE`, `type TEXT CHECK ('product','service')`, `name`, `description TEXT NULL`, `price BIGINT NULL`, `price_note TEXT NULL` ("mulai dari", "per porsi"), `is_available BOOLEAN NOT NULL DEFAULT true`, `cta JSONB NULL`, `media_file_id BIGINT NULL → media_files ON DELETE SET NULL`, `sort_order INT`, timestamps. Index `(entity_id, type, sort_order)`.

   **Alasan digabung** (perubahan terhadap ERD §6, bukan kelupaan): keduanya "nama + deskripsi + harga opsional + urutan", berbeda satu kolom. Presedennya `entity_links` yang menggabungkan `entity_contacts` + `entity_social_links` dengan alasan identik (ERD §13). Satu feature key `catalog` sudah menggerbangi keduanya, satu menu "Katalog" di PRD §12.2 sudah menampung keduanya — dua tabel berarti dua jalur kode untuk satu konsep dan dua tempat yang bisa lupa dipotong saat downgrade. Kalau nanti layanan butuh kolom yang produk tidak punya (mis. durasi, jadwal), pemisahan dipertimbangkan ulang lewat migration biasa — arah itu yang murah.

2. **`entity_articles`** — `id`, `ulid`, `entity_id`, `slug CITEXT`, `title`, `excerpt TEXT NULL`, `body TEXT`, `cover_media_id BIGINT NULL → media_files SET NULL`, `status TEXT CHECK ('draft','published')`, `published_at TIMESTAMPTZ NULL`, `created_by BIGINT → users`, timestamps, `deleted_at NULL`. `UNIQUE (entity_id, slug)`, index `(entity_id, status, published_at DESC)`, partial index `(entity_id, published_at DESC) WHERE status = 'published'`.

   `status`/`published_at` **tidak** di `$fillable` (§0.4). `body` disimpan sebagai teks dengan format terbatas — bentuk finalnya ditetapkan Tahap 3 dan **wajib** disanitasi di server, bukan di klien.

3. **`entity_forms`** — `id`, `ulid`, `entity_id`, `slug CITEXT`, `name`, `description TEXT NULL`, `success_message TEXT NULL`, `is_active BOOLEAN`, timestamps. `UNIQUE (entity_id, slug)`.

4. **`form_fields`** — `id`, `ulid`, `form_id → entity_forms CASCADE`, `type TEXT CHECK ('name','email','phone','text','textarea','radio','checkbox','date')`, `label`, `help_text TEXT NULL`, `is_required BOOLEAN`, `options JSONB NULL`, `sort_order INT`, timestamps. Index `(form_id, sort_order)`.

   **`'file'` sengaja TIDAK ada di daftar `CHECK`** — keputusan user 2026-12-10, §0.0a. Bukan ditunda ke tahap lain: Phase 4 tidak punya tahap unggah dokumen sama sekali. Daftar `CHECK` yang memuat nilai yang kodenya belum menangani adalah undangan untuk field yang tersimpan tapi tidak bisa dirender.

   `options` divalidasi bentuknya, bukan diterima apa adanya: array string, maksimal 20 elemen, tiap elemen ≤100 karakter, kunci tak dikenal **ditolak**. Pelajaran Phase 2 Tahap 4 dan Phase 3 Tahap 3: kolom JSONB tanpa batas menerima payload megabyte, dan payload bertipe tak terduga membalas 500 berisi isi perut aplikasi.

5. **`form_submissions`** — `id`, `ulid`, `form_id`, `entity_id` (**redundan, disengaja** — §0.5 poin 3), `data JSONB NOT NULL`, `ip_hash TEXT NULL`, `submitted_at TIMESTAMPTZ`. Index `(entity_id, submitted_at DESC)`, `(form_id, submitted_at DESC)`. Tanpa `updated_at` — append-only; satu-satunya operasi selain `INSERT` adalah `DELETE` atas permintaan penghapusan.

6. **`profile_events`** — `id BIGSERIAL`, `entity_id`, `type TEXT CHECK ('view','whatsapp','phone','location','catalog','article','form','qr_download')`, `occurred_at TIMESTAMPTZ NOT NULL`, `visitor_hash TEXT NULL`, `referrer TEXT NULL`. **PK `(id, occurred_at)`**, `PARTITION BY RANGE (occurred_at)` bulanan, index `(entity_id, occurred_at DESC)` per partisi. Alasan PK gabungan dan partisi bulan depan: §0.6a. Masa simpan **90 hari** lewat drop partisi (§0.0c).

   `type` menambah `'form'` dan `'qr_download'` dibanding ERD §9. Keduanya kejadian yang pemiliknya ingin lihat bersama klik telepon dan WhatsApp, dan keduanya tidak membawa identitas siapa pun.

   **`'qr_download'` berbeda jenis dari yang lain dan itu harus tertulis, bukan disamakan**: ia dicatat dari endpoint QR yang **ber-token** (`GET /api/entities/{ulid}/qr`, Phase 1), jadi aktornya pengelola entitas itu sendiri — bukan pengunjung. Maka `visitor_hash`-nya **NULL** (`nullable`, bukan hash akun pengelola: menyimpan hash pengelola di tabel kejadian pengunjung menciptakan satu lagi pengenal orang yang tidak dibutuhkan siapa pun). Endpoint itu tidak di-ISR, jadi pencatatannya **di server** — pengecualian sah terhadap §0.6b, yang berlaku untuk halaman publik yang di-cache. Dan di UI ia wajib berbunyi **"QR diunduh"**, bukan "QR dipindai": jumlah pemindaian tidak kita ketahui, dan pemilik yang membaca "dipindai" akan menyimpulkan hal yang salah tentang spanduknya.

7. **`daily_analytics`** — `id`, `entity_id`, `date DATE`, `views BIGINT`, `unique_visitors BIGINT`, `whatsapp_clicks`, `phone_clicks`, `location_clicks`, `catalog_clicks`, `article_clicks`, `form_submits`, `qr_downloads`, timestamps. `UNIQUE (entity_id, date)`. Disimpan **selamanya** (§0.0c) — agregat, nol data pribadi.

8. **`advertisers`** — `id`, `ulid`, `name`, `contact JSONB`, `entity_id BIGINT NULL → entities SET NULL`, `is_active BOOLEAN`, timestamps.

9. **`advertisements`** — `id`, `ulid`, `advertiser_id`, `title`, `media_file_id BIGINT NULL`, `target_url TEXT NULL`, `target_entity_id BIGINT NULL → entities SET NULL`, `placement TEXT CHECK (…)`, `starts_at`, `ends_at`, `status TEXT CHECK ('draft','scheduled','active','paused','ended')`, timestamps. Index `(status, starts_at, ends_at)`, `(placement, status)`.

   `target_entity_id` adalah bentuk "entitas bersponsor" PRD §5.5: iklan yang tujuannya profil di dalam Flo City, bukan URL luar. Salah satu dari `target_url`/`target_entity_id` wajib ada, tidak keduanya — ditegakkan aplikasi (`CHECK` lintas-kolom bisa, tapi pesan errornya untuk manusia hidup di Form Request).

   `status` **tidak** di `$fillable`; penulisnya `AdvertisementPublishingService` (`ads.publish`).

   **Nol kolom penagihan** (§0.0b): tidak ada `price`, `billing_period`, `invoice_id`, `paid_until`, dan `status` tidak punya nilai `unpaid`. Iklan dikelola admin manual; penagihannya di luar sistem.

10. **`advertisement_stats`** — `id`, `advertisement_id → advertisements CASCADE`, `date DATE`, `impressions BIGINT NOT NULL DEFAULT 0`, `clicks BIGINT NOT NULL DEFAULT 0`, `UNIQUE (advertisement_id, date)`.

11. **`entity_media.collection`** `CHECK` diperluas dengan `'service'`. Yang ada sekarang: `logo`,`cover`,`gallery`,`product`,`article`. Gambar item katalog bertipe layanan tidak punya nilai yang sah → `CHECK` ditolak di runtime, bukan saat migrate. Alternatifnya memakai `'product'` untuk keduanya; **ditolak**, karena nama kolom yang bohong adalah biaya yang dibayar pembaca berikutnya. Catatan: gambar item katalog boleh juga lewat `entity_catalog_items.media_file_id` langsung — maka `entity_media` dengan `collection = 'product'/'service'` dipakai **hanya** kalau satu item butuh beberapa gambar, dan itu **sengaja tidak** dikerjakan di Phase 4 (satu gambar per item).

Yang **sengaja tidak** ditambahkan, melanjutkan `docs/erd.md` §14:

| Tidak dibuat | Diganti | Kenapa |
|---|---|---|
| `entity_products`, `entity_services` terpisah | `entity_catalog_items` + `type` | perubahan 1 |
| `search_logs` | — | advanced search adalah Phase 5. Mencatat query pencarian sekarang berarti menyimpan data perilaku tanpa pemakai, dan itu kebalikan dari "pembatasan data pribadi yang dikumpulkan" (PRD §11.4) |
| `profile_views` terpisah | `profile_events` + `type='view'` | ERD §13 sudah memutuskannya |
| `advertisement_campaigns`, `advertisement_placements` | kolom di `advertisements` | ERD §8/§13 |
| arsip slug artikel | slug yang tidak pernah berubah | §0.4 |
| `form_submission_attachments`, kolom lampiran, nilai `'file'` | — | **keputusan user 2026-12-10**: unggah dokumen dihapus dari scope Phase 4 (§0.0a). Nol permukaan unggah anonim |
| tabel langganan iklan / invoice iklan / kolom harga di `advertisements` | — | **keputusan user 2026-12-10**: iklan dikelola admin manual (§0.0b). Kolom tanpa penulis dan pembaca jadi sumber kebenaran kedua tentang "boleh tayang" |

---

## Tahap 1 — Fondasi: feature key, permission, `PlanVisibleSlice`

Pemilik: `backend` → `qa`.
Menyentuh: `api/` saja. Tidak mengubah response yang ada → aman untuk web yang sudah ter-deploy.

Tahap terkecil dan tahap yang semua tahap lain bergantung padanya. Dikerjakan sendiri supaya empat tahap berikutnya tidak masing-masing menambahkan feature key dan permission dengan nama yang hampir sama.

**Berkas:**
- `api/database/seeders/FeatureSeeder.php` — empat key baru (§0.3). `upsert` ber-kunci `key` sudah ada; pastikan kolom baru ikut daftar update, kalau tidak nilai production tidak pernah berubah (pelajaran Phase 3 ERD perubahan 1).
- `api/database/seeders/PlanSeeder.php` — nilai `plan_features` untuk key baru. **Angkanya usulan, bukan keputusan**: begitu user menjawab pertanyaan terbuka 5, nilainya diubah lewat dashboard admin **tanpa deploy** — dan itu memang yang Phase 2 Tahap 3 buktikan bisa.
- `api/database/seeders/PermissionSeeder.php` — tujuh permission entitas + dua platform (§0.3). Lantai `operator` **tidak** disentuh; lantai `admin` **tidak** menerima `ads.*`.
- `api/app/Support/PlanVisibleSlice.php` — baru (§0.2).
- `api/app/Http/Resources/EntityPublicResource.php` — pemotongan galeri **pindah** ke `PlanVisibleSlice`. Satu-satunya perubahan pada kode yang sudah ada di tahap ini, dan ia tidak mengubah bentuk response.

**Test pembanding (`qa`):**
- Dua entitas dalam **satu akun** dengan paket berbeda: batas katalog/artikel masing-masing diambil dari entitasnya sendiri. Assert satu entitas akan lolos walau batasnya diambil dari akun (invarian `CLAUDE.md`).
- `PlanVisibleSlice` dengan limit 0, limit < jumlah baris, limit = jumlah baris, limit > jumlah baris. Empat subjek, dan yang ketiga/keempat yang biasanya salah (`take()` yang off-by-one).
- Urutan potong deterministik: dua baris ber-`sort_order` sama, dipanggil 20 kali, hasilnya sama 20 kali.
- Regresi galeri: seluruh test galeri Phase 1/2 (`GalleryDowngradeDisplayEnforcementTest`) tetap hijau sesudah pemotongannya pindah. Kalau ada yang merah, pemindahannya mengubah perilaku — itu temuan, bukan test yang perlu disesuaikan.
- Pemindaian: nol kemunculan `plans.slug`/`plan->name` di seluruh kode Phase 4 yang mendarat. Dijalankan sebagai test statis, dan pemindainya punya test pembanding yang membuktikan ia menangkap bentuk `$plan->slug === 'premium'` **dan** `$plan->name == 'Premium'`.

**Selesai berarti:** `migrate:fresh --seed` exit 0, empat feature key + sembilan permission ada di database, satu-satunya pemotong koleksi publik adalah `PlanVisibleSlice`, dan nol test lama yang merah.

### Hasil Tahap 1 — selesai 2026-12-10 (`backend`)

| | Hasil |
|---|---|
| `composer test` | **373 lulus, 1439 assertion** (angka gabungan Phase 1–4) |
| `./vendor/bin/pint --test` | bersih |
| `migrate:fresh --seed` | exit 0 |
| Migration baru | **nol** — seluruh perubahan ada di seeder dan di `app/Support/` |

Yang mendarat:

- **`api/app/Support/PlanVisibleSlice.php`** — penjawab tunggal "berapa baris koleksi ini yang tampil ke publik". Pemotongan galeri Phase 1 **pindah** ke sana; nol duplikasi, dan `EntityPublicResource` tidak lagi memanggil `->take()` sendiri. Bentuk response **tidak berubah** → nol risiko bagi web yang sudah ter-deploy.
- **4 feature key** (`catalog_max_items`, `articles_max`, `form_fields_max`, `analytics_history_days`) + **9 permission** (7 entitas, 2 platform). Lantai `operator` dan lantai `admin` **tidak** disentuh — sesudah deploy, nol operator dan nol admin yang bisa apa pun dari Phase 4 sampai diberi izin per-anggota. Itu default yang disengaja, bukan kelupaan seeder.
- **`PlanVisibleSliceTest`** dan **`EntityNewPermissionGrantDenyTest`**.

**Dua sabotase terbukti memerahkan test yang tepat** — ini yang membuat Tahap 1 selesai, bukan angka 373:

1. `take($limit)` dimatikan → test pemotongan merah. Tanpa ini, "downgrade menyembunyikan" hanya konvensi.
2. **Tie-break `id` dihapus** dari urutan potong → test merah. Ini sabotase yang paling mudah dikira tidak penting: tanpa pembanding kedua, dua baris ber-`sort_order` sama berpindah urutan tiap request, dan "foto ke-31 yang hilang" jadi foto yang berbeda-beda — gejala yang pemiliknya laporkan sebagai "foto saya kadang hilang kadang muncul", bukan sebagai bug urutan.

**Catatan angka yang belum diselaraskan:** seeder yang ter-commit memakai `catalog_max_items` Premium = **100**, bukan 50 seperti usulan pertama dokumen ini. Tabel usulan di bawah sudah diselaraskan ke 100. Keduanya angka produk sementara yang **bisa diubah admin tanpa deploy** — jadi bukan blocker, dan bukan selisih yang perlu di-migrate. **Pertanyaan terbuka 5 tetap hidup**: seluruh angka batas Phase 4 masih menunggu konfirmasi user.

---

## Tahap 2 — Katalog produk & layanan (modul 1 + 2)

Pemilik: `backend` → `qa` → `frontend` → `qa` → `security` (upload + authz).
Menyentuh: `api/` lalu `web/`. API dulu, web menyusul — **tidak wajib bersamaan**.

Dua modul PRD dikerjakan sebagai satu tahap karena satu tabel dan satu feature key (§ERD perubahan 1).

**Invarian yang mengikat:** gate paket dari `catalog` + `catalog_max_items`, bukan nama paket; isolasi antarentitas lewat Policy; gambar item masuk sebagai WebP ≤10MB di R2; downgrade memotong tampilan, nol `DELETE`; **nol transaksi** — PRD §17 mengeluarkan marketplace dan pembayaran produk UMKM dari MVP, jadi katalog adalah katalog: tidak ada tombol beli, tidak ada keranjang, tidak ada stok, `price` hanya ditampilkan.

**Berkas (api):**
- `…_create_entity_catalog_items_table.php`, `…_add_service_to_entity_media_collection_check.php`.
- `app/Models/EntityCatalogItem.php`, `app/Policies/EntityCatalogItemPolicy.php` (`entity.catalog.manage`).
- `app/Http/Controllers/Api/EntityCatalogController.php` — `index`, `store`, `update`, `destroy`, `reorder`.
- `app/Http/Requests/Catalog/{StoreRequest,UpdateRequest,ReorderRequest}.php`.
- `app/Http/Resources/CatalogItemResource.php` (dashboard) + bagian katalog di `EntityPublicResource` (publik, lewat `PlanVisibleSlice`).
- Unggah gambar item: **pakai ulang** `ImageConversionService` + pola `EntityMediaController::store()`. Jangan tulis jalur unggah kedua; kalau butuh endpoint sendiri, ia memanggil service yang sama dan Form Request yang sama bentuknya.

**Endpoint** (A = butuh token, P = publik):

| | Route |
|---|---|
| A | `GET/POST /api/entities/{ulid}/catalog` |
| A | `PUT/DELETE /api/entities/{ulid}/catalog/{itemUlid}` |
| A | `PUT /api/entities/{ulid}/catalog/reorder` |
| A | `POST /api/entities/{ulid}/catalog/{itemUlid}/image` — `throttle:entity-upload` (limiter **bernama** baru) |
| P | katalog ikut di `GET /api/entities/{slug}/public` — **menambah field**, tidak mengubah yang ada |

**Halaman web:** `web/app/dashboard/entitas/[ulid]/katalog/page.tsx` + `actions.ts` + `form-state.ts` (nilai awal form **di berkas terpisah** — `"use server"` hanya boleh mengekspor fungsi async; sudah terjadi dua kali). Bagian katalog di halaman profil publik `web/app/[kategori]/[slug]/page.tsx`, server-rendered. `components/dashboard/catalog-manager.tsx`, `components/entity/catalog-list.tsx`. Panggil skill `design-system` sebelum menulis komponen; jalankan `unslop` sebelum melaporkan selesai.

**Test pembanding (`qa`):**
- Paket mencakup `catalog` **vs** tidak: 403 + `feature` **vs** 201. Dua entitas, satu akun, paket berbeda.
- Batas `catalog_max_items`: item ke-N **vs** ke-N+1 → 201 vs 403 + `{feature, limit}`. Pembandingnya penting: assert 403 saja akan hijau walau gate-nya menolak karena alasan lain (mis. izin).
- Owner **vs** anggota tanpa `entity.catalog.manage`, role **identik** salah satunya diberi izin → 200 vs 403 polos (tanpa `feature`).
- Akun A mengirim `{ulid}` entitas milik akun B **vs** entitasnya sendiri → 403 vs 200.
- Downgrade: hitung baris di DB **vs** jumlah di response publik; objek R2 masih ada; upgrade lagi → item kembali muncul.
- Unggah: PNG 9MB → objek R2 **berformat WebP dan lebih kecil**; 11MB → 422; SVG → 422; ekstensi bohong → 422. Pakai ulang bentuk `UploadLimitBypassProbeTest` + `R2RealUploadProbeTest`.
- `price` bertipe array / string / negatif → 422, **bukan** 500 (pelajaran Phase 2: 500 pada input yang penyerang kendalikan membocorkan isi perut aplikasi).
- Kebocoran: `entity_id` numerik, `media_file_id`, `created_at` internal tidak ada di response publik.
- Item entitas **draft** tidak muncul di mana pun untuk anonim (entitasnya belum terbit → profilnya 404, dan katalognya tidak punya jalur lain).

### Hasil Tahap 2 — mendarat (api + web)

| | |
|---|---|
| Berkas test | `EntityCatalogTest` (22 metode), `EntityResourceCatalogArticleFlagsTest` (2, bersama Tahap 3), bagian katalog `Phase4CatalogArticleSecurityTest` (21 metode, bersama Tahap 3) |
| Migration | `…_000096_create_entity_catalog_items_table`, `…_000097_add_service_to_entity_media_collection_check` |

Yang mendarat sesuai rencana: satu tabel `entity_catalog_items` dengan `type` (bukan dua tabel — ERD perubahan 1), `EntityCatalogItemPolicy`, lima aksi controller + unggah gambar lewat `ImageConversionService` yang **sudah ada** (nol jalur unggah kedua), katalog ikut di `EntityPublicResource` lewat `PlanVisibleSlice`, dashboard `web/app/dashboard/entitas/[ulid]/katalog/`, dan `components/entity/catalog-list.tsx` di profil publik.

Flag turunan yang lahir di tahap ini: `can_manage_catalog`, `catalog_limit`, `catalog_used` di `EntityResource`. Hanya **menambah** field.

**Yang ditemukan sesudahnya, bukan di tahap ini:** `EntityCatalogItemPolicy` adalah salah satu dari empat policy ber-`before()` yang meloloskan staf platform menulis konten entitas (§0.0g-1). Tahap 2 mendarat dengan lubang itu, dan nol test merah sepanjang tiga tahap berikutnya.

---

## Tahap 3 — Artikel & publikasi (modul 4)

Pemilik: `backend` → `qa` → `frontend` → `qa`.
Menyentuh: `api/` lalu `web/`. API dulu.

**Invarian yang mengikat:** penulis tunggal `status` (§0.4); `manage` ≠ `publish`; slug tidak pernah berubah sesudah terbit; **artikel tidak masuk pencarian internal** (§0.0e — nol `search_vector` di `entity_articles`, nol sentuhan pada `Entity::scopeMatching()`, nol endpoint pencarian kedua); halaman artikel **server-rendered** dengan meta title, description, Open Graph, canonical, sitemap, dan structured data (PRD §11.3); JSON-LD lewat `web/lib/json-ld.ts` — `JSON.stringify` tidak meng-escape `<`, dan XSS di origin `flocity.id` mematikan seluruh pertahanan CSRF project ini.

**Yang paling mudah salah di tahap ini:** `body` artikel adalah **teks dari pemilik entitas mana pun yang mendaftar sendiri** — sama kelas penyerang dengan varian XSS terberat yang audit Phase 3 temukan di profil entitas. Maka: format `body` dibatasi dan **disanitasi di server** (daftar-putih tag, bukan daftar-hitam), bukan dipercaya karena "pemilik entitas kan sudah login". Sanitasi di klien tidak menggantikan ini — klien bisa berbohong, dan HTML yang sudah tersimpan akan dirender ulang oleh pembaca berikutnya.

**Berkas (api):** migration `entity_articles`; `EntityArticle` (dengan `status`/`published_at` **di luar** `$fillable`); `EntityArticlePolicy` (`manage` vs `publish`); `EntityArticlePublishingService` (penulis tunggal); `EntityArticleSlugService` (slug sekali, pakai pola `EntitySlugService` — jangan tulis slugifier baru); `EntityArticleController` (dashboard) + bagian publik di `DirectoryController` atau controller artikel publik tersendiri; Resource dashboard dan Resource publik **terpisah** (dua Resource, bukan satu dengan `if`).

**Endpoint:**

| | Route |
|---|---|
| A | `GET/POST /api/entities/{ulid}/articles` |
| A | `PUT/DELETE /api/entities/{ulid}/articles/{articleUlid}` |
| A | `POST /api/entities/{ulid}/articles/{articleUlid}/publish` — izin `entity.articles.publish` |
| A | `POST /api/entities/{ulid}/articles/{articleUlid}/unpublish` |
| P | `GET /api/entities/{slug}/articles` — hanya `published`, berhalaman |
| P | `GET /api/entities/{slug}/articles/{articleSlug}` — 404 kalau `draft` |

**Halaman web:** `web/app/[kategori]/[slug]/artikel/[artikelSlug]/page.tsx` (publik, SSR, `<Suspense>` seperti `app/direktori` — **bukan** `instant = false`, itu untuk halaman di balik login), daftar artikel di profil, `web/app/dashboard/entitas/[ulid]/artikel/*`. `web/app/sitemap.ts` menambahkan artikel terbit + tag cache baru.

**Satu perubahan pada jalur yang sudah ada:** redirect slug entitas lama **wajib menyalurkan sisa path**. `/<kategori>/<slug-lama>/artikel/<artikel>` harus mendarat di `/<kategori>/<slug-baru>/artikel/<artikel>`, bukan di akar profil. Ini jalur Phase 1 yang Phase 4 perluas pemakaiannya, dan ia tidak punya test untuk bentuk bersarang.

**Test pembanding (`qa`):**
- `ArticleSinglePublisherTest` — pemindai statis **plus** test yang membuktikan pemindainya menangkap `$article->status = …; save()` **dan** `EntityArticle::where(…)->update([...])`.
- Anggota ber-`articles.manage` **vs** ber-`articles.publish`, role **identik**, artikel **sama**: yang pertama bisa `update` tapi 403 di `publish`; yang kedua kebalikannya.
- `PUT` dengan `status: "published"` dan `published_at` menumpang di payload → tidak tertulis. Pembandingnya jalur `publish` sah.
- Artikel `draft` diminta anonim → **404**; artikel terbit → 200. Dan draft **tidak** muncul di `GET /api/entities/{slug}/articles`.
- Slug stabil: terbitkan, lalu **ubah judul**, lalu buka URL lama → tetap 200 dengan artikel yang sama, dan slug di response **tidak berubah**. Assert "artikel bisa diubah" saja akan hijau walau slug-nya ikut berganti dan tautannya mati.
- Slug entitas berubah: `curl -I /<kategori>/<slug-lama>/artikel/<artikel>` → 308 ke slug entitas baru **dengan path artikel utuh**, **vs** slug baru → 200. Dua subjek.
- XSS: `body` berisi `<script>`, `</script>` di dalam judul, `javascript:` di tautan, dan `<img onerror=…>` → tidak tereksekusi di HTML hasil server, dan JSON-LD tidak tertutup lebih awal. Diuji dari **output `curl`**, bukan dari DOM.
- Batas `articles_max` + downgrade: hitung baris **vs** jumlah tampil publik; upgrade → kembali.
- SEO: `curl` halaman artikel memuat judul, isi, canonical, dan `og:` — pre-hydration. Dan artikel terbit ada di `sitemap.xml`.
- **Tidak di pencarian internal** (§0.0e): artikel terbit berjudul kata unik yang tidak ada di nama entitas mana pun, dicari lewat `GET /api/directory?q=<kata itu>` → **nol hasil**; pembandingnya nama entitasnya sendiri → **ada**. Dua subjek, satu endpoint. Plus pemeriksaan skema: nol kolom `search_vector` dan nol index GIN/trigram di `entity_articles`, dibaca dari `information_schema` — bukan dari ingatan, dan bukan dari diff migration.

### Hasil Tahap 3 — mendarat (api + web)

| | |
|---|---|
| Berkas test | `EntityArticleTest` (23 metode), `ArticleSinglePublisherTest` (6), bagian artikel `Phase4CatalogArticleSecurityTest` |
| Migration | `…_000098_create_entity_articles_table` |

Yang mendarat: `EntityArticlePublishingService` sebagai penulis tunggal `status` (`status`/`published_at` di luar `$fillable`), `EntityArticleSlugService` (slug sekali, tidak pernah berubah sesudah terbit — §0.4), `EntityArticlePolicy` dengan `manage` ≠ `publish`, dan **tiga** Resource terpisah: `EntityArticleResource` (dashboard), `EntityArticlePublicResource` (daftar publik), `EntityArticleFullPublicResource` (detail publik).

**Tiga Resource, bukan dua, dan itu akibat langsung Pelajaran 1.** Rencana menulis "dua Resource, bukan satu dengan `if`"; kenyataannya daftar publik dan detail publik juga butuh Resource masing-masing, karena `EntityArticlePublicResource` ternyata mengirim `body` artikel **penuh** di daftar lewat pola argumen posisi yang sama dengan `FormSubmissionResource`. Bukan data pribadi, jadi bobotnya berbeda — tetapi kelas kesalahannya identik, dan ia ditemukan hanya karena seluruh folder Resource disapu.

Sanitasi `body` di server lewat `config/purify.php` (daftar-putih tag), bukan di klien. JSON-LD lewat `web/lib/json-ld.ts` yang sudah ada.

Route publik artikel **bersarang di bawah `/public`**, bukan `/entities/{slug}/articles` — `routes/api.php` mencatat alasannya: Laravel akan mencocokkan `{ulid}` dashboard lebih dulu, jadi dua bentuk yang terlihat mirip akan bertabrakan. Ini perbedaan dari tabel endpoint rencana di atas, dan yang benar adalah yang di `routes/api.php`.

Halaman web: `/[kategori]/[slug]/artikel/` + `/[kategori]/[slug]/artikel/[artikelSlug]/`, SSR, plus dashboard `artikel/`. `sitemap.ts` menyertakan artikel terbit.

---

## Tahap 4 — Galeri lanjutan (modul 5)

Pemilik: `backend` → `qa` → `frontend` → `qa`.
Menyentuh: `api/` lalu `web/`. Tahap terkecil sesudah Tahap 1.

Phase 1 sudah punya unggah, hapus, dan batas paket. Yang **belum** ada dan PRD §6.5 minta: **mengatur urutan foto** dan **mengubah keterangan**. Plus `custom_cover` (feature key sudah ada) sebagai gate cover profil.

**Invarian yang mengikat:** batas tetap `gallery_max_photos` dari `plan_features`; cover digerbangi `custom_cover` lewat `FeatureResolver::enabled()`; urutan yang disimpan menentukan urutan yang **tampil**, dan pemotongan saat downgrade memakai urutan itu — artinya pemilik yang menurunkan paket bisa **memilih** foto mana yang tetap tampil dengan mengurutkannya, dan itu perilaku yang benar serta harus dikatakan di UI.

**Berkas:** `PUT /api/entities/{ulid}/media/reorder`, `PUT /api/entities/{ulid}/media/{mediaUlid}` (keterangan), gate cover di `StoreEntityMediaRequest`/controller. Web: `components/dashboard/gallery-manager.tsx` diperluas (urutkan + keterangan), motion lewat **motion.dev** — bukan CSS keyframes lepas, bukan library ketiga.

**Test pembanding (`qa`):**
- Urutkan, lalu baca response publik: urutannya mengikuti, dan **sesudah downgrade** foto yang tampil adalah N pertama **menurut urutan baru** — bukan N pertama menurut `id`. Pembandingnya: urutan diubah lalu dibandingkan dengan sebelum diubah. Assert "berhasil diurutkan" saja tidak menguji apa pun di sisi publik.
- `custom_cover` tidak dicakup paket **vs** dicakup → 403 + `feature` vs 201, pada entitas berbeda dalam satu akun.
- Reorder yang menyertakan `mediaUlid` milik **entitas lain** → ditolak, dan nol baris entitas lain yang berubah. Ini bentuk IDOR yang paling mudah lolos di endpoint reorder, karena payloadnya daftar id.
- Keterangan 501 karakter → 422; 500 → 200. Dan keterangan bertipe array → 422, bukan 500.
- Keterangan berisi `<script>` → di-escape di halaman publik (diuji dari `curl`).

### Hasil Tahap 4 — mendarat (api + web)

| | |
|---|---|
| Berkas test | `EntityMediaAdvancedGalleryTest` (16 metode) |
| Migration | **nol** — `entity_media` sudah punya `sort_order` dan `caption` sejak Phase 1 |

Yang mendarat: `PUT /api/entities/{ulid}/media/reorder`, `PUT /api/entities/{ulid}/media/{mediaUlid}` (keterangan), gate cover lewat `custom_cover`, dan `components/dashboard/gallery-manager.tsx` diperluas dengan urutkan + ubah keterangan (motion lewat motion.dev).

Yang paling layak dicatat dari tahap ini: **urutan yang disimpan menentukan foto mana yang bertahan sesudah downgrade.** Pemilik yang menurunkan paket bisa **memilih** foto mana yang tetap tampil dengan mengurutkannya. Itu perilaku yang benar dan ia dikatakan di UI — tetapi ia juga berarti `PlanVisibleSlice` dan `reorder` adalah sepasang: mengubah urutan pemotongan tanpa memikirkan reorder (atau sebaliknya) mengubah foto siapa yang hilang.

**`EntityMediaPolicy` adalah salah satu dari empat `before()`** (§0.0g-1). Tahap 4 mendarat dengan lubang itu.

---

## Tahap 4b — Runner test `web/` (keputusan user 2026-12-10)

Pemilik: `qa` (bersama `frontend` untuk penataan berkasnya).
Menyentuh: `web/` saja. **Wajib mendarat sebelum Tahap 5 dimulai.**

Bukan modul PRD. Ia menutup sisa Phase 3 yang Phase 4 jadikan mahal: `web/` tidak punya runner test sama sekali, sementara Phase 4 menambah Route Handler tulis di hampir setiap tahap web. Lihat §0.0d.

**Cakupan minimal — tiga hal, bukan "test sebanyak mungkin":**

1. **`isSameOrigin` di ketujuh Route Handler tulis yang sudah ada.** Tiga subjek per handler: tanpa header `Origin` → **403** (hilang **ditolak**, bukan diloloskan), origin penyerang → 403, origin benar → lolos ke API. Yang diuji adalah gerbangnya, bukan isi responsnya. Sabotase wajib: hapus pemanggilannya dari **satu** handler → test handler itu merah, test enam lainnya tetap hijau. Kalau menghapusnya dari satu handler memerahkan tujuh test, test-nya menguji helper-nya, bukan pemasangannya — dan itu persis kelas kesalahan yang tahap ini ada untuk mencegah.
2. **Gate `AccessDenied` halaman admin.** Akun non-staf membuka halaman admin → "tidak berhak" **dan nol data**. Pembandingnya akun berizin pada halaman yang sama → data tampil. Assert "muncul tulisan tidak berhak" saja akan hijau walau datanya ikut dirender di bawahnya.
3. **Redirect 308 `proxy.ts`.** Slug lama → 308 ke slug kanonik; slug kanonik → 200. Dua subjek.

**Yang sengaja TIDAK dikerjakan di tahap ini:** test komponen visual, snapshot DOM, dan end-to-end browser. Pengukuran CDP yang sudah dipakai sejak Phase 1 tetap jadi cara memverifikasi tampilan — tahap ini hanya menutup **gerbang** yang tidak punya penjaga. Menambah e2e sekaligus berarti menambah dependensi besar dan waktu CI untuk tiga hal yang bisa diuji tanpa browser.

**Yang mengikat untuk tahap-tahap sesudahnya:** setiap Route Handler tulis baru di Tahap 5, 6, dan 7 **wajib datang bersama test `isSameOrigin`-nya sendiri**. Sesudah Tahap 4b, "handler kedelapan yang lupa memanggilnya mendarat hijau" berhenti jadi alasan yang bisa dipakai.

**Selesai berarti:** satu perintah menjalankan test `web/`, ia terpasang di `package.json`, ketiga cakupan di atas hijau, dan **satu sabotase per cakupan terbukti memerahkan test yang tepat**. Runner yang hijau tanpa pernah dibuktikan bisa merah tidak menutup apa pun.

### Hasil Tahap 4b — mendarat 2026-12-11

| | |
|---|---|
| Runner | **Vitest**, `bun run test` dari `web/` |
| Berkas test | `tests/api/same-origin.test.ts`, `tests/api/same-origin-coverage.test.ts`, `tests/api/forms-analytics.test.ts`, `tests/admin/access-denied.test.ts`, `tests/proxy.test.ts` |
| Jumlah | **109 test lulus** per 2026-12-17 (tumbuh dari 71 saat tahap ini mendarat, karena Tahap 5–6 menambah handler dan test-nya ikut) |

Ketiga cakupan minimal tertutup. **Sabotase yang membuat tahap ini selesai**, dan bentuknya penting: mencabut `isSameOrigin` dari **satu** handler memerahkan **2 test yang menyebut handler itu**, bukan semuanya. Kalau ia memerahkan semuanya, yang diuji adalah helper-nya dan bukan pemasangannya — dan itu persis kelas kesalahan yang tahap ini ada untuk mencegah.

**Dan ia tetap gagal menutupnya** — temuan audit **T3**. Daftar kasus ditulis **tangan**, jadi ia menjaga apa yang diingat manusia: **handler tulis ke-27 mendarat hijau** karena namanya tidak pernah masuk daftar. Ditutup dengan test cakupan yang membaca **disk** dan menuntut setiap handler tulis di sana punya kasusnya.

Angka tercatat sesudah penutupan: **29 berkas `route.ts`, 26 method tulis, semuanya memanggil `isSameOrigin`.** Tiga GET murni sengaja tanpa gerbang: `qr`, `invoices/{ulid}`, `invoices/{ulid}/pdf`.

Pelajaran yang berlaku penuh untuk Phase 5, dan ia lebih tajam daripada yang tahap ini rencanakan: **memasang runner test tidak mengubah konvensi jadi invarian — yang mengubahnya adalah test yang daftarnya dibaca dari disk, bukan diketik.** Sepanjang Tahap 5–7, "setiap handler tulis memanggil `isSameOrigin`" tetap konvensi walau runner-nya sudah ada.

---

## Tahap 5 — Form builder & kiriman formulir (modul 3)

Pemilik: `backend` → `qa` → `frontend` → `qa` → **`security` wajib** (data pribadi + permukaan anonim).
Menyentuh: `api/` lalu `web/`.

Tahap paling berisiko di Phase 4: ia satu-satunya yang menyimpan data pribadi **warga**, dan permukaan kirimnya anonim. Seluruh §0.5 berlaku sebagai syarat, bukan sebagai saran.

**Invarian tambahan tahap ini:**
- **Jumlah formulir** dibatasi `custom_forms`; **jumlah field** dibatasi `form_fields_max`. Dua angka, dua gate, keduanya dari `plan_features`.
- **`type` field adalah daftar tertutup**, divalidasi `in:` terhadap `CHECK` database. Bukan teks bebas, dan **tanpa `'file'`** — keputusan user 2026-12-10 (§0.0a), bukan penundaan ke tahap lain.
- Formulir yang entitasnya **tidak lagi** mencakup `custom_forms` sesudah downgrade: **tidak menerima kiriman baru** (404 di endpoint submit) tetapi kiriman lamanya tetap terbaca pengelola berizin (§0.2 pengecualian).
- **Rate limit per IP** pada submit lewat limiter **bernama** (`forms-submit`), dan IP-nya IP pengunjung lewat `web/lib/client-ip.ts`. Temuan Phase 3 nomor 2 dan 9 berlaku penuh: tanpa keduanya, batasnya terasa global dan hash-nya satu nilai untuk semua orang.
- **Batas payload ditegakkan server**, bukan dipotong diam-diam: tiap nilai teks ≤2000 karakter, `data` total ≤16KB, jumlah key = jumlah field formulir (key tak dikenal **ditolak**, bukan disimpan). `payment_webhooks` menerima payload megabyte dari siapa pun sampai audit menemukannya — tabel ini punya bentuk risiko yang sama.
- **NUL byte ditolak**, tidak dipotong. Pelajaran Phase 3 temuan 12: pemotongan diam-diam membuat pengirim bisa menyembunyikan isi dari pembacanya.
- Tidak ada CAPTCHA (dependensi pihak ketiga di halaman publik). Rate limit + daftar tertutup + batas panjang dulu; kalau spam nyata muncul, itu keputusan baru dengan data di tangan.

**Berkas (api):** migration `entity_forms`, `form_fields`, `form_submissions`; model + `EntityFormPolicy` (`forms.manage`) + `FormSubmissionPolicy` (`view` → izin `submissions.view`; `delete` → **kepemilikan** `$member->isRole('owner')`, pola `EntityPolicy::delete()`); `FormSubmissionService` (penulis tunggal, penghitung `ip_hash`, dan satu-satunya penghapus — satu-satu maupun sekaligus lewat jalur yang sama); **`PermissionSeeder` membuang `entity.forms.submissions.delete`** (§0.0f: izin yang bisa diberikan tapi tidak berefek adalah UI yang berbohong — ia ter-seed di Tahap 1 sebelum keputusan ini ada); controller dashboard (`forms` CRUD + `submissions` index/show/destroy/export) dan controller publik (`show` formulir + `store` kiriman); Resource **tanpa** Resource publik untuk kiriman — tidak ada response publik yang membacanya.

**Endpoint:**

| | Route |
|---|---|
| A | `GET/POST /api/entities/{ulid}/forms`, `PUT/DELETE …/forms/{formUlid}` |
| A | `PUT …/forms/{formUlid}/fields` — satu panggilan untuk seluruh susunan field (bukan CRUD per field: susunan formulir adalah satu keputusan, dan dua request yang setengah jadi meninggalkan formulir yang tidak bisa dirender) |
| A | `GET …/forms/{formUlid}/submissions` — izin `submissions.view` |
| A | `GET /api/submissions/{ulid}` — izin sama, isolasi dari `entity_id` baris |
| A | `DELETE /api/submissions/{ulid}` — **gate kepemilikan `owner`** (§0.0f), bukan izin + audit log beraktor |
| A | `DELETE /api/entities/{ulid}/forms/{formUlid}/submissions` — hapus sekaligus (daftar `ulid` di body), gate dan penulis **sama** dengan baris di atas |
| P | `GET /api/entities/{slug}/forms/{formSlug}` — susunan field saja, **nol** data kiriman |
| P | `POST /api/entities/{slug}/forms/{formSlug}/submissions` — `throttle:forms-submit` |

**Halaman web:** `web/app/dashboard/entitas/[ulid]/formulir/*` (perancang formulir, daftar kiriman, detail kiriman), formulir publik di halaman profil entitas. `isSameOrigin` di **setiap** Route Handler tulis baru; `Origin` yang hilang **ditolak**. Nilai awal form di `form-state.ts` terpisah.

**Catatan yang wajib dibaca sebelum menulis halaman daftar kiriman:** jangan merender data pelapor/pengirim di halaman daftar kalau tidak perlu — keputusan yang sama sudah diambil untuk laporan warga Phase 3, dan `web/` tidak punya test yang menjaganya.

**Test pembanding (`qa`):**
- **Empat subjek, satu endpoint** untuk baca kiriman: anonim → 401; anggota entitas **tanpa** `submissions.view` → 403; anggota **dengan** izin, role identik dengan yang pertama → 200; anggota **entitas lain** → 403. Ini pembanding yang menjawab acceptance criteria pertama Phase 4.
- `deny` walau role mengizinkan → 403. Test satu anggota akan hijau walau tabel override tidak pernah dibaca.
- **Super admin platform** membuka kiriman entitas orang lain → **403**. Dua sumbu role terpisah: staf platform bukan pengelola entitas. Ini pembanding yang paling mudah lupa dan paling mahal kalau salah.
- `FormSubmissionLeakProbeTest`: `data`, `ip_hash`, `form_id` numerik, `entity_id` numerik **tidak** ada di response publik formulir, **tidak** di profil entitas, dan **tidak** di HTML hasil server halaman profil. Tiga tempat.
- Submit anonim → 201 tanpa `ulid` di body. Lalu coba tebak `ulid` kiriman berurutan → 403/404, bukan 200.
- Rate limit lewat HTTP nyata: N+1 submit dari satu klien → 429, **vs** klien kedua yang masih 201 — itu yang membuktikan batasnya per pengirim, bukan global.
- Validasi: nilai bertipe array/objek/null, key tak dikenal, field wajib kosong, 2001 karakter vs 2000, NUL byte, `Content-Type: text/plain`, payload 2MB → semuanya 422, **nol 500**.
- `in:` field type: tipe di luar daftar → 422. Dan `'file'` → **422** (§0.0a) — bukan 500, dan bukan diterima lalu tidak bisa dirender. Pembandingnya `type` yang sah → 200.
- Downgrade: formulir tidak menerima kiriman baru (404) **vs** kiriman lama tetap terbaca pengelola berizin dan jumlahnya **utuh**. Dua assert yang arahnya berlawanan — itu intinya.
- **`DELETE` kiriman — empat subjek satu endpoint** (§0.0f): `owner` → 204 dan baris **hilang**; **operator yang diberi izin apa pun** → 403 dan baris **masih ada**; **admin/super admin platform** → 403 dan baris masih ada; owner **entitas lain** → 403/404 dan baris masih ada. Tiga dari empat harus memeriksa **barisnya masih ada**, bukan hanya status 403 — gate yang menolak lalu menghapus adalah bug yang assert status tidak menangkap. Pembanding operator yang **diberi izin** itu intinya: tanpa dia, test akan hijau walau gate-nya izin biasa.
- `DELETE` sekaligus: daftar `ulid` yang **mencampur** kiriman entitas sendiri dan entitas lain → **nol** baris terhapus (gagal utuh, bukan sebagian), dan pembandingnya daftar yang seluruhnya sah → semuanya terhapus. Penghapusan sebagian pada operasi massal data pribadi tidak bisa dilaporkan ke siapa pun dengan jujur.
- Audit log: setiap penghapusan menghasilkan baris ber-aktor, nol `actor_id: null` — termasuk pada penghapusan sekaligus (N baris kiriman → N baris log, bukan satu).
- **Nol retensi otomatis** (§0.0f): nol entri `routes/console.php` yang menyentuh `form_submissions`, diperiksa dengan `grep` dan dari `schedule:list` — bukan dari ingatan. Ini pasangan test untuk invarian "nol jalur yang menghilangkan data warga tanpa ada yang meminta".
- Isolasi lintas-formulir: kiriman formulir A dibaca lewat `formUlid` B milik entitas yang sama → tidak ikut.

**Selesai berarti:** warga bisa mengirim tanpa login, hanya pengelola berizin di entitas itu yang bisa membacanya — dibuktikan empat subjek pada satu endpoint, termasuk super admin yang ditolak.

### Hasil Tahap 5 — mendarat (api + web), audit `security` **selesai**

| | |
|---|---|
| Berkas test | `FormBuilderTest` (20 metode), `FormPublicSubmissionTest` (20), `FormSubmissionAccessTest` (10), `FormSubmissionDeleteOwnerOnlyTest` (10), `FormSubmissionExportTest` (13), `FormSubmissionLeakProbeTest` (7), `FormSubmissionSingleWriterTest` (3), `FormBasicPlanHasNoFormsTest` (2) |
| Migration | `…_000099_create_entity_forms_tables`, `…_000100_drop_form_submissions_delete_permission` |

Yang mendarat: `entity_forms` + `form_fields` + `form_submissions`; `EntityFormService` (termasuk `publicSlice()`), `FormSubmissionService` (penulis & penghapus tunggal), `FormSubmissionExportService` (**baru**, §0.0g-3); `EntityFormPolicy` + `FormSubmissionPolicy` (baca = izin, hapus & ekspor = **kepemilikan** `owner`); `PUT …/forms/{formUlid}/fields` satu panggilan untuk seluruh susunan field; limiter bernama `forms-submit`, `public-forms`, `forms-export`. Halaman web: perancang formulir, daftar kiriman, detail kiriman, dan formulir publik di profil (`components/entity/public-form.tsx`).

`entity.forms.submissions.delete` dibuang dari seeder **dan** dari database lewat migration — lihat Pelajaran 2 untuk kenapa dua langkah, bukan satu.

**Dua temuan tahap ini yang tidak boleh dibaca sebagai "sudah beres":**

1. **Kebocoran `FormSubmissionResource` baris kedua ke atas** — Pelajaran 1. Ini bukan kebocoran kolom internal; ini nama, email, dan telepon warga di endpoint yang kontraknya menjanjikan daftar tanpa isi. **707 test hijau** di atasnya. Ditutup dengan memecah jadi `FormSubmissionListResource` + `FormSubmissionDetailResource`.
2. **Dua gate lolos sabotase tanpa satu test merah** — Pelajaran 3. Keduanya ditutup, dan test pembandingnya ditulis sesudahnya.

**Audit `security` Tahap 8 sudah dijalankan** atas tahap ini: isolasi kiriman diserang dengan **delapan subjek** pada baca, hapus, dan ekspor — nol kebocoran. Dua temuan audit menyentuh tahap ini dan **keduanya berupa test yang tidak ada**, bukan gerbang yang bocor: jendela harian `forms-submit` nol test (T2), dan `TRUSTED_PROXIES` yang membuat jendela itu satu bucket untuk seluruh platform (T4 — `devops`, deploy §13).

---

## Tahap 6 — Analitik (modul 6)

Pemilik: `backend` → `qa` → `frontend` → `qa` → `security` (data pribadi pengunjung).
Menyentuh: `api/` lalu `web/`. Menambah **scheduler baru** → langkah deploy di luar `migrate`.

Seluruh §0.6 berlaku sebagai syarat, dan **§0.0c adalah batas scope-nya** — isi `advanced_analytics` sudah ditetapkan user 2026-12-10 dan tidak ditafsirkan ulang di tahap ini: kunjungan, pengunjung unik harian, klik kontak per jenis, kiriman formulir, unduh QR, semuanya per periode. Nol funnel, kohort, atribusi, perbandingan antarentitas, dan ekspor kejadian mentah.

**Invarian tahap ini:**
- **Nol data pribadi pengunjung tersimpan**: tidak ada IP mentah, tidak ada user agent mentah, tidak ada query string referrer, tidak ada identitas lintas hari. `visitor_hash` ber-salt harian, dan ia **tidak pernah** keluar di response mana pun — termasuk ke pemilik entitas. Pemilik melihat **angka**, bukan daftar pengunjung.
- Dashboard membaca `daily_analytics`, **tidak pernah** `profile_events`.
- Periode yang bisa dilihat digerbangi `analytics_history_days`; rincian per jenis kejadian digerbangi `advanced_analytics`; keberadaan menunya digerbangi `basic_analytics`. Tiga gate dari `plan_features`, nol nama paket.
- Partisi bulan depan dibuat **sebelum** dibutuhkan (§0.6a).
- **Masa simpan 90 hari untuk `profile_events`, selamanya untuk `daily_analytics`** (§0.0c). Satu-satunya jalur yang pernah menghapus data analitik adalah **drop partisi**, bukan `DELETE` per baris — menghapus 90 hari kejadian dengan `DELETE` mengunci tabel, dan itu alasan tabelnya dipartisi. Partisi hanya di-drop kalau **seluruh** rentangnya lebih tua dari 90 hari; partisi yang sebagian masih di dalam jendela tidak disentuh.
- `'qr_download'` dicatat **di server** dari endpoint QR ber-token, `visitor_hash` NULL, dan di UI berbunyi **"QR diunduh"** — bukan "dipindai" (ERD perubahan 6).
- Ingest **tidak** mempercayai `entity_id` apa pun dari klien selain identifier publik entitas, dan menolak `type` di luar daftar tertutup.
- Pemilik entitas **tidak** bisa melihat statistik entitas orang lain; staf platform melihat agregat platform lewat endpoint admin yang berbeda, bukan lewat endpoint entitas.

**Berkas (api):** migration `profile_events` (terpartisi) + `daily_analytics`; `app/Services/ProfileEventService.php` (penulis tunggal); `app/Console/Commands/AnalyticsEnsurePartitions.php`; `app/Console/Commands/AnalyticsAggregateDaily.php`; `app/Console/Commands/AnalyticsDropOldPartitions.php` (§0.0c); `routes/console.php` **tiga** entri harian; `ProfileEventController` (ingest, publik, throttled) + `EntityAnalyticsController` (dashboard, izin `entity.analytics.view`). Pencatatan `qr_download` masuk ke `EntityQrController` yang **sudah ada** — memanggil `ProfileEventService`, bukan menulis sendiri.

**Endpoint:**

| | Route |
|---|---|
| P | `POST /api/entities/{slug}/events` — `throttle:analytics-ingest`, daftar `type` tertutup |
| A | `GET /api/entities/{ulid}/analytics?from=&to=` — izin `entity.analytics.view`, periode dibatasi `analytics_history_days` |

**Halaman web:** `web/app/dashboard/entitas/[ulid]/statistik/page.tsx`; komponen daun pelacak kunjungan (`"use client"` **hanya** di daun) + Route Handler `web/app/api/events/route.ts` dengan `isSameOrigin` dan `clientIp`. Grafik: **panggil skill `dataviz` sebelum menulis chart pertama**, dan `design-system` untuk tokennya. Nol emoji.

**Test pembanding (`qa`):**
- Partisi: kejadian bertanggal **bulan depan** dan **dua bulan depan** → keduanya tersimpan. Lalu jalankan command dua kali → idempotent, nol error.
- Agregasi: 3 `view` dari dua `visitor_hash` berbeda dalam satu hari → `views = 3`, `unique_visitors = 2`. Assert `views` saja akan hijau walau unik-nya dihitung salah.
- Agregasi **idempotent**: jalankan command dua kali untuk tanggal yang sama → angkanya tidak berlipat.
- **Retensi**: kejadian berumur 100 hari **vs** 80 hari, lalu jalankan `analytics:drop-old-partitions` → yang pertama hilang, **yang kedua masih ada**, dan baris `daily_analytics` untuk **kedua** tanggal itu **tetap utuh**. Tiga assert, dan yang ketiga yang paling mudah dilanggar: command yang men-drop partisi lalu "membersihkan" agregatnya juga akan menghapus satu-satunya jejak yang sengaja disimpan selamanya. Jalankan dua kali → idempotent. Dan satu partisi yang **sebagian** rentangnya masih di dalam 90 hari → **tidak** disentuh; assert "partisi tua hilang" saja akan hijau walau ia juga membuang data minggu lalu.
- **Unduh QR**: unduh QR sekali → satu baris `type = 'qr_download'` dengan `visitor_hash` **NULL**, dan angkanya muncul di dashboard. Pembandingnya kunjungan profil → `visitor_hash` **terisi**. Dua subjek yang membuktikan dua jalur pencatatan tidak tertukar.
- Dua pengunjung berbeda **vs** satu pengunjung dua kali: pembanding yang membuktikan `visitor_hash` benar-benar membedakan. Dan dua kunjungan dari IP yang sama lewat **jalur web** (bukan test langsung) → hash-nya berbeda hanya kalau user agent-nya berbeda — ini yang menangkap temuan Phase 3 nomor 9 kalau terulang.
- `analytics_history_days`: periode di dalam batas → 200; di luar → 403 + `feature`. Dua entitas, satu akun, paket berbeda.
- `advanced_analytics` tidak dicakup → rincian per jenis kejadian **tidak ada di response**, bukan ada tapi disembunyikan klien. Klien tidak menyusun ulang aturan server.
- Isolasi: pemilik A membuka `GET /api/entities/{ulid-B}/analytics` → 403, pembandingnya entitasnya sendiri → 200.
- Ingest: `type` di luar daftar → 422; `entity_id` numerik di payload → diabaikan; slug entitas **draft** → 404 (dan nol baris tercatat); 1000 request → 429 dan nol 500.
- Kebocoran: `visitor_hash`, `referrer`, `ip` tidak muncul di response analitik mana pun; dan `profile_events` tidak punya endpoint pembaca sama sekali — dibuktikan dari `route:list`.
- **Sabotase wajib**: hapus `isSameOrigin` dari Route Handler ingest; hapus salt dari `visitor_hash`; ganti `daily_analytics` jadi query langsung ke `profile_events`. Masing-masing harus memerahkan test yang tepat.

### Hasil Tahap 6 — mendarat (api + web), audit `security` **selesai**

| | |
|---|---|
| Berkas test | `EntityAnalyticsTest` (42 metode), `ProfileEventIngestClosedListTest` (3), `ProfileEventSingleWriterTest` (4), `FormSubmissionAnalyticsTest` (5) |
| Migration | `…_000120_create_profile_events_table` (terpartisi), `…_000121_create_daily_analytics_table` |

Yang mendarat: `profile_events` terpartisi bulanan dengan **PK `(id, occurred_at)`**; `ProfileEventService` (penulis tunggal); `ProfileEventPartitions` (support); **tiga** command — `analytics:ensure-partitions`, `analytics:aggregate-daily`, `analytics:drop-old-partitions` — dan **tiga** entri `Schedule::command()` di `routes/console.php`; `DailyAnalyticsAggregator`; `EntityAnalyticsController` + `ProfileEventController`; `config/analytics.php` (retensi 90 hari, partisi 2 bulan ke depan, TTL salt 36 jam). Web: `components/entity/profile-event-tracker.tsx` sebagai komponen **daun** `"use client"` + `app/api/events/route.ts` dengan `isSameOrigin` dan IP pengunjung, serta dashboard `statistik/`.

Pencatatan `qr_download` masuk ke `EntityQrController` yang **sudah ada** dan memanggil `ProfileEventService` — bukan menulis sendiri. `visitor_hash`-nya NULL, dan di UI ia berbunyi **"QR diunduh"**.

Nilai-nilai hidup di `config/analytics.php`, dan pelajaran `grace_days` Phase 2 + `trustedproxy` Phase 3 berlaku penuh: **nilai yang "hidup di satu tempat" butuh test yang mengubah tempat itu lewat jalur env→config**, bukan lewat `Config::set`. Itu termasuk yang perlu diperiksa ulang di Tahap 8.

---

## Tahap 7 — Iklan & entitas bersponsor (modul 7)

Pemilik: `backend` → `qa` → `frontend` → `qa` → **`security` wajib** (permukaan publik + redirect + authz platform).
Menyentuh: `api/` lalu `web/`.

Seluruh §0.7 berlaku sebagai syarat. **Iklan dikelola admin platform secara manual** — keputusan user 2026-12-10 (§0.0b): nol tagihan di dalam sistem, nol Midtrans, nol kolom penagihan, penagihannya di luar sistem. Tahap ini **tidak lagi diblokir**. Label Sponsor/Iklan tetap wajib.

**Invarian tahap ini:**
- **Label Sponsor/Iklan wajib, ada di HTML hasil server, dan hidup di satu komponen** (§0.7 poin 1–3). Ini acceptance criteria, bukan pilihan desain.
- Penulis tunggal `advertisements.status`: `AdvertisementPublishingService` (`ads.publish`). `status` di luar `$fillable`.
- `ads.manage` ≠ `ads.publish`, dan keduanya **tidak** di lantai role `admin`.
- Iklan tidak pernah tayang di luar jendela `starts_at`–`ends_at`, dan "tayang" diturunkan dari **tanggal + status**, bukan dari kolom boolean yang bisa basi.
- `no_third_party_ads`: profil entitas berpaket yang mencakupnya **tidak** menampilkan iklan pihak ketiga.
- Endpoint klik **tidak pernah** mengalihkan ke URL dari parameter request (§0.7 poin 5).
- Impresi/klik diagregasi `ON CONFLICT DO UPDATE`, bukan baca-lalu-tulis.
- Gambar iklan tetap WebP ≤10MB di R2 lewat jalur konversi yang sama.
- **Satu aksen kuning per halaman** tetap berlaku — slot iklan tidak boleh mencuri aksen tombol utama halaman.

**Berkas (api):** migration `advertisers`, `advertisements`, `advertisement_stats`; model + `AdvertisementPolicy`; `AdvertisementPublishingService`; `app/Support/AdSlotResolver.php`; `Api/Admin/AdvertiserController`, `Api/Admin/AdvertisementController`; `Api/AdClickController` (redirect + hitung); slot iklan ikut di response direktori/profil lewat `AdSlotResolver`.

**Endpoint:**

| | Route |
|---|---|
| A | `GET/POST/PUT/DELETE /api/admin/advertisers[/{ulid}]` — `ads.manage` |
| A | `GET/POST/PUT/DELETE /api/admin/advertisements[/{ulid}]` — `ads.manage` |
| A | `POST /api/admin/advertisements/{ulid}/publish` / `pause` — `ads.publish` |
| A | `GET /api/admin/advertisements/{ulid}/stats` — `ads.manage` |
| P | `GET /api/ads?placement=…` — slot yang tayang, **selalu** ber-`label` |
| P | `GET /api/ads/{ulid}/click` — redirect 302 ke `target_url`/profil, lalu hitung |

**Halaman web:** `web/app/admin/iklan/*` (+ `kategori`/pengiklan), `components/ads/sponsored-slot.tsx`, `components/admin/admin-nav.tsx` item **Iklan** (PRD §12.2 sudah mendaftarkannya). Satu modul, satu item nav.

**Test pembanding (`qa`):**
- **Label**: iklan tayang → `label` terisi di response **dan** teks labelnya ada di output `curl` halaman. Pembandingnya entitas organik di daftar yang sama → **tanpa** label. Dua subjek, satu halaman. Assert "iklan muncul" saja akan hijau walau labelnya tidak pernah dirender.
- Entitas bersponsor di hasil direktori: `is_sponsored: true` **vs** entitas biasa `false`, dan label di HTML server untuk yang pertama.
- `no_third_party_ads`: dua entitas, satu akun, paket berbeda, **halaman profil yang sama bentuknya** → satu menampilkan slot, satu tidak. Pembanding ini yang membuktikan gate-nya paket, bukan kebetulan.
- Jendela tayang: iklan `starts_at` besok **vs** iklan aktif hari ini → hanya yang kedua tayang. Diulang untuk `ends_at` kemarin. Dan iklan `status = 'paused'` dengan tanggal valid → tidak tayang.
- `manage` **vs** `publish`: dua admin ber-role **identik**, satu diberi `ads.manage`, satu `ads.publish`, pada iklan yang **sama** → yang pertama bisa `update` tapi 403 di `publish`; yang kedua kebalikannya.
- Owner entitas (`platform_role_id` NULL) di seluruh `/api/admin/advertis*` → 403 **dengan pesan** `EnsurePlatformStaff`. Assert pesannya, bukan statusnya — middleware itu pernah bisa dikosongkan total tanpa satu test merah.
- **Open redirect**: `target_url` = `javascript:…`, `//evil.test`, `/etc/passwd`, dan host `flocity.id` → ditolak saat tulis (422). Lalu endpoint klik dengan parameter `?url=` tambahan → **diabaikan**, pengalihan tetap ke `target_url` database.
- Statistik: 10 klik bersamaan → `clicks = 10`, satu baris per tanggal. Dan impresi dua hari berbeda → dua baris.
- Mass assignment: `status`, `advertiser_id` orang lain, `id`, `ulid` menumpang di payload → tidak tertulis.
- **Nol jalur uang** (§0.0b): pemindaian memastikan modul iklan nol kemunculan `Invoice`, `Payment`, `MidtransSnapService`, dan `InvoiceService`. Pemindai ini punya test pembanding yang membuktikan ia menangkap pemanggilan — pemindai yang hijau karena tidak ada apa-apa tidak membuktikan apa-apa.
- Kebocoran: `advertisers.contact` (data pribadi pengiklan) **tidak** ada di response publik `/api/ads`.

### Hasil Tahap 7 — mendarat **hanya di API**, `web/` nol

| | |
|---|---|
| Berkas test | `AdvertisementAdminTest` (25 metode), `AdvertisementPublicSlotTest` (26), `AdvertisementStaticInvariantsTest` (10), `AdvertisementTargetUrlTest` (6) |
| Migration | `…_000130_create_advertisers_table`, `…_000131_create_advertisements_table`, `…_000132_create_advertisement_stats_table` |

Yang mendarat di `api/`: tiga tabel; `AdvertisementPublishingService` (penulis tunggal `status`), `AdvertisementStatsService` (`ON CONFLICT DO UPDATE`, bukan baca-lalu-tulis), `AdvertisementImageService`, `AdSlotResolver`; `AdvertisementPolicy` + `AdvertiserPolicy` (`ads.manage` ≠ `ads.publish`); controller admin pengiklan & iklan; `AdController` publik dengan **tiga** route — `index`, `click`, dan **`impression`** (yang terakhir tidak ada di tabel endpoint rencana: impresi dicatat dari klien, karena halaman publik di-ISR — alasan yang sama persis dengan §0.6b untuk kunjungan); `config/ads.php`.

`Advertisement::LABEL = 'Sponsor'` adalah satu-satunya tempat kata itu ditulis di backend, dan `PublicAdResource` **selalu** menyertakannya — tidak ada bentuk response yang bisa menyatakan "iklan tanpa label". `PublicAdResource` juga **tidak** mengirim `target_url` mentah (hanya `host`-nya) dan **tidak** mengirim `advertisers.contact`.

**Nol `is_sponsored`** di seluruh `api/app/` — diverifikasi `grep`, dan itu konsekuensi langsung §0.0g-2: entitas bersponsor adalah iklan ber-`target_entity_id` di slot, bukan baris direktori yang diangkat.

**Empat gate lolos sabotase tanpa satu test merah** — Pelajaran 3, termasuk `AdvertisementPolicy::pause()` dan `is_live` yang dihitung dari `status` alih-alih dari `scopeLive()`. Semuanya ditutup.

**Yang BELUM mendarat, dan ini yang membuat acceptance kedua Phase 4 tetap terbuka:**

| Belum ada | Akibat |
|---|---|
| `web/app/admin/iklan/*` + item nav **Iklan** | admin tidak punya cara mengelola iklan dari dashboard; hanya lewat HTTP langsung |
| `web/components/ads/sponsored-slot.tsx` | **nol slot iklan dirender di halaman mana pun** |
| Pemanggilan `GET /api/ads` dari `web/` | nol — `grep` atas seluruh `web/` nol kemunculan `/api/ads` dan `placement` |

Akibatnya pada acceptance: **"label ada di HTML hasil server, diuji dari `curl`" belum bisa diuji sama sekali**, karena belum ada HTML yang memuat iklan. Yang sudah terbukti adalah separuh API-nya: `label` selalu terisi di response. Separuh yang terbukti bukan acceptance yang lulus — dan §0.7 poin 3 menyebut justru separuh yang belum itu sebagai syaratnya.

---

## Tahap 8 — Audit `security` independen + dokumen

Pemilik: `security`, lalu `tech-lead`.

> **Status 2026-12-17: audit `security` Tahap 5–7 SELESAI.** Dokumen `tech-lead`: dokumen ini, `docs/api-contract.md`, dan checklist `CLAUDE.md` diperbarui. **Belum**: `docs/erd.md`, `docs/user-flow.md`, `docs/phase4-release-notes.md`.

### Hasil audit Tahap 8 — lima temuan, nol kritis, nol perubahan kode produksi

Serangan HTTP nyata, bukan baca kode. **Seluruh perbaikannya berupa test**, dan satu sengaja tidak diperbaiki.

| | Temuan | Bobot | Tindakan |
|---|---|---|---|
| **T1** | daftar tertutup jenis kejadian di `recordVisit()` bisa **dihapus total tanpa satu test merah** | minor | ditutup — sesudahnya **3 merah** |
| **T2** | jendela harian `forms-submit` **nol test** | minor | ditutup |
| **T3** | daftar kasus CSRF di `web/` ditulis tangan → **handler tulis ke-27 mendarat hijau** | **penting** | ditutup — test cakupan membandingkan daftar kasus dengan handler di disk |
| **T4** | `TRUSTED_PROXIES` kosong membuat penerusan IP web→API inert, dan Tahap 5 mengubahnya dari gangguan jadi **pemadam formulir** | **penting** | **sengaja TIDAK diperbaiki** — `devops` + satu baris env, verifikasi butuh VPS. Deploy §13 |
| **T5** | ekspor CSV belum punya permukaan web | bukan kerentanan | dicatat; endpoint ada, tombolnya belum |

#### T4 — satu bucket harian untuk seluruh platform, dan tidak satu pun gejalanya terlihat seperti serangan

Default `TRUSTED_PROXIES` kosong **pra-ada sejak Phase 3**, dan kosong memang pilihan yang benar: `'*'` jauh lebih berbahaya (ia menyerahkan `ip_hash` dan seluruh rate limit ke kendali penyerang lewat `X-Forwarded-For` yang diputar — itu temuan Phase 3). Yang **baru di Phase 4**: `forms-submit` punya jendela **30 per hari**.

Karena `TRUSTED_PROXIES` kosong, API hanya melihat **IP proses Next**, bukan IP pengunjung. Maka bucket harian itu **satu untuk seluruh platform**. Akibatnya: satu pengirim bisa menghabiskannya dan membuat formulir warga **mati 24 jam di semua entitas** — tanpa akun, tanpa satu baris pun yang terlihat seperti serangan di log. Pemilik entitas tidak akan melaporkan "formulir saya mati"; ia akan menyimpulkan tidak ada yang mengirim.

Kenapa tidak diperbaiki di kode: `web/lib/client-ip.ts` **sudah** meneruskan IP pengunjung sejak Phase 3; yang mati adalah penerimaannya di sisi API, dan itu satu baris env plus konfigurasi nginx. Dan verifikasinya **tidak bisa dilakukan tanpa VPS**, karena ia bergantung pada apakah nginx **menimpa** atau **menambah** `X-Forwarded-For`: `$proxy_add_x_forwarded_for` **menambah**, yang berarti temuan ini **tetap hidup walau env-nya benar diisi** — penyerang tinggal mengirim header sendiri dan nilainya diteruskan di depan IP proxy yang sah. Mengisi env tanpa memeriksa nginx adalah perbaikan yang terasa selesai dan tidak selesai.

#### T3 — runner test ada, dan "setiap handler memanggil `isSameOrigin`" **tetap** konvensi

Tahap 4b memasang runner test justru untuk menutup ini, dan ia menutupnya separuh: test-nya ada untuk handler yang **daftarnya ditulis tangan**, jadi handler ke-27 mendarat hijau karena nama file-nya tidak pernah masuk daftar. Pelajaran yang tidak boleh hilang: **test yang daftarnya ditulis manusia menjaga apa yang diingat manusia.** Yang menutupnya bukan "tambah satu kasus lagi" melainkan test yang membaca **disk** dan menuntut setiap handler tulis di sana punya kasusnya.

Angka tercatat sesudah penutupan: **29 berkas `route.ts`, 26 method tulis, semuanya memanggil `isSameOrigin`.** Tiga GET murni sengaja tanpa gerbang: `qr`, `invoices/{ulid}`, `invoices/{ulid}/pdf`.

#### Sapuan "baris kedua berbeda bentuk" — dua lapis, dan ini menutup kekhawatiran Pelajaran 1

| Lapis | Hasil |
|---|---|
| **Statis** | **nol** Resource dengan constructor kustom; **nol** `::collection()` berargumen kedua. Kelas bug ini kini **mustahil secara konstruksi**, bukan sekadar diperbaiki di dua tempat |
| **Empiris lewat HTTP** | **11 endpoint daftar** ditembak dengan **≥2 baris**: `submissions`, `forms`, `catalog`, `articles`, `directory`, `categories`, `plans`, `admin/advertisements`, `admin/users`, `admin/entities`, `admin/audit-logs`. Himpunan key baris pertama **identik** dengan baris kedua dan ketiga di semuanya |

Dua lapis karena masing-masing sendirian tidak cukup: yang statis tidak melihat bentuk yang lahir dari `when()`/`whenLoaded()` per baris, dan yang empiris hanya melihat endpoint yang terpikir ditembak.

#### Sudah diserang, aman — **jangan diaudit dua kali**

Ditulis supaya audit berikutnya menghabiskan waktunya di tempat baru:

- **Isolasi kiriman formulir, delapan subjek** pada baca, hapus, dan ekspor — termasuk super admin platform, operator berizin, dan owner entitas lain. Tebak `ulid` berurutan.
- **Open redirect iklan, 13 bentuk.** Termasuk parameter `?url=` yang menumpang di endpoint klik — diabaikan, pengalihan tetap dari database.
- **Unggah banner iklan**: PHP-dalam-PNG, SVG berekstensi `.png`, ekstensi bohong. Jalur konversi WebP yang sama dengan galeri.
- **Mass assignment iklan**: `status`, `advertiser_id` orang lain, `id`, `ulid` menumpang di payload → tidak tertulis.
- **`visitor_hash` nol kemunculan** di seluruh response, dan `referrer` dibuang **userinfo, query, dan fragment**-nya.
- **`before()` keenam tidak ada** — sesudah empat ditutup (§0.0g-1), policy lain disapu untuk pola yang sama. Nol sisa.

#### Pelajaran metode dari audit ini

> **`php artisan serve` tidak meneruskan `DB_DATABASE` ke child `php -S`-nya.** Putaran serangan **pertama** auditor karena itu menembak **database dev**, dan balasannya 404/401 di mana-mana — hasil yang terbaca persis seperti **"semuanya aman"**, padahal alatnya yang salah. Ia menyadarinya dan mengulang dengan env di-inject ke proses `php -S` sendiri, di database `flocity_sec`.
>
> Ini sepasang dengan Pelajaran 4 dan 6, dan bersama ketiganya membentuk satu aturan: **sebelum mempercayai hasil, buktikan alatnya menembak sasaran yang benar.** Sabotase yang tidak masuk, `find` yang mengembalikan kosong, dan serangan yang menembak database kosong **semuanya hijau**, dan ketiganya berarti "belum diuji", bukan "aman". Hijau yang berasal dari nol adalah hijau yang paling berbahaya, karena ia tidak bisa dibedakan dari hijau yang berasal dari pertahanan.

### Daftar serangan rencana (ditulis 2026-12-10, sudah dijalankan)

Dipertahankan sebagai rujukan isi audit. Yang wajib dicoba:

1. **Kiriman formulir**: baca sebagai anonim, sebagai anggota tanpa izin, sebagai anggota entitas lain, sebagai super admin platform, dan lewat `formUlid` entitas lain. Tebak `ulid` berurutan. Cari `ip_hash` di seluruh response dan di log aplikasi.
2. **Submit**: payload 10MB, key tak dikenal, nilai bertipe array, NUL byte, `Content-Type` aneh, lewati rate limit dengan memutar `X-Forwarded-For` (temuan Phase 3 nomor 2 — periksa `TRUSTED_PROXIES` masih daftar kosong).
3. **Artikel**: terbitkan tanpa `articles.publish`; terbitkan lewat `update`; terbitkan lewat payload menumpang; buka draft lewat slug, ulid, dan id numerik; XSS di `body`, `title`, `excerpt`, dan JSON-LD.
4. **Katalog**: reorder dengan id entitas lain; `price` negatif/besar/array; unggah PHP-dalam-PNG dan SVG.
5. **Analitik**: ingest untuk entitas draft dan entitas orang lain; `type` palsu; banjir request; cari kebocoran `visitor_hash`; periksa apakah satu pengunjung bisa diikuti lintas hari.
6. **Iklan**: open redirect dalam enam bentuk; klik 1000× (inflasi statistik); baca slot iklan draft; `target_entity_id` menunjuk entitas draft (iklan yang mengarah ke 404).
7. **Gate paket**: setiap endpoint Phase 4 tanpa langganan, dengan langganan `expired`, dan dengan `grace` — pastikan nol 402 dan bentuk 403-nya konsisten.
8. **Sabotase wajib** — setiap satu harus memerahkan test yang tepat; yang **tidak** memerahkan apa pun adalah temuan dan ditulis di dokumen ini, bukan diperbaiki diam-diam:
   - kosongkan `FormSubmissionPolicy::view()`
   - kosongkan gate `submissions.view` di controller
   - cabut `PlanVisibleSlice` dari satu Resource
   - kosongkan `EntityArticlePublishingService` dan tulis `status` langsung di controller
   - hapus label dari `sponsored-slot.tsx` dan dari `AdSlotResolver`
   - hapus salt `visitor_hash`
   - ganti `daily_analytics` jadi query langsung `profile_events`
   - kembalikan `TRUSTED_PROXIES` jadi `'*'` di `config/` (jalur env→config, bukan `Config::set` — pelajaran `grace_days` dan `trustedproxy`)
   - kosongkan `EnsurePlatformStaff` pada grup iklan
9. **Pemindai statis**: pastikan setiap pemindai baru (`ArticleSinglePublisherTest`, pemindai nama paket, pemindai penulis `advertisements.status`) punya test pembanding yang membuktikan ia **menangkap** penulis, termasuk bentuk `Model::where(…)->update(…)`.

Ditambahkan 2026-12-17, lahir dari temuan tahap berjalan:

10. **Staf platform menulis konten entitas** (§0.0g-1). Serang keempat policy yang `before()`-nya ditutup — unggah media, tulis item katalog, tulis artikel, **undang diri sendiri jadi anggota** — dengan akun ber-`entities.manage`. Lalu periksa **policy entitas lain yang belum disapu**: pola `before()` yang sama bisa hidup di policy yang Phase 4 tidak sentuh. Satu temuan dari kelas ini berarti kelasnya disapu, bukan satu berkasnya diperbaiki.
11. **Seluruh `app/Http/Resources/` disapu untuk pola argumen posisi** (Pelajaran 1). Bukan hanya dua yang sudah ditemukan: cari setiap Resource yang constructor-nya menerima argumen kedua, lalu minta **dua baris** dari endpoint koleksinya dan bandingkan bentuk baris 0 dengan baris 1. Ini kelas yang suite tidak punya cara menangkap sendiri.
12. **Ekspor kiriman** (§0.0g-3): ekspor sebagai operator berizin `submissions.view` → harus 403; ekspor lintas entitas; rentang yang melewati `export_max_range_days`; jumlah yang melewati `export_max_rows` → **422, bukan terpotong**; lewati limiter `forms-export`; dan periksa baris audit log benar-benar memuat **jumlah baris**, bukan hanya "ekspor dilakukan".
13. **Tenggang klik iklan** (§0.0g-5): klik iklan yang `ends_at`-nya lewat 1 jam → dialihkan, `clicks` **tidak** bertambah; lewat 25 jam → tidak dialihkan. Lalu pastikan iklan yang sama **tidak** muncul kembali di `GET /api/ads` — `scopeLive()` tidak boleh membaca nilai tenggang. Dua pembaca, satu config.

**Dokumen yang wajib diperbarui sebelum Phase 4 dinyatakan selesai:**
- `docs/erd.md` — §6 (katalog digabung, artikel, formulir), §8 (iklan), §9 (analitik + partisi + PK gabungan), §11 (index baru), §13 (tabel PRD yang digabung: tambahkan `entity_products`/`entity_services`), §14 (gap baru: retensi analitik, unggah dokumen, iklan berbayar).
- `docs/api-contract.md` — endpoint Phase 4; §4 (flag turunan baru: `catalog_limit`, `articles_limit`, `can_manage_catalog`, `can_publish_article`, `can_view_submissions`, `is_sponsored`, `show_third_party_ads`); §5 (kolom yang tidak pernah publik: seluruh `form_submissions.*`, `profile_events.visitor_hash`, `advertisers.contact`); §8 (action audit baru).
- `docs/user-flow.md` — pemilik menyusun katalog, menulis & menerbitkan artikel, merancang formulir & membaca kiriman, membaca statistik; warga mengirim formulir; admin mengelola iklan.
- `docs/phase4-release-notes.md` — untuk pemilik entitas dan admin. Perubahan perilaku yang dirasakan: menu Katalog/Artikel/Formulir/Statistik baru; **operator tidak otomatis bisa membaca data pengirim formulir** — owner memberi izin satu per satu; anggota tanpa izin terbit hanya bisa menyimpan draft artikel; URL artikel tidak berubah walau judulnya diubah; sesudah paket turun, item di luar batas **tersembunyi, tidak hilang**; angka statistik adalah perkiraan batas bawah dan "QR diunduh" bukan "QR dipindai"; statistik rinci disimpan 90 hari, ringkasan hariannya selamanya; **formulir belum menerima lampiran berkas** (dan itu keputusan, bukan kekurangan yang akan menyusul diam-diam); **kiriman formulir hanya bisa dihapus pemilik entitas** — operator berizin dan admin Flo City tidak bisa, dan tidak ada yang terhapus otomatis karena umur; artikel dapat ditemukan lewat Google tetapi **belum** lewat kotak pencarian Flo City; profil berpaket tertentu bebas iklan pihak ketiga.
- Section `CLAUDE.md` **hanya** untuk invarian yang belum tercatat. Kandidatnya: §0.2 (satu pemotong untuk empat koleksi + pengecualian `form_submissions`), §0.4 (slug artikel tidak pernah berubah — **bukan** mengulang invarian slug entitas, tapi menyatakan pengecualian yang disengaja beserta alasannya), §0.6a (partisi bulan depan + PK gabungan), §0.6b (ISR membunuh penghitungan di server), §0.7 (label hidup di satu komponen + nol open redirect). **Kelima keputusan scope 2026-12-10 sudah ada di checklist Phase 4 `CLAUDE.md`, ditulis user sendiri** (§0.0a–§0.0c, §0.0e, §0.0f) — **jangan tulis ulang, rujuk saja.** Yang masih layak diusulkan hanyalah invarian **cara** di atas, yang belum tercatat di mana pun. Yang **tidak** masuk: data formulir hanya untuk pengelola berizin (sudah ada section-nya — rujuk saja), downgrade menyembunyikan (sudah ada), pemindai statis butuh test pembanding (sudah ada), dua sumbu role (sudah ada). Suntingan `CLAUDE.md` **hanya kalau user meminta**, dengan diff ditunjukkan.

---

## Acceptance criteria → test pembandingnya

Dicentang hanya kalau ada test atau verifikasi manual **tercatat**.

**Keadaan 2026-12-17: satu dari dua tercentang.**

- [x] **Data submission formulir hanya terlihat oleh pengelola berizin** — Tahap 5 mendarat **dan sudah diserang**. Test: `FormSubmissionAccessTest` (10 metode), `FormSubmissionLeakProbeTest` (7), `FormSubmissionDeleteOwnerOnlyTest` (10), `FormSubmissionExportTest` (13). Audit Tahap 8: isolasi diserang **delapan subjek** pada baca/hapus/ekspor termasuk super admin platform dan operator berizin; tebak `ulid` berurutan; sapuan "baris kedua" **dua lapis** yang membuat kelas bug Pelajaran 1 mustahil secara konstruksi (nol Resource ber-constructor kustom) **dan** terbukti kosong secara empiris di 11 endpoint daftar. Nol kebocoran.

  Yang tetap melekat pada baris ini walau tercentang: jalur ini **pernah** bocor sementara 707 test hijau. Yang membuatnya tertutup bukan jumlah test, melainkan **bentuk** Resource-nya yang sekarang tidak bisa lagi menampung bug itu.
- [ ] **Iklan dan entitas bersponsor berlabel** — Tahap 7 mendarat **hanya di API**. `label` selalu terisi di `PublicAdResource`, dan nol bentuk response bisa menyatakan "iklan tanpa label". Yang **belum ada sama sekali**: `components/ads/sponsored-slot.tsx` dan pemanggilan `GET /api/ads` dari `web/`, jadi syarat §0.7 poin 3 — label ada di **HTML hasil server**, diuji dari `curl` — belum bisa diuji. Baris ini tidak bisa tercentang sebelum slot iklan dirender di suatu halaman.

<details>
<summary>Rencana pembanding asli untuk kedua baris di atas (ditulis 2026-12-10, tetap berlaku)</summary>

- **Data submission formulir hanya terlihat oleh pengelola berizin** — Tahap 5. Empat pembanding pada satu endpoint: anonim 401 **vs** anggota tanpa izin 403 **vs** anggota berizin role identik 200 **vs** anggota entitas lain 403. Plus **super admin platform → 403** (dua sumbu role), plus `deny` walau role mengizinkan → 403, plus `FormSubmissionLeakProbeTest` di tiga tempat (response publik formulir, response profil, HTML hasil server). "Assert pengelola bisa membaca" saja akan hijau walau semua orang bisa.
- **Iklan dan entitas bersponsor berlabel** — Tahap 7. Tiga pembanding: (a) iklan tayang berlabel **vs** entitas organik tanpa label, di daftar yang sama; (b) label ada di output `curl`, bukan hanya di DOM sesudah hidrasi; (c) sabotase — hapus label dari komponen **dan** dari resolver, keduanya wajib memerahkan test. Assert "slot iklan muncul" akan hijau walau labelnya tidak pernah dirender.

</details>

Yang **bukan** acceptance criteria `CLAUDE.md` tapi tetap wajib terbukti sebelum Phase 4 dinyatakan selesai (keadaan 2026-12-17 di tiap baris):

- [~] **Batas fitur dari `plan_features`, nol nama paket** — test ada (`PlanVisibleSliceTest`, `FeatureResolverTest`, `PlanFeatureSchemaTest`, `FormBasicPlanHasNoFormsTest`, gate per modul). Pemindai nama paket perlu diperiksa ulang di Tahap 8 poin 9 — pemindai statis Phase 2 **pernah** dilewati bentuk `Model::where(…)->update(…)`.
- [~] **Downgrade menyembunyikan, tidak menghapus — untuk empat koleksi** — `PlanVisibleSlice` satu-satunya pemotong, `GalleryDowngradeDisplayEnforcementTest` dan gate per modul ada. Belum diverifikasi ulang secara independen untuk **keempat** koleksi sekaligus sesudah Tahap 5–7 mendarat.
- [~] **Halaman artikel publik SSR + SEO lengkap** — halaman dan `sitemap.ts` mendarat; verifikasi `curl` belum tercatat angkanya di dokumen ini.
- [x] **Analitik tidak membocorkan data pribadi pengunjung** — `EntityAnalyticsTest` (42 metode) + audit Tahap 8: `visitor_hash` **nol kemunculan** di seluruh response, `referrer` dibuang userinfo/query/fragment-nya, dan daftar tertutup jenis kejadian yang **bisa dihapus total tanpa satu test merah** (T1) sudah ditutup — sesudahnya 3 merah.
- [~] **Unggah katalog/artikel/iklan tetap WebP ≤10MB di R2** — jalur unggah ketiganya memakai `ImageConversionService` yang sama; `R2RealUploadProbeTest` masih **di-skip tanpa kredensial**, jadi perbandingan "berkas masuk vs objek di R2" untuk **ketiga** jalur baru belum pernah dijalankan terhadap R2 nyata.
- [ ] **`bun run start` hidup** dengan setiap route baru ditembak `curl` dan log server dibaca (§0.10) — **BELUM, untuk permukaan Tahap 5–7.** Auditor Tahap 8 hanya menjalankan test dan lint `web/`; ia tidak menyalakan server produksinya. Phase 3 membuktikan `build` hijau tidak membuktikan production hidup — dua nama parameter dinamis berbeda untuk segmen yang sama membuat `start` mati di request pertama sementara `dev` dan `build` dua-duanya hijau. Phase 4 menambah segmen dinamis **paling dalam** di project ini (`/[kategori]/[slug]/artikel/[artikelSlug]`) plus belasan Route Handler.

  **Ini satu-satunya baris di seluruh dokumen yang bisa membuat rilis gagal boot tanpa satu test merah**, dan ia belum punya catatan. Ia tidak butuh VPS, tidak butuh staging, dan tidak butuh keputusan user — hanya belum dikerjakan.

Yang **tidak akan** tercentang di Phase 4, dan alasannya: "halaman publik < 2 detik" — belum ada staging, sama seperti Phase 1 dan Phase 3. Angka dari `localhost` bukan angka. **Phase 4 menambah halaman publik ke hutang itu** (artikel daftar, artikel detail, katalog & formulir di profil), jadi ia memperbesar hutangnya, bukan mewarisinya saja.

---

## Urutan deploy — langkah di luar `migrate`

Berurutan. **API dulu, web menyusul.**

**Rilis API:**
1. `php artisan migrate` — tabel baru dan satu perluasan `CHECK`. Seluruhnya tabel baru atau kosong: tidak mengunci tabel besar. **Satu pengecualian yang wajib dinyatakan risikonya**: `profile_events` adalah tabel terpartisi, dan migration-nya membuat partisi awal — kalau ia gagal setengah jalan, tabel ada tanpa partisi dan setiap `INSERT` gagal. Rencana mundurnya: `rollback` menghapus tabel beserta partisinya (uji di dev dulu, bukan di production).
2. **`FeatureSeeder` dijalankan ulang** — idempotent (`upsert` ber-kunci `key`). Ia yang membuat empat feature key baru. Tanpa langkah ini, `FeatureResolver::limit()` mengembalikan `0` untuk semuanya dan **seluruh fitur Phase 4 terlihat tidak tercakup paket apa pun** — gejalanya "fitur tidak muncul", bukan error, dan tidak ada test yang menangkapnya.
3. **`PermissionSeeder` dijalankan ulang** — sembilan permission baru. Konsekuensi yang wajib masuk release notes: `owner` otomatis dapat semuanya; **operator tidak dapat apa pun** sampai owner memberi izin satu per satu; `ads.manage`/`ads.publish` **tidak** di lantai role `admin`, jadi sesudah deploy belum ada satu orang pun selain super admin yang bisa mengelola iklan. Langkah manual, tanpa test.
4. **`PlanSeeder`** — hanya kalau user sudah memutuskan angka batas (pertanyaan terbuka 5). Kalau belum: **jangan** dijalankan di production; admin mengisi nilainya lewat dashboard `/admin/paket`, dan itu memang jalur yang Phase 2 buktikan jalan tanpa deploy.
5. `config:cache` + `route:cache` dibangun ulang — banyak route baru.
6. **Restart queue worker** — kalau tidak, ia menjalankan kode lama. Agregasi analitik dan penghitungan impresi mungkin lewat queue.
7. **`php artisan analytics:ensure-partitions` DIJALANKAN SEKALI, SEGERA SESUDAH `migrate`** — langkah wajib, bukan opsional, dan **bukan** cukup diserahkan ke scheduler. Migration membuat partisi awal; command ini yang membuat partisi **dua bulan ke depan**. Menunggu scheduler berarti menunggu sampai jam jadwalnya, dan kalau deploy terjadi di akhir bulan, jendela itu bisa melewati tanggal 1. Verifikasi dari `information_schema`, bukan dari exit code.

8. **Scheduler analitik WAJIB hidup — ini syarat ketersediaan, bukan syarat kenyamanan.** Tiga entri harian: `analytics:ensure-partitions`, `analytics:aggregate-daily` (sesudah tengah malam zona waktu aplikasi), `analytics:drop-old-partitions` (§0.0c). Urutannya di hari yang sama: buat partisi baru **sebelum** men-drop yang tua.

   Gejalanya yang wajib dipahami sebelum dianggap "statistik boleh terlambat":

   | Scheduler mati selama | Yang terjadi |
   |---|---|
   | beberapa hari | agregat harian tertinggal; `INSERT` tetap jalan karena partisi dua bulan ke depan masih ada |
   | **lebih dari 2 bulan** | partisi habis → **`INSERT` pertama di bulan berikutnya GAGAL** |

   Kegagalan itu terjadi **tengah malam, tanpa deploy, tanpa perubahan kode**, dan ia bukan "statistik berhenti": ia **error pada jalur ingest publik** yang dipanggil setiap kunjungan halaman profil. Maka scheduler analitik butuh **alarm kalau berhenti**, sekelas alarm webhook pembayaran — keduanya punya bentuk yang sama, yaitu kegagalan yang tidak akan dilaporkan siapa pun sampai sudah terlambat.

9. **`ads.manage`/`ads.publish` belum ada di role `admin` mana pun — iklan tidak bisa dikelola siapa pun kecuali super admin sampai izinnya diberikan per-anggota.** Ini **disengaja** (§0.3, pola yang sama dengan `public_services.*`), tetapi ia **langkah manual tanpa test**, dan gejalanya "menu iklan kosong / 403", bukan error. Sesudah deploy: super admin memberi `ads.manage` dan/atau `ads.publish` ke admin yang ditunjuk lewat `user_platform_permissions`. Dua izin terpisah dengan sengaja — penyusun iklan dan penerbit iklan adalah dua wewenang, dan penerbit menentukan apa yang dilihat seluruh pengunjung.
10. `CACHE_STORE` production mendukung `RateLimiter` (bukan `array`) — limiter baru (`forms-submit`, `forms-export`, `public-forms`, `analytics-ingest`, `analytics-read`, `entity-upload`, `public-articles`, `ads-public`, `ads-click`, `ads-impression`, `ads-admin-write`, `ads-admin-upload`) mati sunyi kalau tidak.
11. **Env baru yang nilainya masih usulan agent** (pertanyaan terbuka 11) — semuanya punya default di config, jadi deploy tidak gagal tanpanya; yang perlu diputuskan adalah **nilainya**: `FORMS_EXPORT_MAX_ROWS` (5000), `FORMS_EXPORT_MAX_RANGE_DAYS` (366), `ANALYTICS_RETENTION_DAYS` (90 — ini **keputusan user**, bukan usulan), `ANALYTICS_PARTITIONS_AHEAD` (2), `ANALYTICS_SALT_TTL_HOURS` (36), `ADS_SLOTS_PER_PLACEMENT` (1), `ADS_CLICK_REDIRECT_GRACE_HOURS` (24), `ADS_BLOCKED_TARGET_HOSTS` (`flocity.id`).
13. **`TRUSTED_PROXIES` WAJIB diisi IP proxy di production — dan mengisinya saja tidak cukup** (temuan audit **T4**, 2026-12-17). Ini langkah `devops` yang **tidak punya test dan tidak bisa punya test**, karena ia bergantung pada konfigurasi nginx di mesin yang belum ada.

    Keadaan sekarang: defaultnya **daftar kosong** (benar — `'*'` menyerahkan `ip_hash` dan seluruh rate limit ke kendali penyerang; itu temuan Phase 3). Akibat kosong: API hanya melihat **IP proses Next**, bukan IP pengunjung, walau `web/lib/client-ip.ts` sudah meneruskannya sejak Phase 3.

    Yang Phase 4 ubah: `forms-submit` punya jendela **30 per hari**, dan karena API melihat satu IP untuk semua orang, bucket itu **satu untuk seluruh platform**. Satu pengirim menghabiskannya → **formulir warga mati 24 jam di semua entitas**, tanpa akun, tanpa jejak yang terlihat seperti serangan. Pemilik entitas tidak akan melaporkan "formulir saya mati"; ia akan menyimpulkan tidak ada yang mengirim.

    Dua langkah, dan yang kedua yang biasanya dilewati:

    1. Isi `TRUSTED_PROXIES` dengan IP proxy sungguhan. Verifikasi nilainya yang **terbaca aplikasi**, bukan nilai di berkas — pelajaran `grace_days` dan `trustedproxy`: sabotase `config/` yang mengabaikan env pernah lolos dengan 351 test hijau.
    2. **Periksa apakah nginx menimpa atau menambah `X-Forwarded-For`.** `$proxy_add_x_forwarded_for` **menambah** — artinya penyerang mengirim headernya sendiri dan nilainya diteruskan **di depan** IP proxy yang sah, jadi **temuan ini tetap hidup walau env-nya benar diisi**. Mengisi env tanpa memeriksa nginx adalah perbaikan yang terasa selesai dan tidak selesai.

14. Smoke test: `POST` satu kiriman formulir dari host luar (lalu pastikan tidak bisa dibaca anonim), `GET /api/ads?placement=…` tanpa token, satu ingest analitik, dan `GET /api/entities/{slug}/articles/{artikel}` untuk artikel terbit.

**Rilis web:**
1. `bun install --frozen-lockfile`.
2. `bun run build`.
3. **`bun run start` + `curl` tiap route baru + baca log server** (§0.10). Jangan lewati ini dengan alasan `build` hijau.
4. Restart proses Node, reload nginx bila konfigurasinya berubah.
5. Env baru: kalau sebuah tahap memperkenalkannya, ia masuk `web/.env.example` **dan** `api/.env.example` yang relevan **pada tahap yang sama**.
6. Smoke test: `curl https://flocity.id/<kategori>/<slug>/artikel/<artikel>` → cari judul, isi, dan label iklan (kalau slotnya aktif) di HTML hasil **server**. Shell kosong berarti SEO gagal.

**Langkah di luar repo:**
- `client_max_body_size` nginx — **tidak berubah untuk Phase 4.** Batas unggah terbesarnya tetap 10MB, sama dengan Phase 1/2, karena unggah dokumen dihapus dari scope (§0.0a). Hutang Phase 0 "belum pernah diverifikasi di server nyata" tetap hidup, tetapi Phase 4 tidak menambahnya.
- CORS bucket R2 — **tidak perlu.** Semua unggahan lewat API, seperti galeri Phase 1; nol presigned URL baru.
- Midtrans — **tidak tersentuh Phase 4** (§0.0b). Tidak ada URL notifikasi baru yang perlu didaftarkan.
- Kredensial SMTP — hanya kalau notifikasi "ada kiriman formulir baru" disetujui (pertanyaan terbuka 7).

**Rilis yang wajib bersamaan: tidak ada**, dan itu hasil rancangan. Setiap tahap API hanya **menambah** endpoint dan **menambah** field; tahap web membaca yang sudah mendarat. Urutan terbalik (web dulu) **pecah**. Satu commit monorepo yang mengubah `api/` dan `web/` sekaligus **tidak** berarti keduanya mendarat bersamaan.

---

## Sengaja TIDAK dikerjakan di Phase 4

Ditulis supaya tidak terlihat seperti kelupaan.

1. **Map integration & geolocation (PRD §18 poin 8).** Tetap terbuka, **tiga kali** ditunda sekarang (Phase 1 → Phase 3 → keluar dari Phase 3). Phase 4 tidak menyentuhnya: nol SDK peta, nol koordinat, nol query radius, nol izin geolocation. `latitude`/`longitude` tetap ada di schema dan tetap tidak diisi.
2. **Marketplace & pembayaran produk UMKM (PRD §17).** Katalog adalah **katalog**: nol tombol beli, nol keranjang, nol stok, nol transaksi antar pengguna. `price` hanya ditampilkan, dan `price_note` ada justru supaya pemilik bisa menulis "mulai dari" tanpa berpura-pura ini toko.
3. **Advertising automation (PRD §17).** Nol penawaran otomatis, nol rotasi berbasis performa, nol penargetan perilaku pengunjung. Iklan punya penempatan, jadwal, dan status — ditentukan admin.
4. **Analitik di luar garis §0.0c.** Pertentangan PRD §17 ↔ §2.1.C/D **sudah ditutup keputusan user 2026-12-10**, dan garisnya ada di §0.0c. Yang **tidak** dibangun: funnel, kohort, atribusi sumber, perbandingan antarentitas, segmentasi pengunjung, ekspor kejadian mentah, dan apa pun yang menuntut mengikuti satu pengunjung lintas hari. Garis ini tidak dinegosiasi ulang per tahap — kalau sebuah tahap merasa butuh melewatinya, itu permintaan baru ke user, bukan detail implementasi.
5. **Sub halaman profil (`subpages`), fitur promosi khusus (`promo_features`), prioritas penempatan kategori (`category_priority`), dukungan prioritas (`priority_support`).** Keempatnya punya feature key yang **sudah** di-seed dan dijanjikan PRD §2.1.D, tetapi **tidak ada** di daftar modul PRD §13 fase mana pun. Itu gap PRD, dilaporkan di bawah.
6. **Pencarian internal atas artikel dan katalog** — **keputusan user 2026-12-10** (§0.0e). `search_vector` **tidak** ditambahkan ke tabel baru, `Entity::scopeMatching()` tidak disentuh, nol endpoint pencarian kedua. Alasannya produk: Flo City direktori, bukan portal berita (PRD §19 poin 1); pencarian multi-jenis tetap Phase 5. Konsekuensinya jujur: artikel ditemukan lewat profil entitasnya dan lewat **mesin pencari** (SEO-nya penuh), bukan lewat kotak pencarian Flo City.
7. **`search_logs`.** Lihat tabel "sengaja tidak ditambahkan" di Perubahan ERD.
8. **Beberapa gambar per item katalog.** Satu gambar per item. `entity_media` dengan `collection = 'product'/'service'` disiapkan untuk itu nanti, tidak dipakai sekarang.
9. **Impor/ekspor massal katalog dan artikel.** Tetap tidak dikerjakan.

   **Ekspor kiriman formulir: DIBALIK — dibangun** (keputusan user 2026-12-17, §0.0g-3). Alasan penundaannya dulu ("jalur keluar data pribadi dalam jumlah besar, butuh keputusan dan audit sendiri") tidak dibatalkan melainkan dipenuhi: gate `owner` saja, audit log beraktor **yang mencatat jumlah baris**, batas yang **menolak 422** alih-alih memotong diam-diam, dan limiter bernama sendiri. Audit "sendiri"-nya belum terjadi — ia masuk daftar Tahap 8 poin 12.
10. **Versi/riwayat artikel.** Tidak ada `article_revisions`. Artikel punya `draft` dan `published`, bukan riwayat suntingan.
11. **Komentar pada artikel.** Nol permukaan konten dari pengunjung anonim selain formulir. Moderasi komentar adalah produk tersendiri.
12. **Flo Event (Phase 5)** dan modul "Laporan" (pelaporan statistik platform) di PRD §12.2 — bukan bagian Phase 4, dan jangan tertukar dengan statistik entitas Tahap 6.
13. **Unggah dokumen di formulir** — **keputusan user 2026-12-10** (§0.0a). Formulir hanya field teks & pilihan; `'file'` tidak ada di `CHECK`, nol tabel lampiran, nol permukaan unggah anonim. Alasannya permukaan UU PDP terkecil, dan ia ditambahkan **hanya kalau ada permintaan nyata** dari pemilik entitas — bukan karena PRD §6.8 pernah menyebutnya.
14. **Penagihan iklan di dalam sistem** — **keputusan user 2026-12-10** (§0.0b). Nol invoice iklan, nol langganan iklan, nol kolom harga, nol Midtrans. Admin mengelola iklan; penagihannya di luar sistem.
15. **Retensi otomatis kiriman formulir** — **keputusan user 2026-12-10** (§0.0f). Nol scheduler, nol job, nol `DELETE` yang berjalan karena waktu. Sengaja **berbeda** dari analitik yang punya retensi 90 hari: kiriman adalah korespondensi yang pengelolanya jawab; kejadian analitik tidak dikirim siapa pun ke siapa pun. Dan penghapusannya hak **owner** saja — bukan operator berizin, bukan admin platform.
16. **Endpoint agregat analitik tingkat platform.** Rencana Tahap 6 menyebut "staf platform melihat agregat platform lewat endpoint admin yang **berbeda**"; endpoint itu **tidak dibangun**. Yang ada hanya `GET /api/entities/{ulid}/analytics` dengan gate `entity.analytics.view` per entitas.

    Ini keputusan, bukan kelupaan: begitu ada satu endpoint yang mengembalikan angka seluruh entitas sekaligus, ia jadi permukaan yang nilainya tinggi bagi penyerang **dan** satu-satunya tempat di sistem yang melihat lintas entitas tanpa keanggotaan. Modul "Laporan" PRD §12.2 adalah tempatnya nanti, dengan gate dan audit sendiri. Konsekuensi jujurnya: **staf platform saat ini tidak punya cara melihat angka seluruh platform**, dan itu memang keadaannya — bukan fitur yang "menyusul diam-diam".

---

## Keputusan user yang sudah masuk (2026-12-10)

**Enam** dari sepuluh pertanyaan yang versi pertama rencana ini ajukan sudah dijawab. Ringkasnya di §0.0; rinciannya di §0.0a–§0.0f. Nomor aslinya dipertahankan supaya rujukan di laporan dan percakapan sebelumnya tetap bisa dilacak.

| No | Pertanyaan | Jawaban | Akibatnya di rencana |
|---|---|---|---|
| 1 | Unggah dokumen di formulir? | **Tidak**, dihapus dari scope Phase 4 | Tahap 5b dihapus; `'file'` tidak ada di `CHECK`; nol permukaan unggah anonim; `client_max_body_size` tidak perlu berubah |
| 2 | Pengunjung unik & retensi analitik | **Unik per hari** (usulan diterima); event mentah **90 hari**, agregat **selamanya** | §0.0c; command `analytics:drop-old-partitions`; menutup gap `docs/erd.md` §14 poin 6 |
| 3 | Iklan lewat Midtrans atau manual? | **Manual oleh admin platform**, penagihan di luar sistem | Tahap 7 tidak diblokir; nol kolom penagihan; Midtrans tidak tersentuh |
| 8 | Runner test `web/` | **Ya, sebelum Tahap 5** | Tahap 4b — baru, cakupan minimal tiga hal |
| 9 | Siapa boleh hapus kiriman + retensi otomatis | **Hanya owner**; nol retensi otomatis | §0.0f; `submissions.delete` dibuang dari seeder di Tahap 5; gate kepemilikan, bukan izin; test empat subjek |
| 10 | Artikel masuk pencarian internal | **Tidak** | §0.0e; Tahap 3 nol FTS artikel; test judul unik → nol hasil vs nama entitas → ada |

Dua catatan yang ikut tertutup oleh jawaban 2 dan 3: pertentangan **PRD §17 ↔ §2.1.C/D** soal "advanced analytics" sekarang punya garis eksplisit di §0.0c, dan prasyarat Phase 2 "Snap + webhook belum pernah end-to-end" **tidak lagi** memblokir Phase 4 — ia hidup kembali hanya kalau iklan berbayar diputuskan nanti.

---

## Masih menunggu keputusan user

**Lima** per 2026-12-17 — empat dari 2026-12-10 yang masih hidup, plus satu baru (nomor 11) yang lahir dari Tahap 5–7. Tidak satu pun **memblokir** tahap mana pun — semuanya bisa dikerjakan dengan usulan rencana ini. Yang disebut "menyentuh" di bawah adalah tahap yang jawabannya akan mengubah hasilnya, bukan tahap yang berhenti menunggu.

4. **Kata label dan penempatan sponsor** — **DIJAWAB user 2026-12-17**, rinciannya §0.0g-2: slot terpisah, satu per halaman (`ADS_SLOTS_PER_PLACEMENT` = 1), kata **"Sponsor"**, dan **nol sisipan di hasil pencarian**. Nomornya dipertahankan supaya rujukan di laporan lama tetap bisa dilacak. Usulan rencana diterima apa adanya.
5. **Angka batas untuk empat feature key baru** per paket — **sudah ter-seed di Tahap 1 sebagai nilai sementara**, dan **seluruh tabel ini masih menunggu konfirmasi user**. PRD §2.1 menyebut fiturnya tanpa angka.

   | Key | Basic | Advance | Premium |
   |---|---|---|---|
   | `catalog_max_items` | — | 20 | **100** |
   | `articles_max` | — | 10 | 50 |
   | `form_fields_max` | — | 10 | 30 |
   | `analytics_history_days` | 30 | 90 | 365 |

   Angka-angka ini **bisa diubah admin lewat `/admin/paket` tanpa deploy** — itu yang Phase 2 Tahap 3 buktikan — jadi ia tidak memblokir kode dan tidak perlu migration. Yang perlu diputuskan user adalah angka yang **dijanjikan ke pelanggan**: begitu ia muncul di halaman `/paket`, ia janji, bukan konfigurasi. `catalog_max_items` Premium = 100 adalah nilai yang benar-benar ter-commit di seeder (bukan 50 seperti usulan pertama dokumen ini).
6. **`max_managers` — belum dijawab sejak Phase 2** (`docs/phase2-progress.md` "Masih menunggu keputusan user" poin 1). Feature key-nya ada, baris `plan_features`-nya sengaja tidak ada, jadi gate "beberapa admin pengelola" (PRD §2.1.D) belum pernah ditegakkan. Phase 4 memperbesar akibatnya: setiap pengelola tambahan adalah satu orang lagi yang bisa diberi akses ke data pribadi pengirim formulir (Tahap 5).
7. **Notifikasi kiriman formulir baru ke pemilik?** — menyentuh **Tahap 5**, dan satu-satunya yang butuh langkah `devops` (kredensial SMTP, sisa Phase 2). Kalau ya: lewat email atau hanya notifikasi dalam aplikasi. Dan apakah isi kiriman ikut di email — **usulan: tidak**, hanya pemberitahuan bahwa ada kiriman; mengirim data pribadi warga ke kotak surat yang keamanannya di luar kendali kita adalah kebocoran yang kita sendiri yang kirim.
11. **Angka batas yang nilainya masih usulan agent** (baru 2026-12-17). Semuanya sudah ter-commit sebagai default config dan **jalan**; yang belum ada adalah persetujuan user atas angkanya. Dua di antaranya jadi janji ke pelanggan begitu muncul di UI.

    | Nilai | Default | Dari mana | Kalau salah |
    |---|---|---|---|
    | `FORMS_EXPORT_MAX_ROWS` | 5000 | usulan agent | terlalu kecil → owner tidak bisa mengambil datanya sendiri; terlalu besar → satu request menarik seluruh basis data pribadi entitas |
    | `forms-export` 5 per 10 menit | 5/10m | usulan agent | terlalu longgar → ekspor berulang jadi jalur keluar massal yang tidak terasa |
    | Empat feature key Phase 4 (lihat nomor 5) | tabel di atas | usulan agent | janji ke pelanggan |
    | `ADS_CLICK_REDIRECT_GRACE_HOURS` | 24 | usulan agent | terlalu panjang → klik di luar masa tayang terus dialihkan berhari-hari; terlalu pendek → pengunjung mendarat di halaman mati karena cache ISR |

    Angka-angka config **tidak** bisa diubah admin tanpa deploy — berbeda dari `plan_features`. Itu perbedaan yang disengaja (ia bukan janji paket), tetapi artinya mengubahnya adalah rilis, bukan setelan.

Yang **tidak** ada di daftar ini dan tidak boleh ditambahkan diam-diam: kebijakan retensi untuk kiriman formulir. Pertanyaan itu **sudah dijawab** — nol retensi otomatis (§0.0f). Kalau nanti ada kebutuhan retensi, ia permintaan baru dari user, bukan "gap yang belum ditutup".

---

## Perbedaan PRD ↔ CLAUDE.md ↔ rencana ini

Dilaporkan, tidak diputuskan sendiri.

| | PRD | CLAUDE.md | Rencana ini |
|---|---|---|---|
| Jumlah acceptance Phase 4 | §14 tidak merinci Phase 4 | dua baris | dua baris itu + enam yang wajib terbukti (lihat Acceptance) |
| `entity_products` / `entity_services` | §9.1: dua tabel | — | **satu** tabel `entity_catalog_items` + `type` (alasan di ERD perubahan 1) |
| Advanced analytics | §2.1.C/D: fitur Advance & Premium; §13 Phase 4 modul 6 | feature key `advanced_analytics` ter-seed | **§17 menyatakan "Advanced analytics" di luar MVP — PRD bertentangan dengan dirinya sendiri.** **DITUTUP keputusan user 2026-12-10**: garisnya di §0.0c — dasar + rincian per jenis + periode + unduh QR; nol funnel/kohort/atribusi. Garis ini tidak ditafsirkan ulang per tahap |
| `subpages`, `promo_features`, `category_priority`, `priority_support` | §2.1.D menjanjikannya ke pelanggan Premium | feature key ter-seed | **tidak ada di daftar modul PRD §13 fase mana pun.** Jadi ada empat janji berbayar tanpa modul yang membangunnya — gap PRD, dilaporkan |
| Upload dokumen di formulir | §6.8: jenis field | — | **tidak dikerjakan** (keputusan user 2026-12-10, §0.0a). Selisih PRD ↔ rencana yang disetujui sadar, bukan kelupaan |
| Penagihan iklan | §8.8 mendaftar pengiklan & statistik, **tanpa** menyebut penagihan | — | **dikelola manual di luar sistem** (keputusan user 2026-12-10, §0.0b). PRD tidak pernah meminta penagihan di dalam sistem — jadi ini bukan selisih, ini penegasan |
| Pencarian artikel/katalog | §5.5 "pencarian berdasarkan kata kunci" | — | **tidak** di Phase 4 (keputusan user 2026-12-10, §0.0e). Artikel tetap diindeks **mesin pencari**; pencarian internal tetap entitas saja; multi-jenis = Phase 5 |
| Penghapusan & koreksi data pribadi | §11.4 menuntutnya, tanpa menyebut siapa | — | **hanya owner**, nol retensi otomatis (keputusan user 2026-12-10, §0.0f). Pengecualian sadar terhadap izin per-anggota, kelas yang sama dengan hapus entitas |
| Penempatan khusus entitas bersponsor | §5.5 mengizinkan, dengan label wajib | label wajib | label **wajib dan ada di HTML server**; penempatan di hasil pencarian menunggu keputusan user (pertanyaan terbuka 4) |
| Statistik kunjungan di dashboard | §6.3 "Jumlah kunjungan" di beranda dashboard | — | ada sejak Tahap 6, **dengan label perkiraan** (§0.6b) — angka yang dipercaya mentah akan dibandingkan pemilik dengan platform lain |

Baris 2 adalah normalisasi ERD, wewenang `tech-lead`. Baris 3 dan 4 adalah pertentangan di dalam PRD yang **hanya user** yang bisa menutup. Sisanya adalah batas scope yang dinyatakan, bukan diputuskan diam-diam.

---

## Checklist tahap

- [x] Tahap 1 — feature key, permission, `PlanVisibleSlice` (`backend`) — **selesai 2026-12-10**, nol migration, dua sabotase terbukti merah
- [x] Tahap 2 — katalog produk & layanan — **mendarat** (api + web), 2 migration
- [x] Tahap 3 — artikel & publikasi — **mendarat** (api + web), 1 migration, tiga Resource terpisah
- [x] Tahap 4 — galeri lanjutan: urutkan, keterangan, cover — **mendarat** (api + web), nol migration
- [x] Tahap 4b — runner test `web/` — **mendarat 2026-12-11**, Vitest, **109 test** per 2026-12-17
- [x] Tahap 5 — form builder & kiriman formulir, **nol unggah dokumen**, **plus ekspor** (§0.0g-3) — **mendarat** (api + web), 2 migration
- [x] Tahap 6 — analitik + tiga command scheduler — **mendarat** (api + web), 2 migration
- [~] Tahap 7 — iklan & entitas bersponsor, dikelola manual — **mendarat HANYA di API**, 3 migration. **`web/` nol**: nol halaman admin iklan, nol `sponsored-slot.tsx`, nol pemanggilan `GET /api/ads`
- [~] Tahap 8 — audit `security` **SELESAI** (lima temuan, nol kritis, nol perubahan kode produksi; T4 sengaja diserahkan ke `devops`). Dokumen: progress + `api-contract.md` + checklist `CLAUDE.md` **sudah**; **belum** `docs/erd.md`, `docs/user-flow.md`, `docs/phase4-release-notes.md`
- [ ] `devops` — staging (angka "< 2 detik" untuk empat halaman publik baru), **tiga entri scheduler analitik di production + alarm kalau berhenti** (deploy §8 — `INSERT` gagal kalau mati >2 bulan), pemberian `ads.manage`/`ads.publish` per-anggota (deploy §9), **`TRUSTED_PROXIES` + pemeriksaan `X-Forwarded-For` nginx** (deploy §13, temuan T4), SMTP kalau notifikasi formulir disetujui (pertanyaan terbuka 7)
- [ ] **Verifikasi yang butuh VPS** — nginx menimpa atau menambah `X-Forwarded-For` (T4 tetap hidup kalau menambah), port API tak terjangkau langsung dari internet, bucket R2 **production**, dan ekspor >5000 baris lewat nginx sungguhan
- [ ] **`bun run start` + `curl` tiap route baru** untuk permukaan Tahap 5–7 — tidak butuh VPS, tidak butuh staging, belum dikerjakan
- [ ] `composer audit` — **34 advisory di 8 paket, belum diperiksa siapa pun.** Belum diketahui mana yang menyentuh jalur yang benar-benar dipakai; tidak boleh dibaca sebagai "34 kerentanan" maupun sebagai "aman"

**Urutan kerja**: urutan rencana ditempuh seperti tertulis. Yang tersisa, berurutan menurut apa yang memblokir rilis:

1. **`bun run start` + `curl`** — satu-satunya sisa yang bisa membuat rilis web **gagal boot**.
2. **Tahap 7 bagian `web/`** — tanpa ini acceptance "iklan berlabel" tidak bisa tercentang, dan iklan tidak bisa dikelola dari dashboard.
3. **Tiga dokumen sisa** — `erd.md`, `user-flow.md`, `phase4-release-notes.md`.
4. **`devops`** — T4, scheduler + alarm, pemberian izin iklan, dan verifikasi yang butuh VPS.
5. **`composer audit`** — 34 advisory, belum ada yang melihatnya.

**Yang tidak boleh disimpulkan dari centang di atas:** Phase 4 belum **selesai**, walau ia sudah **diaudit**. Dua kelas temuan terbesarnya — kebocoran data pribadi lewat argumen Resource, dan enam gate tanpa penjaga — keduanya hidup di bawah suite yang hijau sampai ada yang menyerangnya satu per satu, dan audit Tahap 8 menambahkan kelas ketiga: **lima temuan yang seluruhnya berupa test yang tidak ada, bukan gerbang yang bocor.** Gerbang yang benar tanpa test yang menjaganya adalah gerbang yang akan dilepas orang berikutnya tanpa satu test merah — itu persis yang terjadi pada handler tulis ke-27 (T3), di modul yang runner test-nya dipasang khusus untuk mencegahnya.

