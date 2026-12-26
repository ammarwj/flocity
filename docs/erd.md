# ERD — Flocity

Skema fisik PostgreSQL, diturunkan dari PRD §9. Daftar tabel di PRD §9.1 adalah kebutuhan **domain**; dokumen ini yang menentukan bentuk finalnya, mana yang digabung, dan mana yang ditunda.

Status: rancangan Phase 0. Belum ada migration. Perubahan di sini wajib sejalan dengan invarian di `CLAUDE.md` — kalau bertentangan, `CLAUDE.md` yang menang dan dokumen ini yang salah.

---

## Konvensi

Berlaku di semua tabel kecuali disebutkan lain.

| Hal | Aturan |
|---|---|
| Primary key | `id BIGSERIAL` (PRD §9.2 aturan 2) |
| Identifier publik | `ulid CHAR(26) UNIQUE` pada tabel yang idnya pernah muncul di URL atau API (aturan 3) |
| Timestamp | `created_at`, `updated_at` `TIMESTAMPTZ NOT NULL` (aturan 5) |
| Soft delete | `deleted_at TIMESTAMPTZ NULL` hanya pada tabel yang memang perlu dipulihkan |
| Foreign key | selalu nyata, dengan `ON DELETE` eksplisit (aturan 4) |
| Uang | `BIGINT` dalam rupiah penuh, **bukan** `FLOAT` atau `DECIMAL` |
| Teks case-insensitive | `CITEXT` untuk email dan slug |
| Data semi-terstruktur | `JSONB`, tidak pernah `JSON` |
| Enum | kolom `TEXT` + `CHECK`, bukan tipe `ENUM` PostgreSQL — menambah nilai pada tipe enum mengunci tabel |

> **Kenapa bukan tipe `ENUM`.** Menambah satu status baru ke tipe enum PostgreSQL adalah DDL yang tidak bisa di-rollback di dalam transaksi dan mengganggu tabel besar. `TEXT` + `CHECK` memberi jaminan yang sama dengan biaya perubahan yang jauh lebih murah.

Nama tabel jamak, nama kolom FK singular + `_id`. Tabel pivot memakai urutan alfabet dua entitas yang dihubungkan.

---

## 1. Peta relasi

```
                       ┌───────────┐
                       │   users   │
                       └─────┬─────┘
                             │ 1
                             │        ┌──────────────────┐
                        n    ▼        │  platform_roles  │
                   ┌──────────────────┴──┐               │
                   │   entity_members    │  users.platform_role_id ──┘
                   │  (user × entity)    │
                   └──────────┬──────────┘
                              │ n
                              ▼ 1
   ┌──────────────┐     ┌──────────┐     ┌────────────────┐
   │  categories  │◄────┤ entities ├────►│ entity_details │
   │ (self-ref)   │ n:m └────┬─────┘ 1:1 └────────────────┘
   └──────────────┘          │
                             ├──1:n──► entity_media       (galeri, logo, cover)
                             ├──1:n──► entity_links       (kontak + sosial)
                             ├──1:1──► entity_locations ──► villages ──► districts
                             │                                  ──► regencies ──► provinces
                             ├──1:1──► entity_verifications
                             ├──1:n──► entity_slugs        (slug lama, redirect)
                             ├──1:1──► subscriptions ──► plans ──n:m── features
                             │              │
                             │              └──1:n──► invoices ──1:n──► payments
                             │                                    ▲
                             │                          payment_webhooks
                             ├──1:n──► entity_products / entity_services
                             ├──1:n──► entity_articles
                             ├──1:n──► entity_forms ──1:n──► form_fields
                             │                     └──1:n──► form_submissions
                             └──1:n──► profile_events       (analitik)

   public_service_categories ──1:n──► public_services ──► villages
   advertisers ──1:n──► advertisements ──1:n──► advertisement_stats
   audit_logs, notifications, media_files, api_logs   (lintas entitas)
```

---

## 2. User & akses

Dua sumbu terpisah. Ini invarian `CLAUDE.md`, dan bentuk tabelnya yang menegakkannya.

### `users`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | BIGSERIAL | |
| `ulid` | CHAR(26) UNIQUE | |
| `name` | TEXT NOT NULL | |
| `email` | CITEXT UNIQUE NOT NULL | `CITEXT` supaya `Budi@…` dan `budi@…` tidak jadi dua akun |
| `email_verified_at` | TIMESTAMPTZ NULL | PRD §6.1 |
| `password_hash` | TEXT NOT NULL | |
| `platform_role_id` | BIGINT NULL → `platform_roles` | **NULL untuk user biasa.** Hanya staf Flobamora yang punya nilai |
| `status` | TEXT CHECK (`active`,`suspended`,`banned`) | PRD §8.2 |
| `last_login_at` | TIMESTAMPTZ NULL | |

> **Kenapa `platform_role_id` NULL-able dan bukan tabel pivot.** Satu orang tidak pernah punya dua role platform sekaligus; pivot akan mengizinkan keadaan yang tidak punya arti. Sebaliknya, role **entitas** memang jamak — satu orang bisa owner di satu entitas dan operator di entitas lain — itu sebabnya `entity_members` berupa tabel sendiri.

### `platform_roles`, `entity_roles`
Keduanya: `id`, `slug UNIQUE`, `name`, `description`, `is_system BOOLEAN`.

Nilai — platform: `super_admin`, `admin` (PRD §3.1). Entitas: `owner`, `operator` (PRD §3.2).

> **Diperbarui 2026-12-08 (keputusan user).** Sebelumnya empat role per sumbu. `content_operator` dan `verification_officer` dihapus, begitu pula `admin` dan `editor` di sumbu entitas; pembedaan wewenang pindah ke izin per-anggota (lihat `user_platform_permissions`, `entity_member_permissions`). `RoleSeeder` memangkas baris lama, tetapi **menolak menghapus role yang masih dipakai** — ia melaporkannya supaya dimigrasikan sadar, karena memutus `platform_role_id` mengunci orang dari dashboard.

> **Dua tabel terpisah meski bentuknya sama.** Satu tabel `roles` bersama berarti satu salah-join membuat pengelola entitas lolos gate admin platform — bug yang disebut eksplisit di `CLAUDE.md`. Duplikasi struktur di sini lebih murah daripada kelas kesalahan itu. Sesudah 2026-12-08 tidak ada lagi nilai slug yang sama di kedua sumbu, dan itu lapis pertahanan kedua — bukan pengganti pemisahan tabelnya.

### `permissions`, `role_permissions`
`permissions`: `id`, `slug UNIQUE`, `scope TEXT CHECK ('platform','entity')`, `description`.
`role_permissions`: `role_id`, `role_scope TEXT CHECK ('platform','entity')`, `permission_id`, PK gabungan.

`role_scope` menjaga agar permission ber-scope entitas tidak bisa dilekatkan ke role platform. Tanpa kolom itu, satu tabel pivot tidak bisa membedakan `roles.id = 2` milik tabel yang mana.

### `user_platform_permissions`, `entity_member_permissions`

Izin **per-anggota**, di atas izin role. Ditambahkan 2026-12-08 bersama pemangkasan role; inilah yang menjawab frasa "sesuai izin" di PRD §3.2 yang sebelumnya jadi gap §14 poin 8.

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | BIGSERIAL | |
| `user_id` / `entity_member_id` | BIGINT NOT NULL, CASCADE | pemiliknya, beda per sumbu |
| `permission_id` | BIGINT NOT NULL → `permissions` CASCADE | |
| `effect` | TEXT CHECK (`grant`,`deny`) | |
| `granted_by` | BIGINT NULL → `users` ON DELETE SET NULL | aktor, wajib dicatat (PRD §11.2) |
| `reason` | TEXT NULL | |

- `UNIQUE (pemilik, permission_id)` — satu keputusan per permission per orang.
- **Trigger `assert_permission_scope`** menolak permission yang salah sumbu: `entity.gallery.manage` tidak bisa masuk `user_platform_permissions`. `CHECK` biasa tidak bisa melakukan ini — ia tidak boleh membaca tabel lain.

> **Dua tabel, bukan satu `user_permissions` ber-kolom scope.** Alasannya sama dengan `platform_roles` vs `entity_roles`: satu tabel membuat izin entitas bisa nyangkut ke sumbu platform, persis yang `role_permissions.role_scope` dipasang untuk mencegah.

> **Sumbu entitas menunjuk `entity_members`, bukan (user, entity).** Izin ikut mati bersama keanggotaannya, jadi mengeluarkan lalu memasukkan ulang seseorang tidak menghidupkan wewenang lamanya.

> **`deny` ada karena tanpa itu role akan berlipat.** Mencabut satu wewenang dari seorang pengelola hanya bisa lewat role baru, dan setiap kombinasi wewenang melahirkan role baru. Presedens **deny > grant > role** dijawab di satu tempat: `app/Support/PermissionResolver.php`. Penulisannya hanya lewat `PermissionOverrideService`.

### `entity_members`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | BIGSERIAL | |
| `entity_id` | BIGINT NOT NULL → `entities` ON DELETE CASCADE | |
| `user_id` | BIGINT NOT NULL → `users` ON DELETE CASCADE | |
| `entity_role_id` | BIGINT NOT NULL → `entity_roles` | lantai wewenang; sisanya di `entity_member_permissions` |
| `invited_by` | BIGINT NULL → `users` | |
| `accepted_at` | TIMESTAMPTZ NULL | undangan belum diterima = NULL |

- `UNIQUE (entity_id, user_id)` — satu orang satu role per entitas.
- Index `(user_id)` untuk daftar "entitas saya", `(entity_id)` untuk daftar anggota.

Tabel inilah yang menjawab **"One Account – Multiple Entities"** (PRD §3.3) sekaligus kebalikannya: satu entitas dengan beberapa pengelola.

> **Setiap query data entitas melewati tabel ini.** Scope default di Laravel, bukan `where` manual per controller. Lihat invarian isolasi antarentitas di `CLAUDE.md`.

### `user_sessions`
Mengikuti mekanisme session/token Laravel. Dicatat di sini karena PRD §9.1 menyebutnya; bentuk finalnya menunggu keputusan autentikasi lintas subdomain (`flocity.id` ↔ `api.flocity.id`).

---

## 3. Entitas

### `entities`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | BIGSERIAL | |
| `ulid` | CHAR(26) UNIQUE | dipakai di API, bukan `id` |
| `slug` | CITEXT UNIQUE NOT NULL | PRD §9.2 aturan 9 |
| `name` | TEXT NOT NULL | |
| `primary_category_id` | BIGINT NOT NULL → `categories` | kategori di URL publik |
| `short_description` | TEXT NULL | paket Free |
| `status` | TEXT CHECK (`draft`,`published`,`unpublished`,`suspended`) | |
| `published_at` | TIMESTAMPTZ NULL | |
| `catalog_layout` | VARCHAR(10) CHECK (`list`,`grid`) DEFAULT `list` | bentuk katalog di profil publik, dipilih pengelola |
| `article_layout` | VARCHAR(10) CHECK (`list`,`grid`) DEFAULT `list` | bentuk daftar artikel di profil publik, dipilih pengelola |
| `created_by` | BIGINT NOT NULL → `users` | |
| `deleted_at` | TIMESTAMPTZ NULL | |

Index: `(status, primary_category_id)`, `(status, published_at DESC)`, GIN full-text pada `name` + `short_description`.

> **Tidak ada `plan_id` di sini, dan tidak akan pernah ada.** Paket milik `subscriptions`, satu baris per entitas. Lihat invarian langganan di `CLAUDE.md`.

### `entity_details`
Kolom profil yang hanya terisi pada paket berbayar: `description_long`, `cover_media_id`, `operating_hours JSONB`, `custom_cta JSONB`.

> **Kenapa tabel kedua, bukan kolom NULL di `entities`.** `entities` dibaca di setiap halaman direktori dan hasil pencarian; `entity_details` hampir tidak pernah ikut. Memisahkannya menjaga baris direktori tetap ramping, dan `CLAUDE.md` memang mencurigai kolom nullable berpasangan sebagai tanda tabel kedua yang hilang.

`operating_hours` sebagai `JSONB` karena bentuknya bervariasi (buka 24 jam, tutup hari tertentu, dua sesi per hari) dan tidak pernah dicari per-kolom — hanya ditampilkan.

### `entity_slugs`
`id`, `entity_id`, `slug CITEXT UNIQUE`, `created_at`.

Setiap slug lama masuk ke sini saat slug diganti; request ke slug lama dijawab redirect permanen.

> **Tabel ini adalah satu-satunya alasan QR Code yang sudah dicetak tetap berfungsi** (PRD §6.9, §14). Menghapus barisnya sama dengan mematikan stiker yang sudah tertempel di warung orang.

### `categories`
`id`, `slug UNIQUE`, `name`, `parent_id BIGINT NULL → categories`, `tint TEXT NULL`, `sort_order INT`, `is_active BOOLEAN`.

Self-referencing untuk subkategori (PRD §5.2). `tint` menyimpan warna kategori dari skill `design-system` — kategori dinamis, jadi warnanya ikut di baris, bukan di map hardcode di komponen.

### `entity_categories`
Pivot `entity_id` × `category_id`, PK gabungan. Kategori tambahan di luar `primary_category_id`.

### `entity_links`
`id`, `entity_id`, `type TEXT CHECK ('phone','whatsapp','email','website','instagram','facebook','tiktok','youtube','x')`, `value TEXT`, `label TEXT NULL`, `sort_order INT`.

> **Satu tabel untuk kontak dan media sosial**, bukan `entity_contacts` + `entity_social_links` seperti di PRD §9.1. Keduanya adalah "label + nilai + urutan"; memisahkannya menghasilkan dua tabel berstruktur identik dan dua jalur kode untuk satu konsep. Kalau nanti media sosial butuh kolom yang kontak tidak punya, pemisahan dipertimbangkan ulang.

### `entity_locations`
`id`, `entity_id UNIQUE`, `address TEXT`, `village_id`, `district_id`, `regency_id`, `province_id`, `latitude NUMERIC(10,7)`, `longitude NUMERIC(10,7)`, `maps_url TEXT NULL` (tautan Google Maps dari pemilik), `is_primary BOOLEAN`.

Keempat level wilayah disimpan **sekaligus** meski bisa diturunkan dari `village_id`.

> **Denormalisasi yang disengaja.** Filter direktori per provinsi dan kabupaten adalah query paling sering di seluruh aplikasi (PRD §5.3). Menurunkannya lewat tiga join di setiap request lebih mahal daripada empat kolom yang dijaga konsisten saat tulis. Index `(province_id, regency_id, district_id)`.

`UNIQUE (entity_id)` untuk sekarang: satu entitas satu lokasi utama. Multi-lokasi adalah Phase 5 (PRD §13); saat itu constraint dilepas dan `is_primary` mulai berarti.

### `entity_media`
`id`, `entity_id`, `media_file_id`, `collection TEXT CHECK ('logo','cover','gallery','product','article')`, `caption TEXT NULL`, `sort_order INT`.

Menggantikan `entity_galleries` di PRD §9.1 — satu tabel untuk semua lampiran gambar milik entitas, dibedakan `collection`. Batas jumlah foto ditegakkan aplikasi dari `plan_features`, bukan constraint database, karena batasnya dinamis.

### `entity_business_cards`

Kartu nama siap cetak, satu per entitas (fitur paket `business_card`, 2026-12-26). `entity_id` UNIQUE, `design` CHECK `terang`/`blok`/`nusantara`/`custom`, `media_file_id` nullable (gambar latar untuk `custom`, tetap disimpan saat pindah ke template), `text_color`, `fields` jsonb (`{kunci: {text, show, x, y, size}}`, kunci dan batasnya di `App\Support\BusinessCardFields`). Turun paket menahan simpan dan unduh, barisnya tetap ada. Tidak pernah ikut ke response publik.

### `entity_verifications`
`id`, `entity_id`, `status TEXT CHECK ('unverified','pending','verified','rejected','suspended')`, `documents JSONB`, `reviewed_by BIGINT NULL → users`, `reviewed_at`, `notes TEXT`, `expires_at TIMESTAMPTZ NULL`.

> **Status verifikasi tinggal di sini, bukan di `entities`, dan tidak punya relasi apa pun ke `subscriptions` atau `plans`.** Tidak adanya jalur itu adalah caranya skema menegakkan "Verified tidak bisa dibeli" (PRD §8.4). Query yang ingin menurunkan badge verifikasi dari paket harus melintasi dua tabel yang tidak terhubung — dan itu memang disengaja.

---

## 4. Wilayah

`provinces` → `regencies` → `districts` → `villages`, masing-masing `id`, `code TEXT UNIQUE`, `name`, dan FK ke induknya (PRD §9.2 aturan 11).

`code` mengikuti kode wilayah Kemendagri supaya seeder bisa idempotent dan data bisa diperbarui tanpa menebak baris mana yang berubah. Index `(parent_id, name)` untuk dropdown bertingkat.

Tabel ini **tidak** punya `deleted_at` — wilayah yang dimekarkan diurus lewat seeder, bukan soft delete.

---

## 5. Paket & langganan

### `plans` — terpasang Phase 2 Tahap 1 (2026-12-09)
`id`, `ulid CHAR(26) UNIQUE`, `slug UNIQUE`, `name`, `description`, `price_monthly BIGINT`, `price_yearly BIGINT NULL`, `is_active BOOLEAN`, `is_default BOOLEAN NOT NULL DEFAULT false`, `sort_order INT`, timestamps.

`ulid` ditambahkan karena paket muncul di URL admin dan body checkout (konvensi §Konvensi: identifier publik pada tabel yang idnya pernah muncul di API).

`is_default` punya **partial unique index** (`CREATE UNIQUE INDEX ... WHERE is_default`): tepat satu paket boleh jadi default pada satu saat. Ini jawaban "paket mana yang dipakai entitas tanpa baris `subscriptions`" — kode bertanya `plans.is_default`, bukan `plans.slug = 'free'` (CLAUDE.md invarian "tidak ada nama paket di dalam kode", docs/phase2-progress.md §0.3).

Seeder (`PlanSeeder`): empat paket PRD §2.1 (`free`, `basic`, `advance`, `premium`), harga bulanan harfiah dari PRD. `price_yearly` = 10× `price_monthly` (keputusan user 2026-12-09, diskon setara dua bulan). Bukan daftar final — admin mengubahnya lewat dashboard Tahap 3 tanpa deploy.

### `features` — terpasang Phase 2 Tahap 1 (2026-12-09)
`id`, `ulid CHAR(26) UNIQUE`, `key TEXT UNIQUE`, `name`, `type TEXT CHECK ('boolean','limit')`, `unit TEXT NULL`, timestamps.

18 feature key awal diturunkan harfiah dari PRD §2.1 (`FeatureSeeder`): `gallery_max_photos`, `full_description`, `whatsapp_button`, `contact_form`, `basic_analytics`, `no_third_party_ads`, `custom_cover`, `catalog`, `custom_forms`, `articles`, `advanced_analytics`, `custom_cta`, `multi_category`, `subpages`, `max_managers`, `promo_features`, `category_priority`, `priority_support`. `max_managers` ada sebagai baris `features`, tapi **sengaja tidak** mendapat baris `plan_features` di paket mana pun — lihat docs/phase2-progress.md "Perlu keputusan user" poin 6.

### `plan_features` — terpasang Phase 2 Tahap 1 (2026-12-09)
`plan_id`, `feature_id`, `value BIGINT NULL`, `enabled BOOLEAN`, timestamps, PK gabungan `(plan_id, feature_id)`.

> **Inilah tabel yang membuat `if ($plan->name === 'premium')` tidak pernah perlu ditulis.** Kode mengenal `key`, bukan nama paket; admin mengubah batas lewat dashboard tanpa deploy (PRD §2.2 aturan 4, §9.2 aturan 12). Penjawab tunggalnya `FeatureResolver` (Phase 2 Tahap 2, belum ditulis).

### `subscriptions`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id`, `ulid` | | |
| `entity_id` | BIGINT UNIQUE NOT NULL → `entities` | **satu langganan aktif per entitas** |
| `plan_id` | BIGINT NOT NULL → `plans` | |
| `status` | TEXT CHECK (`active`,`grace`,`expired`,`cancelled`) | |
| `billing_period` | TEXT CHECK (`monthly`,`yearly`) | |
| `started_at`, `ends_at` | TIMESTAMPTZ | |
| `cancelled_at` | TIMESTAMPTZ NULL | |

Index `(status, ends_at)` — scheduler kedaluwarsa menyapu kolom ini tiap hari.

Entitas tanpa baris di sini = paket Free. Free tidak membutuhkan baris langganan, dan memaksakannya berarti membuat jutaan baris yang semuanya berarti "tidak berlangganan".

### `subscription_history`
`id`, `entity_id`, `from_plan_id NULL`, `to_plan_id`, `reason TEXT CHECK ('upgrade','downgrade','renewal','expiration','admin')`, `changed_by BIGINT NULL → users`, `created_at`.

Append-only. Tidak pernah di-`UPDATE` maupun di-`DELETE` (PRD §2.2 aturan 11).

### `invoices`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id`, `ulid` | | |
| `number` | TEXT UNIQUE NOT NULL | nomor invoice yang dilihat user |
| `entity_id`, `user_id` | BIGINT NOT NULL | |
| `plan_id` | BIGINT NULL → `plans` ON DELETE SET NULL | hanya jejak, bukan sumber data |
| `plan_name_snapshot` | TEXT NOT NULL | |
| `billing_period_snapshot` | TEXT NOT NULL | |
| `amount` | BIGINT NOT NULL | |
| `status` | TEXT CHECK (`pending`,`paid`,`failed`,`expired`,`refunded`) | PRD §7.3. Satu-satunya penulis: `PaymentNotificationService` |
| `period_start`, `period_end` | TIMESTAMPTZ NOT NULL | **snapshot periode** — lihat di bawah |
| `issued_at`, `due_at`, `paid_at` | TIMESTAMPTZ | `due_at` dihitung dari `config('midtrans.payment_expiry_*')`, nilai yang sama yang dikirim Snap sebagai `custom_expiry` |

`billing_period_snapshot` punya CHECK (`monthly`,`yearly`), sama seperti `subscriptions.billing_period`.

`number` adalah **juga** `order_id` yang dikirim ke Midtrans — satu nilai, bukan dua. `UNIQUE`-nya karena itu bukan kosmetik: dua invoice ber-`order_id` sama membuat webhook tidak bisa menentukan mana yang dibayar. Satu-satunya penghasilnya `InvoiceService`, format `INV-{YYYYMM}-{10 char base32 ULID}` (tidak berurutan — nomor berurutan global membocorkan laju transaksi ke setiap pelanggan yang melihat invoicenya sendiri).

> **Kolom snapshot adalah inti pasal PRD §2.2 aturan 10.** Invoice dirender dari kolomnya sendiri, tidak pernah dari join ke `plans`. Tanpa snapshot, admin yang menaikkan harga paket diam-diam mengubah seluruh riwayat tagihan yang sudah dibayar — dan tidak ada test yang merah karena tidak ada kode yang salah.

> `period_start`/`period_end` **ditambahkan 2026-12-09** (Tahap 4, docs/phase2-progress.md "Perubahan ERD yang diperlukan"): prosa di atas sudah mewajibkan "periode pada saat transaksi" sebagai snapshot, tapi kolomnya tidak ada. Tanpanya periode invoice lama hanya bisa dihitung ulang dari `plans` — persis join yang invarian ini melarang.

`plan_id` nullable `ON DELETE SET NULL` dan **tidak pernah dirender** (`InvoiceResource` membaca kolom `_snapshot`). Paket yang dihapus admin menghilangkan jejaknya, bukan merusak invoice-nya.

### `payments`
`id`, `ulid`, `invoice_id`, `gateway TEXT DEFAULT 'midtrans'`, `gateway_order_id TEXT UNIQUE`, `gateway_transaction_id TEXT NULL`, `payment_type TEXT NULL`, `amount BIGINT`, `status TEXT CHECK (...)`, `fraud_status TEXT NULL`, `paid_at`, `raw_response JSONB`.

`gateway_order_id` `UNIQUE` — satu order Midtrans satu baris, **diperbarui** oleh notifikasi berikutnya, bukan satu baris per notifikasi. Nilainya = `invoices.number`. Notifikasi mentahnya hidup di `payment_webhooks` (append-only); tabel ini adalah keadaan **terkini** satu percobaan bayar.

`status` memakai daftar nilai **persis sama** dengan `invoices.status` (keputusan Tahap 4). `challenge` sengaja **bukan** nilai `status`: `capture` + `fraud_status = 'challenge'` ditulis sebagai `status = 'pending'` + `fraud_status = 'challenge'` — satu fakta, satu kolom. Nilai status yang hanya ada di satu tabel memaksa setiap pembaca memetakan dua daftar enum.

> `raw_response` berisi payload gateway **mentah** — data VA, nomor telepon, identitas pembayar. Kolom ini tidak pernah ikut ke response API mana pun (docs/api-contract.md §5). Serializer yang mengembalikan seluruh model `Payment` membocorkannya, dan `JSONB` tidak bisa diaudit sekali lihat.

### `payment_webhooks`
`id`, `gateway`, `order_id TEXT`, `transaction_status TEXT`, `signature_key TEXT`, `payload JSONB`, `processed_at TIMESTAMPTZ NULL`, `created_at`.

- `UNIQUE (gateway, order_id, transaction_status)` — **constraint inilah yang membuat webhook idempotent.**

> **Idempotensi ditegakkan database, bukan `if` di aplikasi.** Midtrans mengirim notifikasi berulang sebagai perilaku normal, dan dua request yang tiba bersamaan akan lolos pemeriksaan "sudah pernah diproses?" di level aplikasi. Unique constraint tidak bisa dilewati balapan. Notifikasi kembar gagal di `INSERT`, dan kegagalan itu ditangkap sebagai "sudah diproses", bukan sebagai error.

Setiap baris disimpan **sebelum** diproses, termasuk yang tanda tangannya tidak valid — itu jejak audit saat pembayaran dipersoalkan.

> **Baris tak terverifikasi disimpan dengan `gateway = 'midtrans_unverified'`**, bukan `'midtrans'` (keputusan Tahap 4). Alasannya mengikat: `gateway` ikut di kunci unique, jadi notifikasi palsu yang disimpan sebagai `'midtrans'` **menempati** kunci itu — dan notifikasi SAH yang menyusul untuk order + status yang sama gagal `INSERT`, ditafsirkan "sudah diproses", lalu dilewati. Penyerang hanya perlu mengirim satu payload karangan lebih dulu untuk membuat pelanggan membayar tanpa pernah mendapat langganannya.

Tanpa `updated_at` — append-only. Satu-satunya kolom yang pernah diperbarui adalah `processed_at`. Baris ber-`processed_at` NULL yang bertahan adalah alarm, bukan keadaan normal.

> **`INSERT` yang gagal wajib punya savepoint.** Di PostgreSQL satu statement yang gagal membatalkan **seluruh** transaction, dan setiap query sesudahnya membalas `25P02 current transaction is aborted`. Jadi menangkap `QueryException` saja tidak cukup: tanpa `DB::transaction()` di sekelilingnya, notifikasi kembar membalas 500 — dan Midtrans yang menerima 500 mengirim lagi, selamanya. Terbukti lewat test 2026-12-09.

---

## 6. Konten entitas

`entity_products`: `id`, `entity_id`, `name`, `description`, `price BIGINT NULL`, `is_available BOOLEAN`, `sort_order`.
`entity_services`: `id`, `entity_id`, `name`, `description`, `price BIGINT NULL`, `cta JSONB NULL`, `sort_order`.
`entity_articles`: `id`, `ulid`, `entity_id`, `slug`, `title`, `cover_media_id NULL`, `body TEXT`, `status TEXT CHECK ('draft','published')`, `published_at`. `UNIQUE (entity_id, slug)`.
`entity_forms`: `id`, `ulid`, `entity_id`, `name`, `is_active BOOLEAN`, `kind` (`custom` atau `contact`; `contact` = formulir kontak sederhana, paling banyak satu per entitas, di luar jatah `custom_forms`).
`form_fields`: `id`, `form_id`, `type TEXT CHECK ('name','email','phone','text','textarea','radio','checkbox','date','file')`, `label`, `is_required BOOLEAN`, `options JSONB NULL`, `sort_order`.
`form_submissions`: `id`, `ulid`, `form_id`, `entity_id`, `data JSONB NOT NULL`, `ip_hash TEXT NULL`, `submitted_at`.

> **`form_submissions.entity_id` sengaja redundan** (bisa diturunkan lewat `form_id`). Tabel ini berisi data pribadi warga di bawah UU PDP (PRD §6.8, §11.4), dan gate otorisasinya adalah keanggotaan entitas. Menaruh `entity_id` langsung di baris membuat scope isolasi berlaku tanpa join — satu join yang lupa di sini adalah kebocoran data pribadi, bukan bug tampilan.

> **`ip_hash`, bukan `ip`.** Alamat IP pengirim formulir adalah data pribadi yang tidak dibutuhkan utuh; hash cukup untuk rate limit dan deteksi spam.

---

## 7. Layanan publik

`public_service_categories`: `id`, `slug UNIQUE`, `name`, `icon`, `sort_order`.
`public_services`: `id`, `ulid`, `category_id`, `name`, `description`, `phone TEXT`, `alt_phones JSONB NULL`, `website_url TEXT NULL` (situs resmi, http/https), `address`, `village_id`…`province_id`, `latitude`, `longitude`, `operating_hours JSONB`, `source TEXT`, `last_verified_at TIMESTAMPTZ`, `verified_by BIGINT NULL → users`, `is_published BOOLEAN`.

Tidak punya `entity_id` dan tidak punya pemilik — dikelola langsung administrator Flocity tanpa akun pemilik entitas (PRD §5.6).

> **`source` dan `last_verified_at` wajib terisi sebelum `is_published` boleh `true`.** Nomor ambulans yang salah lebih berbahaya daripada nomor ambulans yang tidak ada. PRD §5.6 mewajibkan verifikasi sebelum publikasi; dua kolom ini yang membuat kewajiban itu bisa diperiksa.

---

## 8. Iklan

`advertisers`: `id`, `name`, `contact JSONB`, `entity_id BIGINT NULL → entities`.
`advertisements`: `id`, `advertiser_id`, `title`, `media_file_id`, `target_url TEXT`, `placement TEXT`, `starts_at`, `ends_at`, `status TEXT CHECK ('draft','scheduled','active','paused','ended')`.
`advertisement_stats`: `id`, `advertisement_id`, `date DATE`, `impressions BIGINT`, `clicks BIGINT`, `UNIQUE (advertisement_id, date)`.

Statistik diagregasi harian, bukan satu baris per impresi — lihat §9.

PRD §9.1 menyebut `advertisement_campaigns` dan `advertisement_placements` terpisah. Digabung ke `advertisements.placement` sampai ada kebutuhan nyata satu iklan tayang di beberapa penempatan dengan jadwal berbeda.

---

## 9. Analitik

### `profile_events`
`id BIGSERIAL`, `entity_id`, `type TEXT CHECK ('view','whatsapp','phone','location','catalog','article')`, `occurred_at TIMESTAMPTZ`, `visitor_hash TEXT`, `referrer TEXT NULL`.

Satu tabel untuk semua kejadian, menggantikan `profile_views` + `profile_events` di PRD §9.1 — "view" hanyalah satu `type`.

**Partisi per bulan pada `occurred_at`.** Ini tabel dengan pertumbuhan tercepat di seluruh sistem; tanpa partisi, menghapus data lama berarti `DELETE` besar yang mengunci tabel.

`visitor_hash` = hash dari IP + user agent + salt harian. Cukup untuk "pengunjung unik" (PRD §6.10) tanpa menyimpan identitas.

### `daily_analytics`
`entity_id`, `date DATE`, `views BIGINT`, `unique_visitors BIGINT`, `whatsapp_clicks`, `phone_clicks`, `location_clicks`, `catalog_clicks`, `UNIQUE (entity_id, date)`.

Diisi job harian dari `profile_events`.

> **Dashboard statistik membaca tabel ini, bukan `profile_events`.** Agregasi langsung dari tabel kejadian akan melambat seiring data bertambah, dan pemiliknya tidak akan tahu kenapa halamannya makin lama — hanya tahu bahwa makin lama.

### `search_logs`
`id`, `query TEXT`, `filters JSONB`, `result_count INT`, `created_at`. Tanpa identitas pencari. Dipartisi bulanan dan punya masa simpan terbatas.

---

## 10. Integrasi & sistem

`external_integrations`: `id`, `slug UNIQUE` (`flo_event`), `base_url`, `is_active`.
`external_entity_mappings`: `id`, `integration_id`, `entity_id`, `external_id TEXT`, `external_type TEXT`, `synced_at`. `UNIQUE (integration_id, external_type, external_id)`.
`api_keys`: `id`, `name`, `key_hash TEXT`, `prefix TEXT`, `scopes JSONB`, `last_used_at`, `revoked_at NULL`.
`api_logs`: `id`, `api_key_id NULL`, `method`, `path`, `status_code`, `duration_ms`, `created_at`. Dipartisi bulanan.

Pemetaan ID saja; Flocity dan Flo Event tidak berbagi database (PRD §10.2).

`api_keys` menyimpan **hash**, bukan kunci. Kunci ditampilkan sekali saat dibuat.

`audit_logs`: `id`, `actor_id BIGINT NULL → users`, `actor_type TEXT`, `action TEXT`, `subject_type TEXT`, `subject_id BIGINT`, `changes JSONB`, `ip_hash`, `created_at`.

> **`actor_id` NULL hanya untuk aksi sistem** (scheduler, webhook) dan `actor_type` menjelaskan mana yang mana. Log yang tidak bisa menjawab "siapa" tidak berguna saat insiden — itu sebabnya kolomnya dua, bukan satu.

Wajib dicatat: verifikasi, perubahan paket, pembayaran, refund, perubahan role, publikasi (PRD §9.2 aturan 7).

`media_files`: `id`, `ulid`, `disk TEXT DEFAULT 'r2'`, `path TEXT`, `mime TEXT`, `size_bytes BIGINT`, `width INT NULL`, `height INT NULL`, `checksum TEXT`, `uploaded_by`, `created_at`.

Semua berkas melalui tabel ini. `mime` adalah hasil deteksi **sesudah** konversi — selalu `image/webp` untuk gambar, karena berkas asli tidak disimpan.

`notifications`: mengikuti bentuk notifikasi Laravel, `JSONB` untuk payload.
`reports`: `id`, `reporter_user_id NULL`, `subject_type`, `subject_id`, `reason TEXT`, `status TEXT CHECK ('open','reviewing','resolved','dismissed')`, `handled_by`, `created_at`.

---

## 11. Index yang wajib ada sebelum data nyata masuk

PRD §9.2 aturan 10, PRD §11.1. Direktori nasional tanpa index ini akan melambat pada puluhan ribu baris — dan penambahan index di tabel yang sudah besar jauh lebih mahal.

| Tabel | Index |
|---|---|
| `entities` | `(slug)`, `(status, primary_category_id)`, `(status, published_at DESC)`, GIN FTS `name`+`short_description` |
| `entity_slugs` | `(slug)` |
| `entity_locations` | `(province_id, regency_id, district_id)`, `(entity_id)` |
| `entity_members` | `(user_id)`, `(entity_id)`, `UNIQUE (entity_id, user_id)` |
| `subscriptions` | `(status, ends_at)`, `UNIQUE (entity_id)` |
| `invoices` | `(entity_id, issued_at DESC)`, `(status)`, `UNIQUE (number)` |
| `payments` | `UNIQUE (gateway_order_id)`, `(status)` |
| `payment_webhooks` | `UNIQUE (gateway, order_id, transaction_status)` |
| `profile_events` | `(entity_id, occurred_at DESC)` + partisi bulanan |
| `daily_analytics` | `UNIQUE (entity_id, date)` |
| `public_services` | `(category_id, is_published)`, `(province_id, regency_id)` |
| `form_submissions` | `(entity_id, submitted_at DESC)` |

Partial index untuk kolom yang hampir selalu difilter ke satu nilai:
`CREATE INDEX … ON entities (primary_category_id) WHERE status = 'published';`

---

## 12. Urutan migration

Mengikuti arah dependensi; tiap kelompok bisa di-merge sendiri.

1. `provinces`, `regencies`, `districts`, `villages` + seeder
2. `users`, `platform_roles`, `entity_roles`, `permissions`, `role_permissions`
3. `categories`, `media_files`
4. `entities`, `entity_slugs`, `entity_members`, `entity_details`, `entity_categories`, `entity_links`, `entity_locations`, `entity_media`, `entity_verifications`
5. `plans`, `features`, `plan_features` + seeder
6. `subscriptions`, `subscription_history`, `invoices`, `payments`, `payment_webhooks` — urutan nyata di repo: `…_000083_subscriptions`, `…_000084_subscription_history` (Tahap 2), lalu `…_000085_invoices`, `…_000086_payments`, `…_000087_payment_webhooks` (Tahap 4). `payments` wajib **sesudah** `invoices` (FK), `payment_webhooks` tidak punya FK ke keduanya (ia menyimpan `order_id` sebagai teks, karena notifikasi bisa menyebut order yang tidak kita kenal)
7. `public_service_categories`, `public_services`
8. `entity_products`, `entity_services`, `entity_articles`, `entity_forms`, `form_fields`, `form_submissions`
9. `profile_events`, `daily_analytics`, `search_logs`
10. `advertisers`, `advertisements`, `advertisement_stats`
11. `external_integrations`, `external_entity_mappings`, `api_keys`, `api_logs`
12. `audit_logs`, `notifications`, `reports`

Kelompok 1–4 dan 7 cukup untuk acceptance criteria Phase 1 (PRD §14). Kelompok 5–6 adalah Phase 2.

---

## 13. Tabel PRD §9.1 yang sengaja digabung

PRD §9.1 mendaftar 57 tabel sebagai kebutuhan domain. Sembilan di antaranya tidak muncul sebagai tabel sendiri di sini. Bukan kelupaan — alasannya per baris:

| PRD §9.1 | Jadi | Alasan |
|---|---|---|
| `platform_permissions`, `entity_permissions` | `permissions` + kolom `scope` | Struktur identik; satu tabel dengan `scope` plus `role_permissions.role_scope` memberi jaminan yang sama tanpa dua jalur kode |
| `entity_contacts`, `entity_social_links` | `entity_links` + kolom `type` | Keduanya "label + nilai + urutan" |
| `entity_galleries` | `entity_media` + kolom `collection` | Logo, cover, dan galeri semuanya lampiran gambar milik entitas |
| `public_service_contacts`, `public_service_locations` | kolom di `public_services` | Satu layanan punya satu alamat dan satu nomor utama; `alt_phones JSONB` menampung sisanya. Tabel terpisah berarti join di halaman yang harus cepat saat darurat |
| `service_verifications` | kolom `source`, `last_verified_at`, `verified_by` di `public_services` | Verifikasi layanan publik adalah pembaruan berkala, bukan pengajuan berstatus seperti `entity_verifications` |
| `profile_views` | `profile_events` + `type = 'view'` | View hanyalah satu jenis kejadian |
| `advertisement_campaigns`, `advertisement_placements` | kolom di `advertisements` | Lihat §8 |
| `advertisement_statistics` | `advertisement_stats` | Hanya pemendekan nama |
| `subscription_items` | — | Belum dibuat, lihat §14 poin 5 |

Penggabungan yang terbukti salah dipisah lagi lewat migration biasa. Yang mahal adalah arah sebaliknya: dua tabel yang sudah terisi data sulit digabung.

---

## 14. Gap yang dinyatakan terbuka

Ditulis supaya tidak terlihat seperti kelupaan.

1. **`user_sessions`** — bentuknya menunggu keputusan autentikasi lintas subdomain `flocity.id` ↔ `api.flocity.id`. Pilihan mekanisme menentukan apakah tabel ini dibutuhkan sama sekali.
2. **Mekanisme search** belum diputuskan (PRD §18 poin 9). Rancangan ini mengasumsikan PostgreSQL full-text. Kalau nanti memakai mesin pencari eksternal, index GIN di `entities` berubah jadi job sinkronisasi — tabelnya tidak berubah.
3. **Provider peta** belum diputuskan (PRD §18 poin 8). `latitude`/`longitude` sebagai `NUMERIC` aman untuk semua provider. Kalau butuh query radius ("terdekat dari saya"), PostGIS dipertimbangkan — itu keputusan terpisah, bukan perubahan kolom.
4. **Multi-lokasi per entitas** ditunda ke Phase 5. `UNIQUE (entity_id)` di `entity_locations` dilepas saat itu.
5. **`subscription_items`** (PRD §9.1) tidak dibuat. Satu langganan hari ini punya persis satu paket; tabel item baru berarti saat ada add-on yang dibeli terpisah.
6. **Masa simpan** `profile_events`, `search_logs`, dan `api_logs` belum ditentukan. Partisi sudah disiapkan; kebijakan retensinya keputusan produk, bukan teknis.
7. **Refund** punya status di `invoices` dan `payments` tetapi belum punya alur. PRD §8.6 menyebut "prosedur yang sesuai" tanpa merincinya. Sampai prosedurnya ada, `payments.manage` tidak di-seed ke role mana pun.

**Tertutup 2026-12-08:**

8. ~~**Izin per-anggota.** PRD §3.2 menulis "sesuai izin" untuk Admin dan Operator entitas, sedangkan `entity_members` hanya punya `entity_role_id` — izin per-role, bukan per-anggota.~~ → Terjawab keputusan user: role dipangkas jadi dua per sumbu dan izin per-anggota dibuat (`user_platform_permissions`, `entity_member_permissions`). PRD §3.1–§3.5 diperbarui.
