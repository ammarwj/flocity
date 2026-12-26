# Kontrak API Flocity

Satu-satunya sumber bentuk response. Ditulis sebelum controller Phase 1 supaya `web` dan `api` tidak menyusun kontrak masing-masing.

Kalau sebuah endpoint menyimpang dari aturan di sini, yang salah endpoint-nya — kecuali ada alasan yang ditulis di dokumen ini lebih dulu.

---

## 1. Keputusan yang mendasari (2026-12-08)

| Hal | Keputusan | Asal |
|---|---|---|
| Auth | JWT bearer di header `Authorization` | keputusan user |
| Search | **PostgreSQL FTS** + index GIN, `pg_trgm` untuk typo ringan | keputusan user, menutup PRD §18 poin 9 |
| Peta | **Ditunda.** Phase 1 memakai pilihan wilayah berjenjang + alamat teks; `latitude`/`longitude` tetap ada di schema tapi belum diisi lewat peta | keputusan user, PRD §18 poin 8 tetap terbuka untuk Phase 3 |

Konsekuensi keputusan peta: acceptance "atur lokasi" Phase 1 dipenuhi tanpa provider peta. Jangan memasang Leaflet/Google Maps di Phase 1 — itu scope creep, dan providernya belum diputuskan.

---

## 2. Bentuk response

### Sukses — satu objek

```json
{ "data": { "id": "01J…", "name": "…" } }
```

### Sukses — koleksi berhalaman

```json
{
  "data": [ … ],
  "meta": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 }
}
```

Laravel `JsonResource` + `ResourceCollection` menghasilkan bentuk ini sendiri lewat `paginate()`. **Jangan** menulis pembungkus sendiri.

### Error validasi — 422

```json
{
  "message": "Data yang dikirim tidak valid.",
  "errors": { "name": ["Nama entitas wajib diisi."] }
}
```

Bentuk bawaan Laravel. Frontend menampilkan `errors.<field>` **inline di field**, bukan toast (CLAUDE.md "UI & design system").

### Error lain

| Kode | Kapan | Badan |
|---|---|---|
| 401 | token tidak ada, kedaluwarsa, atau rusak | `{ "message": "…" }` |
| 403 | terautentikasi tapi tidak berhak (bukan anggota, izin kurang) | `{ "message": "…" }` |
| 404 | tidak ada, **atau** ada tapi bukan hak pemanggil dalam konteks publik | `{ "message": "…" }` |
| 429 | rate limit | `{ "message": "…" }` + header `Retry-After` |

> **403 vs 404 adalah keputusan kebocoran informasi, bukan selera.** Di dashboard (sudah login, konteks "entitas saya") pakai **403** — pemanggil memang berhak tahu entitas itu ada tapi bukan miliknya, dan `EntityIsolationTest` menguji 403. Di konteks publik, entitas yang belum dipublikasikan harus **404**, bukan 403: 403 memberi tahu orang luar bahwa slug itu terpakai.

Pesan `message` berbahasa Indonesia dan ditujukan ke pengguna nonteknis. Jangan pernah membocorkan nama tabel, nama kolom, atau query di dalamnya.

---

## 3. Identifier

> **Primary key auto-increment tidak pernah keluar dari API.** (PRD §9.2 aturan 3)

| Konteks | Identifier |
|---|---|
| Entitas di URL publik | `slug` — `flocity.id/<kategori>/<slug>` |
| Entitas di API dashboard | `ulid` |
| User | `ulid` |
| Media | `ulid` |
| Kategori, wilayah | `slug` / `code` |

`id` BIGINT hanya untuk FK internal dan tidak pernah muncul di JSON.

---

## 4. Flag turunan

> **Klien tidak menyusun ulang aturan server.** (CLAUDE.md)

API menerbitkan hasil keputusannya, bukan bahan mentah untuk dihitung ulang frontend:

| Flag | Arti |
|---|---|
| `is_published` | profil tampil di direktori |
| `verification_status` | `unverified` / `pending` / `verified` / `rejected` |
| `can_edit`, `can_publish`, `can_upload_photo`, `can_manage_members` | hasil policy untuk pemanggil **ini** |
| `gallery_limit`, `gallery_used` | batas paket, dibaca `FeatureResolver::limit($entity, 'gallery_max_photos')` dari `plan_features` (Phase 2 Tahap 2, 2026-12-09) — bukan lagi nilai Free tetap |
| `plan` | `{slug, name}` — paket EFEKTIF entitas saat ini (`FeatureResolver::plan()`), dari tanggal `subscriptions.ends_at` + grace, bukan dari kolom `status` mentah. Frontend membaca `plan.slug` hanya untuk tampilan (nama paket), **tidak pernah** untuk `if (plan.slug === 'premium')` — aturan batas selalu lewat flag turunan lain (`gallery_limit`, dll), tidak pernah dihitung ulang dari nama paket ini |
| `subscription_active` | `true` kalau entitas punya baris `subscriptions` (apa pun statusnya — aktif, grace, bahkan yang sudah lewat grace tapi baris-nya masih ada). **Bukan** flag "paket berbayar masih berlaku" — itu sudah tercermin di `gallery_limit` dkk. Dipakai UI untuk membedakan "belum pernah berlangganan" dari "pernah berlangganan" |
| `subscription_ends_at` | tanggal akhir periode baris `subscriptions` saat ini, `null` kalau `subscription_active` `false` |

**Flag turunan Phase 4** (2026-12-17), seluruhnya di `EntityResource` dan seluruhnya **hanya menambah** field. Yang berakhiran `_limit` dibaca dari `plan_features`; yang berawalan `can_` adalah hasil policy untuk pemanggil **ini**:

| Flag | Arti |
|---|---|
| `can_manage_catalog`, `catalog_limit`, `catalog_used` | katalog produk & layanan (`catalog_max_items`) |
| `can_manage_articles` | menulis & mengubah artikel, **termasuk draft** |
| `can_publish_articles` | mengubah status jadi `published` — **sumbu terpisah** dari `can_manage_articles` |
| `articles_limit`, `articles_used` | `articles_max` |
| `can_manage_forms`, `forms_limit`, `forms_used` | `custom_forms` |
| `form_fields_limit` | `form_fields_max`. **Basic bernilai 0** dan itu disengaja: Basic nol formulir, jadi batas field-nya tidak punya pembaca |
| `can_view_form_submissions` | izin `entity.forms.submissions.view` |
| `can_delete_form_submissions` | **kepemilikan**, bukan izin — `owner` saja. Juga gate ekspor. Nilainya `false` untuk operator berizin apa pun dan untuk staf platform |
| `can_view_analytics`, `analytics_history_days` | `basic_analytics` + batas periode |
| `can_view_analytics_breakdown` | `advanced_analytics` — rincian per jenis kejadian |

Seluruh `*_limit` dan `*_used` bernilai **0 untuk bukan-anggota**, bukan `null` dan bukan dihilangkan: nol adalah angka yang klien bisa render tanpa cabang.

**Yang sengaja TIDAK ada**: `is_sponsored` di hasil direktori. Keputusan user 2026-12-17 — iklan hidup di slot terpisah, direktori tetap murni relevansi. Nol kemunculan di `api/app/`, dan itu diverifikasi `grep`, bukan diasumsikan.

Iklan membawa penandanya sendiri: `PublicAdResource` **selalu** menyertakan `label` (nilainya `Advertisement::LABEL`). Tidak ada bentuk response yang bisa menyatakan "iklan tanpa label".

Frontend **tidak pernah** menulis `if (role === 'owner')`. Role bukan wewenang — wewenang datang dari izin per-anggota (PRD §3.4), jadi satu-satunya pembaca yang benar adalah flag di atas.

**Bentuk penolakan gate paket** (Phase 2 Tahap 2, docs/phase2-progress.md §0.4): upload yang melewati batas paket membalas `403` dengan body `{"message": "...", "feature": "<key>", "limit": <int>}`. Beda dari 403 izin/role polos (`{"message": "..."}` saja, tanpa `feature`) — frontend membedakan dua 403 ini dari ada-tidaknya key `feature`, bukan dari angka status. `402 Payment Required` TIDAK dipakai di mana pun.

**Perubahan ini HANYA menambah field** (`plan`, `subscription_active`, `subscription_ends_at`) dan mengubah ISI `gallery_limit` (tetap integer, sebelumnya selalu bernilai batas Free) — tidak menghapus atau mengubah tipe field yang sudah ada. **Tidak breaking** bagi web yang sudah ter-deploy; web lama yang belum membaca field baru tetap jalan.

---

## 5. Yang tidak pernah ada di response publik

Serializer yang mengembalikan seluruh model adalah kebocoran yang menunggu (CLAUDE.md "Keamanan"):

- email dan telepon **pemilik** (beda dari kontak publik entitas, yang memang untuk ditampilkan)
- `latitude`/`longitude` kalau entitas menandainya privat
- kolom internal: `created_by`, `deleted_at`, `*_id` numerik
- apa pun dari `form_submissions`
- `platform_role_id` mentah — pakai flag `is_platform_staff`
- **`payments.raw_response`** (Phase 2 Tahap 4) — payload gateway mentah: data VA, nomor telepon, identitas pembayar. Ia `JSONB`, jadi tidak bisa diaudit sekali lihat
- **`payment_webhooks.*` seluruhnya** — termasuk `signature_key` dan `payload`
- `invoices.plan_id` dan PK auto-increment invoice/payment — `InvoiceResource` mengekspos `ulid` sebagai `id` dan membaca kolom `_snapshot`

**Phase 4 (2026-12-17) — daftar ini sebelumnya kosong untuk modul-modul di bawah, dan kekosongan itu sendiri yang jadi masalah.** Kolom berikut **tidak pernah** ada di response mana pun, publik maupun dashboard, kecuali disebutkan sebaliknya:

| Kolom | Tidak pernah muncul di | Kenapa |
|---|---|---|
| `form_submissions.ip_hash` | **mana pun**, termasuk ke owner | ia ada untuk rate limit & forensik, bukan untuk dibaca. Hash ber-salt tetap pengenal |
| `form_submissions.data` mentah | response **publik** dan **daftar** kiriman | daftar hanya `id` + `submitted_at`. Isi kiriman hanya di endpoint detail, dan hanya dalam bentuk `answers` yang sudah dipetakan ke label |
| `profile_events.visitor_hash` | **mana pun** | pemilik entitas melihat **angka**, bukan daftar pengunjung. Nol kemunculan di seluruh response — diverifikasi lewat serangan, bukan lewat `grep` saja |
| `profile_events.referrer` | **mana pun** | disimpan tanpa userinfo, query, dan fragment; tetap tidak diterbitkan |
| `advertisements.target_url` **mentah** | response **publik** `/api/ads` | publik hanya menerima `target.host`. URL penuh hanya di endpoint admin. Pengalihan selalu dari database, tidak pernah dari parameter request |
| `advertisers.contact` | response **publik** | data pribadi pengiklan. Admin boleh; pengunjung tidak |
| `public_services.verified_by` | response **publik** | warga perlu tahu **kapan** dan **dari sumber apa**, bukan **siapa** (Phase 3) |
| **id numerik apa pun** | response **publik** dan dashboard | identifier publik selalu `ulid`/`slug`. Termasuk `form_id`, `entity_id`, `media_file_id`, `advertiser_id`, `plan_id` |

> **Bentuk daftar vs detail tidak pernah dipilih lewat argumen posisi pada Resource.** Laravel `::collection()` → `mapInto` mengirim **kunci koleksi** sebagai argumen kedua constructor, jadi baris indeks 0 memakai bentuk daftar (karena `0` falsy) dan **baris 1 ke atas memakai bentuk detail**. Kelas bug ini sudah terjadi dua kali di Phase 4 — sekali membocorkan nama/email/telepon warga di endpoint daftar kiriman — sementara 707 test hijau, karena nol test memeriksa baris kedua.
>
> Sekarang: dua Resource terpisah per bentuk (`FormSubmissionListResource` / `FormSubmissionDetailResource`), dan audit 2026-12-17 memastikan **nol Resource dengan constructor kustom** dan **nol `::collection()` berargumen kedua** di seluruh `api/app/` — kelas bug ini mustahil secara konstruksi, bukan sekadar diperbaiki di dua tempat. Setiap test endpoint daftar memakai **minimal dua baris**.

---

## 6. Endpoint Phase 1

Tanda: **P** publik tanpa token, **A** butuh token.

### Publik

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/directory` | **P** daftar entitas terpublikasi; `?q=`, `?category=`, `?province=`, `?regency=`, `?page=`, `?per_page=` (1 sampai 100, bawaan 20; berlaku juga di `/api/public-services`) |
| GET | `/api/entities/{slug}/public` | **P** profil publik; 404 kalau belum dipublikasikan |
| GET | `/api/categories` | **P** pohon kategori aktif |
| GET | `/api/plans` | **P** daftar paket **aktif** (`Plan::active()`), terurut `sort_order` — prasyarat halaman harga publik `/paket` (Phase 2 Tahap 8). Lihat bentuk response di bawah |
| GET | `/api/regions/provinces` | **P** |
| GET | `/api/regions/provinces/{code}/regencies` | **P** |
| GET | `/api/regions/regencies/{code}/districts` | **P** |
| GET | `/api/regions/districts/{code}/villages` | **P** |

> Route publik **wajib tetap terbuka tanpa token** (PRD §19 poin 3–4). Guard `auth:api` dipasang per grup, tidak pernah global — `PublicRouteNoGuardTest` menjaga ini.

**`GET /api/plans`** — `PlanController` (namespace `Api`, beda dari `Api\Admin\PlanController` yang CRUD). Resource **`PlanPublicResource`**, terpisah dari `Admin\PlanResource`: identifier `id` adalah `ulid` (sama yang dipakai body `POST /api/entities/{ulid}/checkout`), **tidak** ada `is_active`, `created_at`, `updated_at`, maupun PK auto-increment. Balasan:

```jsonc
{
  "data": [
    {
      "id": "01J…",
      "slug": "lanjutan",
      "name": "Paket Lanjutan",
      "description": "…",
      "price_monthly": 50000,
      "price_yearly": 500000,
      "is_default": false,
      "sort_order": 1,
      "features": [
        { "key": "gallery_max_photos", "name": "Foto galeri", "type": "limit", "unit": "count", "value": 30, "enabled": true }
      ]
    }
  ]
}
```

`is_default` diterbitkan supaya halaman harga bisa menandai paket gratis tanpa menebak slug/nama-nya (invarian "tidak ada nama paket di dalam kode"). Paket yang admin matikan (`is_active = false`) hilang dari daftar ini, tapi entitas yang sedang berlangganan padanya **tidak** kehilangan fiturnya — `FeatureResolver` tidak disentuh oleh endpoint ini. Perubahan `plan_features` lewat `PUT /api/admin/plans/{ulid}/features` terlihat di sini pada request berikutnya tanpa restart, sama seperti jalur dashboard.

### Dashboard entitas

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/entities` | **A** entitas yang bisa diakses pemanggil (PRD §3.3) |
| POST | `/api/entities` | **A** pembuatnya jadi `owner` |
| GET | `/api/entities/{ulid}` | **A** |
| PUT | `/api/entities/{ulid}` | **A** |
| POST | `/api/entities/{ulid}/publish` | **A** butuh `entity.publish`. Email pemanggil belum dikonfirmasi: 403 + `code: email_verification_required`. Ditangguhkan admin: 403 + `code: entity_suspended` |
| POST | `/api/entities/{ulid}/unpublish` | **A** ditangguhkan admin: 403 + `code: entity_suspended` |
| GET | `/api/entities/{ulid}/qr` | **A** `?format=svg` (default). **Body biner, bukan JSON** — satu-satunya di Phase 1. PNG belum bisa: `imagick` tidak ada di Dockerfile |
| POST | `/api/entities/{ulid}/media` | **A** upload → WebP, maks 10MB, ditegakkan server. Diperkecil ke batas `config/media.php` (logo 512, cover 1920, galeri 1600 px), rasio tetap; `width`/`height` di response adalah ukuran tersimpan |
| DELETE | `/api/entities/{ulid}/media/{mediaUlid}` | **A** |
| GET/PUT | `/api/entities/{ulid}/location` | **A** wilayah berjenjang + alamat |
| GET/PUT | `/api/entities/{ulid}/links` | **A** kontak & media sosial |
| GET/POST/DELETE | `/api/entities/{ulid}/members` | **A** butuh `entity.members.manage` |
| PUT/DELETE | `/api/entities/{ulid}/members/{memberUlid}/permissions` | **A** owner saja (PRD §3.4) |
| GET | `/api/invitations` | **A** undangan tertunda milik pemilik token saja; isi entitas tidak ikut |
| POST | `/api/invitations/{memberUlid}/accept` | **A** pemilik undangan saja (milik orang lain 404); ditolak saat masuk-sebagai |
| DELETE | `/api/invitations/{memberUlid}` | **A** tolak undangan tertunda; keanggotaan yang sudah diterima 404 |
| GET | `/api/invitation-links/{token}` | **P** tautan dari email: entitas, pengundang, email, `needs_password`. Salah/kedaluwarsa/terpakai: 404 sama |
| POST | `/api/invitation-links/{token}/complete` | **P** akun hasil undangan buat kata sandi + terima + token login. Akun lama: 409 |
| POST | `/api/invitation-links/{token}/accept` | **A** akun lama menerima lewat tautan; tautan email lain 404 |
| PUT | `/api/account/email` | **A** `email` + `current_password`, hanya selama email belum dikonfirmasi (sudah: 409). Mengirim tautan konfirmasi ke alamat baru |
| POST | `/api/account/initial-password` | **A** hanya akun `must_change_password`; akun biasa 409 |
| POST | `/api/entities/{ulid}/checkout` | **A** butuh `entity.subscription.manage` — Phase 2 Tahap 4. Entitas orang lain → **403**, bukan 404. Staf platform ber-`entities.manage` **juga 403**: `SubscriptionPolicy` sengaja tanpa `before()`, membelanjakan uang entitas bukan wewenang moderasi |

**`POST /api/entities/{ulid}/checkout`** — body: `{"plan": "<ulid paket>", "billing_period": "monthly"|"yearly"}`. Paket dirujuk **ulid**, dan `exists` menyaring `is_active` (paket yang admin matikan tidak bisa dibeli walau klien masih menyimpan ulid-nya dari halaman harga lama → 422).

> **Tidak ada field nominal di body ini, dan itu disengaja.** Tidak ada `amount`, `price`, maupun `gross_amount` — harga dibaca `InvoiceService` dari `plans` saat penerbitan, satu kali, lalu dibekukan ke invoice. Field harga di body checkout adalah cara paling langsung untuk membeli paket Premium seharga seribu rupiah; field semacam itu yang menumpang **diabaikan total** (diuji).

Balasan **201**:

```json
{
  "snap_token": "…",
  "redirect_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/…",
  "invoice": {
    "id": "01J…",
    "number": "FC_INV_202612_0A1B2C3D4E",
    "plan_name": "Paket Lanjutan",
    "billing_period": "monthly",
    "amount": 50000,
    "status": "pending",
    "period_start": "…", "period_end": "…",
    "issued_at": "…", "due_at": "…", "paid_at": null
  }
}
```

`invoice.plan_name` dan `invoice.amount` adalah **snapshot** — dibaca dari kolom `_snapshot` invoice, tidak pernah dari join ke `plans` (PRD §2.2 aturan 10). Harga paket yang admin ubah sesudahnya **tidak** mengubah invoice ini. `plan_id`, `entity_id`, `user_id`, dan PK auto-increment tidak pernah ada di response (§3).

Checkout **tidak** mengaktifkan langganan. Invoice lahir `pending` dan hanya webhook terverifikasi yang mengubahnya, dengan satu pengecualian di bawah.

**Upgrade prorata dan kode diskon (keputusan user 2026-12-23).** Ditambahkan, tidak ada field yang berubah arti:

- Body checkout menerima `discount_code` (opsional, teks kode saja). Nominal potongan tetap dihitung server dari baris `discount_codes`. Kode yang tidak berlaku membalas **422** pada `discount_code`.
- Balasan checkout punya `settled` (boolean). `settled: true` berarti kode diskon menutup seluruh tagihan: invoice langsung `paid` bernominal 0 lewat `ZeroAmountSettlementService`, paket aktif, `snap_token` dan `redirect_url` **null**, tanpa baris `payments`. Inilah satu-satunya jalur `paid` selain webhook.
- `invoice` menambah `list_price` (null pada invoice lama), `credit_amount`, `credit_description`, `discount_code` (snapshot, null tanpa kode), `discount_amount`. `amount` tetap yang ditagih: `list_price - discount_amount - credit_amount`.
- **`GET /api/entities/{ulid}/checkout-quotes[?code=]`** (gate sama dengan checkout, throttle `checkout-quotes` 30/menit per akun): `{"data": [{plan: {id, slug, name}, billing_period, list_price, credit_amount, credit_description, discount_amount, discount_error, amount_due, is_upgrade, available, requires_payment}], "discount": {code, type, value} | null}`. Kode yang tidak ada, dimatikan, belum mulai, atau berakhir membalas 422 dengan pesan yang **sama**; kuota habis dan "sudah dipakai entitas ini" punya pesan sendiri. Kode yang berlaku tapi tidak cocok dengan paket/periode tertentu muncul sebagai `discount_error` per baris.
- **Admin `/api/admin/discount-codes`** (gate `discount_codes.manage`, tidak di lantai role `admin`): `GET` daftar (paginasi, dengan `redeemed_count`, `held_count`, `state`), `POST` buat, `GET /{ulid}` detail + `redemptions` (maks. 100 invoice), `PUT /{ulid}` ubah. Tanpa DELETE; `code` tidak bisa diubah.

**Langganan, riwayat, dan invoice — Phase 2 Tahap 5 & 7** (belum didokumentasikan sebelumnya di bagian ini; ditambahkan sekaligus):

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/entities/{ulid}/subscription` | **A** butuh `entity.subscription.manage`. Lihat paket efektif + jadwal downgrade — Tahap 5 |
| POST | `/api/entities/{ulid}/subscription/downgrade` | **A** sama, `throttle:10,1`. Jadwalkan downgrade (akhir periode) — Tahap 5 |
| DELETE | `/api/entities/{ulid}/subscription/downgrade` | **A** sama, `throttle:10,1`. Batalkan downgrade terjadwal (NO-OP kalau tidak ada) — Tahap 5 |
| GET | `/api/entities/{ulid}/subscription/history` | **A** sama, gate `SubscriptionPolicy::subscribe()`. Riwayat perubahan paket, terbaru dulu, READ-ONLY — Tahap 7 |
| GET | `/api/entities/{ulid}/invoices` | **A** butuh `entity.subscription.manage` (gate `InvoicePolicy::viewAnyForEntity()`). Daftar invoice entitas ini — Tahap 7 |
| GET | `/api/invoices/{ulid}` | **A** pengelola berizin di entitas invoice ITU **atau** staf platform ber-`payments.view` (`InvoicePolicy::view()`). Detail satu invoice, dirender dari kolom `_snapshot` — Tahap 7 |
| GET | `/api/invoices/{ulid}/pdf` | **A** gate SAMA dengan baris di atas, `InvoicePolicy::view()` — bukan gate baru. Unduh invoice sebagai PDF (keputusan user 2026-12-10). Non-JSON **KEDUA** di Flocity setelah QR Code: balasan `Content-Type: application/pdf`, body biner (bukan JSON), header `Content-Disposition: attachment; filename="invoice-<number>.pdf"`. Blade hanya membaca kolom `_snapshot` yang sama — PDF lama tidak berubah saat admin menaikkan harga paket |
| POST | `/api/invoices/{ulid}/payment` | **A** butuh `entity.subscription.manage` di entitas invoice (staf ber-`payments.view` saja: 403), throttle `subscription-write`. Lanjutkan atau ganti metode bayar invoice `pending`. Metode belum dipilih: token baru untuk invoice yang sama. Sudah dipilih: order lama dibatalkan di Midtrans, invoice pengganti terbit (harga, kredit, dan kode diskon dihitung ulang). Balasan `{"data": {snap_token, redirect_url, settled, invoice}}`, dan `invoice.id` bisa berbeda dari yang diminta. Sudah dibayar atau tidak `pending`: 409. Paket tidak dijual lagi: 422. Midtrans tidak menjawab: 503 |

`GET /subscription/history` membalas array `data[]` berisi `{id, from_plan: {slug, name} | null, to_plan: {slug, name}, reason, changed_by, created_at}`. `from_plan`/`to_plan` dibaca dari `plans` **saat ini** (bukan snapshot) — nama paket di baris riwayat lama ikut berubah kalau admin mengubah nama paket, karena riwayat langganan menjawab "paket apa yang pernah dipakai", bukan "berapa yang pernah ditagih" (itu urusan invoice, yang snapshot). `reason ∈ upgrade, downgrade, renewal, expiration, admin`.

`GET /invoices/{ulid}` menambah `payment_method` (nama metode, `null` = belum dipilih); daftar tidak membawanya. `GET /invoices/{ulid}` dan `GET /entities/{ulid}/invoices` memakai `InvoiceResource` yang sama dengan body `invoice` di balasan checkout di atas — satu bentuk, dua jalan masuk. **Tidak ada** endpoint yang mengubah status invoice/payment menjadi `paid`: rute itu tidak ada sama sekali, bukan ditolak gate (CLAUDE.md "Pembayaran" — admin tidak boleh mengubah `pending` jadi `paid` tanpa bukti sah, dan prosedurnya belum ada).

### Webhook pembayaran

| Method | Path | Catatan |
|---|---|---|
| POST | `/api/webhooks/midtrans` | **P** — publik sepenuhnya, di luar seluruh grup `auth:api`, `throttle:60,1` |

> **Rute publik yang menerima uang, dan itu benar.** Midtrans tidak punya token kita; yang mengotentikasi request ini adalah `signature_key` di dalam payload — `sha512(order_id + status_code + gross_amount + server_key)`, dibandingkan `hash_equals()`. `gross_amount` masuk hash **apa adanya sebagai string** (`"20000.00"`); cast ke int/float menghasilkan hash berbeda dan menolak setiap notifikasi yang sah. Rute ini terdaftar **sengaja** sebagai publik di `PublicRouteNoGuardTest` supaya audit berikutnya tidak membacanya sebagai kebocoran.

Balasan:

| Keadaan | Status | Body |
|---|---|---|
| Tanda tangan valid, notifikasi baru | `200` | `{"message": "Notifikasi diterima."}` — job pemrosesan di-dispatch |
| Notifikasi **kembar** (sudah pernah tiba) | `200` | `{"message": "Notifikasi sudah diterima."}` — **tanpa** dispatch ulang |
| Tanda tangan **tidak valid** | `403` | `{"message": "Tanda tangan notifikasi tidak valid."}` — baris tetap disimpan (jejak audit), job **tidak** dijalankan |
| Payload tak dikenali (tanpa `order_id`/`transaction_status`) | `422` | `{"message": "Notifikasi tidak dikenali."}` — **tidak** disimpan |

Notifikasi kembar dibalas **200, bukan 500**: idempotensinya dari `UNIQUE (gateway, order_id, transaction_status)` di database, dan Midtrans yang menerima 500 akan mengirim lagi selamanya.

Pemetaan status Midtrans → status internal, **eksplisit**, tanpa `else` yang menelan:

| Midtrans | Internal | Aktivasi |
|---|---|---|
| `settlement`, atau `capture` + `fraud_status=accept` | `paid` | **ya** |
| `capture` + `fraud_status=challenge` | `pending` (+ `fraud_status=challenge`) | tidak |
| `capture` + `fraud_status=deny` | `failed` | tidak |
| `pending` | `pending` | tidak |
| `deny`, `cancel` | `failed` | tidak |
| `expire` | `expired` | tidak |
| `refund`, `partial_refund` | `refunded` | tidak (alur refund sengaja di luar Phase 2) |
| **apa pun yang lain** | **tidak diubah** | tidak — dicatat sebagai warning |

Nominal dan paket yang diaktifkan dibaca dari **invoice milik sistem**, tidak pernah dari payload. `gross_amount` payload yang **lebih kecil** dari `invoices.amount` → ditolak (`failed`), langganan tidak aktif, selisih dicatat di audit log.

#### Body request — diverifikasi dari `app/Http/Requests/Entity/`, 2026-12-09

Tabel path di atas pernah dipakai tanpa bagian ini dan menghasilkan dua kesalahan nyata: `agree_terms` yang hilang membuat setiap pembuatan entitas gagal validasi, dan bentuk `links` yang ditebak membuat PUT-nya ditolak. Path saja bukan kontrak.

```jsonc
// POST /api/entities
{
  "name": "Warung Kopi Flores",
  "category": "bisnis-dan-umkm",   // SLUG, bukan category_id
  "short_description": "…",        // nullable, maks 500
  "agree_terms": true              // WAJIB, dan harus `accepted`
}

// PUT /api/entities/{ulid}/links
// `links` wajib `present` — array kosong = hapus semua, bukan "tidak diubah".
{
  "links": [
    { "type": "whatsapp", "value": "628…", "label": null }
  ]
}
// type ∈ phone, whatsapp, email, website, instagram, facebook, tiktok, youtube, x
// maks 20 baris

// PUT /api/entities/{ulid}/location
// Semua nullable. Wilayah berjenjang + alamat teks; latitude/longitude
// ADA di schema tapi tidak diterima di sini — peta ditunda ke Phase 3.
{
  "address": "Jl. …",
  "maps_url": "https://maps.app.goo.gl/…", // hanya Google Maps; tidak dikirim = tidak diubah
  "province_code": "53",
  "regency_code": "5306",
  "district_code": null,
  "village_code": null
}

// POST /api/entities/{ulid}/members
// Mengundang user yang SUDAH terdaftar (`exists:users,email`). Email yang
// belum punya akun ditolak — belum ada alur undangan ke orang baru di Phase 1.
{ "email": "operator@contoh.id" }
```

### Admin platform

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/admin/users` | **A** `users.view` |
| PUT | `/api/admin/users/{ulid}/status` | **A** `users.manage` |
| PUT | `/api/admin/users/{ulid}/platform-role` | **A** `users.platform_role.manage` — super admin saja |
| PUT/DELETE | `/api/admin/users/{ulid}/permissions` | **A** super admin saja |
| GET | `/api/admin/entities` | **A** `entities.view` |
| PUT | `/api/admin/entities/{ulid}/status` | **A** `entities.manage` |
| GET/POST/PUT | `/api/admin/categories` | **A** `categories.manage` |
| GET/PUT | `/api/admin/verifications` | **A** `verifications.manage` |
| GET | `/api/admin/audit-logs` | **A** `audit_logs.view` |
| GET | `/api/admin/plans` | **A** `plans.view` — Phase 2 Tahap 3 |
| POST | `/api/admin/plans` | **A** `plans.manage` |
| PUT | `/api/admin/plans/{ulid}` | **A** `plans.manage`. `is_default = true` memindahkan default dari paket lama dalam satu transaction (`PlanConfigurationService`) |
| PUT | `/api/admin/plans/{ulid}/features` | **A** `plans.manage`. Sync (bukan merge) seluruh `plan_features` milik paket ini — `{"features": [{"key": "...", "value": 10}]}`. Perubahan terlihat di `GET /api/entities/{ulid}` pada request berikutnya tanpa deploy (`FeatureResolver` membaca `plan_features` langsung dari DB) |
| GET | `/api/admin/features` | **A** `plans.view` |
| POST | `/api/admin/features` | **A** `plans.manage` |
| PUT | `/api/admin/features/{ulid}` | **A** `plans.manage`. `key` tidak bisa diubah lewat endpoint ini |
| GET | `/api/admin/payments` | **A** `payments.view` — Phase 2 Tahap 7 (PRD §8.6). Seluruh transaksi, terbaru dulu. `?status=` menyaring |
| GET | `/api/admin/payments/invoices/{ulid}` | **A** `payments.view`. Detail satu invoice + seluruh percobaan bayarnya. **Tidak ada `PUT`/`PATCH` di path ini** — rute itu tidak terdaftar sama sekali, bukan ditolak gate |

---

## 6b. Endpoint Phase 4 (Tahap 2–7, mendarat 2026-12-17)

Diverifikasi dari `api/routes/api.php`, bukan dari rencana. **P** publik tanpa token, **A** butuh token. Seluruh limiter **bernama** — nol `throttle:60,1` literal (temuan Phase 3: `throttle:` tak bernama berbagi satu bucket per IP untuk seluruh API).

### Katalog produk & layanan (Tahap 2)

| | Path | Gate |
|---|---|---|
| A | `GET/POST /api/entities/{ulid}/catalog` | `entity.catalog.manage` + `catalog`/`catalog_max_items` |
| A | `PUT/DELETE /api/entities/{ulid}/catalog/{itemUlid}` | sama |
| A | `PUT /api/entities/{ulid}/catalog/reorder` | sama. **Didaftarkan SEBELUM `{itemUlid}`** — kalau tidak, `reorder` dicocokkan sebagai ulid item |
| A | `PUT /api/entities/{ulid}` field `extra_categories` | Daftar slug, mengganti seluruh kategori tambahan (kategori utama tetap `category` dan tetap menentukan URL). Paket `multi_category` menghitung **total termasuk utama**; menambah di luar batas 403 `feature`, mengurangi boleh di paket apa pun. Dashboard: `extra_categories` (`{slug, name, is_public}`) dan `extra_categories_limit`. Publik: `extra_categories` (`{slug, name}`), hanya yang dicakup paket |
| P | `GET /api/directory?category=` | mencakup kategori utama **dan** kategori tambahan yang dicakup paket |
| P | `GET /api/directory/featured?category=` | "Pilihan di kategori ini": entitas berpaket `category_priority`, paling banyak `directory.featured_per_category`, giliran berganti tiap jam. Filter `province`/`regency` ikut berlaku. Tiap baris **selalu** membawa `sponsor_label`. Tanpa `category` = kosong. Urutan `/api/directory` tidak terpengaruh. `throttle:ads-public` |
| P | `GET /api/directory/areas` | jumlah entitas terbit per kategori dan kabupaten/kota: `{ category: slug\|null, regency: { code, slug, name, province: { code, name } }\|null, total }`. `category` null = semua kategori, `regency` null = seluruh Indonesia. Hanya baris yang berisi; angkanya sama dengan `total` di `/api/directory` untuk filter yang sama. `throttle:public-services-search` |
| A | `PUT /api/entities/{ulid}/cta` | `entity.profile.manage` + paket `custom_cta` (403 `feature`). Badan `{label (maks 30), url (http/https)}`; url tanpa skema diberi `https://`. Tampil sebagai `cta` di profil publik, `null` kalau paket tidak mencakup |
| A | `DELETE /api/entities/{ulid}/cta` | `entity.profile.manage`, paket apa pun |
| A | `GET /api/entities/{ulid}/pages` | `entity.profile.manage`. Semua sub halaman tersimpan + `meta` (`enabled` = paket mencakup, `max`) |
| A | `POST /api/entities/{ulid}/pages` dan `POST …/pages/{pageUlid}` (multipart) | `entity.profile.manage` + paket `subpages` (403 `feature`), `throttle:entity-upload`. `title` (maks 60), `body` **HTML**, disanitasi server dengan daftar tag yang sama dengan artikel (tanpa teks = 422, maks 50.000 karakter), `image` opsional, `remove_image`. Paling banyak `pages.max_per_entity` (422). `slug` dibuat sekali dan tidak berubah |
| A | `PUT /api/entities/{ulid}/pages/reorder` | sama. Badan `{items: [ulid, ...]}`, wajib seluruh halaman; **sebelum** `{pageUlid}` |
| A | `DELETE /api/entities/{ulid}/pages/{pageUlid}` | `entity.profile.manage`, paket apa pun |
| P | `GET /api/entities/{slug}/public/pages/{pageSlug}` | isi satu halaman; **404** kalau paket tidak mencakup. Menunya (`pages`: `{slug, title}`) ikut di profil publik dan direktori |
| A | `POST /api/entities/{ulid}/promo` (multipart) | `entity.profile.manage` + paket `promo_features` (403 `feature`), `throttle:entity-upload`. Satu banner per entitas, membuat dan mengubah sama. `title` (maks 80), `url` opsional, `starts_on`/`ends_on` (`Y-m-d`, hari terakhir ikut berlaku, zona tampilan), `image` opsional, `remove_image`. Dashboard: `promo` (dengan `phase`: `scheduled`/`running`/`ended`) dan `can_set_promo`. Publik: `promo` (`{title, url, image, ends_on}`), `null` di luar tanggal atau paket tidak mencakup |
| A | `GET /api/entities/{ulid}`: `priority_support_url` | tautan WhatsApp tim dengan nama entitas terisi (`config/support.php`). `null` untuk bukan anggota atau paket tanpa `priority_support` |
| A | `DELETE /api/entities/{ulid}/promo` | `entity.profile.manage`, paket apa pun; gambarnya ikut dihapus |
| A | `GET`, `POST` (multipart), `DELETE /api/entities/{ulid}/business-card` | `entity.profile.manage` untuk ketiganya; `POST` juga butuh paket `business_card` (403 `feature`), `throttle:entity-upload`. Satu kartu per entitas. `design` (`terang`/`blok`/`nusantara`/`custom`), `text_color` (hex 6 digit, dipakai `custom`), `fields[<kunci>][text,show,x,y,size]` untuk `name`, `role`, `business`, `phone`, `email`, `website`, `address`, `logo`, `qr` (dua terakhir tanpa `text`), `image` opsional, `remove_image`. `custom` tanpa gambar = 422 `image`. Letak dan ukuran dalam 0,1 mm di kartu 90 x 55 mm. Ketiganya membalas kartu yang sama: `data` (`saved: false` = belum disimpan, terisi dari profil) dan `meta` (`enabled` = paket mencakup, `fields` = batas per kunci). PNG siap cetaknya dirender web di `/api/entities/{ulid}/business-card/download`, ditolak kalau `meta.enabled` false |
| A | `PUT /api/entities/{ulid}/catalog/layout` | `entity.catalog.manage`. Badan `{layout: "list"\|"grid"}`; juga sebelum `{itemUlid}` |
| A | `POST /api/entities/{ulid}/catalog/{itemUlid}/image` | sama + `throttle:entity-upload` |
| P | katalog + `catalog_layout` ikut di `GET /api/entities/{slug}/public` | dipotong `PlanVisibleSlice` |

### Artikel (Tahap 3)

| | Path | Catatan |
|---|---|---|
| A | `GET/POST /api/entities/{ulid}/articles`, `PUT/DELETE …/{articleUlid}` | `entity.articles.manage`. `body` HTML, disanitasi server; tanpa teks = 422 |
| A | `PUT /api/entities/{ulid}/articles/layout` | `entity.articles.manage`. Badan `{layout: "list"\|"grid"}`; **sebelum** `{articleUlid}`. `article_layout` ikut di `GET /api/entities/{slug}/public` |
| A | `POST …/articles/{articleUlid}/publish` dan `/unpublish` | `entity.articles.publish` — **sumbu terpisah**. Didaftarkan **sebelum** `{articleUlid}` generik |
| A | `POST …/articles/{articleUlid}/image` | `throttle:entity-upload` |
| P | `GET /api/entities/{slug}/public/articles` | hanya `published`, berhalaman, `throttle:public-articles` |
| P | `GET /api/entities/{slug}/public/articles/{articleSlug}` | **404** kalau `draft` |
| P | `GET /api/sitemap/articles` | bagian URL + `published_at` artikel yang boleh dibaca anonim, untuk `sitemap.xml`; halaman per 100 entitas; nol judul/isi/pencarian (§0.0e); `throttle:public-articles` |

> Route publik artikel bersarang di bawah **`/public`**, bukan `/entities/{slug}/articles`. Alasannya tercatat di `routes/api.php`: `GET /entities/{ulid}/articles` milik dashboard, dan Laravel akan mencocokkan bentuk itu lebih dulu. Dua bentuk yang terlihat mirip akan bertabrakan diam-diam.

### Galeri lanjutan (Tahap 4)

| | Path |
|---|---|
| A | `PUT /api/entities/{ulid}/media/reorder` — urutan menentukan foto mana yang bertahan sesudah downgrade |
| A | `PUT /api/entities/{ulid}/media/{mediaUlid}` — keterangan |

### Formulir & kiriman (Tahap 5)

| | Path | Gate |
|---|---|---|
| A | `GET/POST /api/entities/{ulid}/forms`, `PUT/DELETE …/forms/{formUlid}` | `entity.forms.manage` + `custom_forms` |
| A | `PUT …/forms/{formUlid}/fields` | satu panggilan untuk **seluruh** susunan field. Bukan CRUD per field: susunan formulir adalah satu keputusan, dan dua request setengah jadi meninggalkan formulir yang tidak bisa dirender |
| A | `GET …/forms/{formUlid}/submissions` | `entity.forms.submissions.view`. **Daftar: hanya `id` + `submitted_at`** |
| A | `GET …/forms/{formUlid}/submissions/export` | **`owner` saja** (kepemilikan, bukan izin) + `throttle:forms-export`. Lebih dari `forms.export_max_rows` → **422**, bukan terpotong |
| A | `DELETE …/forms/{formUlid}/submissions` | **`owner` saja**. Hapus sekaligus; daftar yang mencampur entitas lain → **nol** baris terhapus |
| A | `GET /api/submissions/{ulid}` | `submissions.view`, isolasi dari `entity_id` baris |
| A | `DELETE /api/submissions/{ulid}` | **`owner` saja** + audit log beraktor |
| P | `GET /api/entities/{slug}/forms/{formSlug}` | susunan field saja, **nol** data kiriman. `throttle:public-forms` |
| P | `POST /api/entities/{slug}/forms/{formSlug}/submissions` | `throttle:forms-submit`. Balasan **tanpa `ulid` kiriman** |

> **Nol response publik membaca kiriman — termasuk hitungannya.** "Formulir ini sudah dikirim 12 kali" tidak ditampilkan ke siapa pun kecuali pengelola berizin.
>
> **Ekspor digerbangi kepemilikan, bukan `submissions.view`.** Membaca satu kiriman di layar dan menarik seluruhnya jadi berkas yang bisa dikirim ke mana saja adalah dua tindakan berbeda. Audit log ekspor mencatat **jumlah baris**, karena pertanyaan saat insiden adalah "berapa banyak yang keluar".

### Analitik (Tahap 6)

| | Path | Catatan |
|---|---|---|
| P | `POST /api/entities/{slug}/events` | `throttle:analytics-ingest`. `type` **daftar tertutup**; slug entitas draft → 404 dan nol baris |
| A | `GET /api/entities/{ulid}/analytics?from=&to=` | `entity.analytics.view` + periode dibatasi `analytics_history_days`. `throttle:analytics-read` |

> Dashboard membaca `daily_analytics` (agregat), **tidak pernah** `profile_events`. `profile_events` **tidak punya endpoint pembaca sama sekali** — dibuktikan dari `route:list`.
>
> Kunjungan dicatat dari **klien** (komponen daun `"use client"`), bukan di render server: halaman publik di-ISR, jadi satu hit cache = nol kunjungan tercatat, dan halaman populer justru paling salah hitung. Konsekuensi yang dikatakan di UI: angka ini **batas bawah**, bukan kebenaran. `qr_download` adalah pengecualian — dicatat **di server** dari endpoint QR ber-token, `visitor_hash` NULL, dan di UI berbunyi **"QR diunduh"**, bukan "dipindai".
>
> **Nol endpoint agregat tingkat platform.** Staf platform tidak punya cara melihat angka seluruh platform; itu modul "Laporan" PRD §12.2 dengan gate dan audit sendiri. Satu endpoint yang melihat lintas entitas tanpa keanggotaan adalah permukaan yang tidak dibuat tanpa keputusan.

### Iklan (Tahap 7) — **API saja; `web/` belum punya permukaannya**

| | Path | Gate |
|---|---|---|
| A | `GET/POST/PUT/DELETE /api/admin/advertisers[/{ulid}]` | `ads.manage` + `EnsurePlatformStaff` |
| A | `GET/POST/PUT/DELETE /api/admin/advertisements[/{ulid}]` | `ads.manage` |
| A | `POST /api/admin/advertisements/{ulid}/image` | `ads.manage` + `throttle:ads-admin-upload` |
| A | `POST /api/admin/advertisements/{ulid}/publish` dan `/pause` | **`ads.publish`** — sumbu terpisah |
| A | `POST /api/admin/advertisements/{ulid}/reject` | `ads.publish`. `{reason}` (maks 300). Hanya banner pemilik entitas yang `draft`; status jadi `rejected` |
| A | `GET /api/admin/advertisements?status=review` | banner pemilik yang menunggu persetujuan. `meta.awaiting_review` selalu ada |
| A | `GET /api/entities/{ulid}/advertisements` | `entity.profile.manage`. Banner sponsor milik entitas; `state` dijawab server, `meta` = `limit` dan `used` |
| A | `POST /api/entities/{ulid}/advertisements` dan `POST …/{adUlid}` (multipart) | `entity.profile.manage` + jatah paket `sponsor_banners` (403 `feature`, dihitung dari banner yang belum berakhir). `title`, `placement`, `starts_on`, `ends_on`, `file`. Tujuan selalu profil entitas itu. Banner baru dan perubahan judul, tempat, atau gambar menunggu persetujuan; tanggal saja tidak |
| A | `DELETE /api/entities/{ulid}/advertisements/{adUlid}` | `entity.profile.manage`, paket apa pun |
| A | `GET /api/admin/advertisements/{ulid}/stats` | `ads.manage` |
| P | `GET /api/ads?placement=…` | slot yang tayang, **selalu** ber-`label`. `throttle:ads-public` |
| P | `GET /api/ads/{ulid}/click` | redirect; tujuan **selalu** dari database |
| P | `POST /api/ads/{ulid}/impression` | impresi dicatat dari klien — alasan yang sama dengan kunjungan: halaman publik di-ISR |

> **"Tayang" diturunkan dari tanggal + status**, lewat `Advertisement::scopeLive()`, bukan dari kolom boolean yang bisa basi. `is_live` di response admin membaca `scopeLive()` yang **sama** — ia pernah dihitung ulang dari `status`, dan dua penjawab untuk satu pertanyaan setuju di semua test sampai ada iklan `active` yang `ends_at`-nya lewat.
>
> **Klik sesudah masa tayang habis**: dialihkan **tanpa dihitung**, selama `ADS_CLICK_REDIRECT_GRACE_HOURS` (default 24). Halaman publik di-cache, jadi slot lama masih terlihat sebentar; pengunjung yang tidak melakukan kesalahan apa pun tidak diberi halaman mati, dan pengiklan tidak dihitungkan klik di luar masa tayangnya. Ini **bukan** perpanjangan tayang — `scopeLive()` tidak membaca nilai ini.
>
> `ads.manage` dan `ads.publish` **tidak** ada di lantai role `admin` mana pun. Sesudah deploy, hanya super admin yang bisa mengelola iklan sampai izinnya diberikan per-anggota.

---

## 7. Search

PostgreSQL FTS. Kolom `tsvector` **tersimpan dan ter-generate** (bukan dihitung per query), index GIN di atasnya.

Yang dicari: nama entitas, deskripsi singkat, nama kategori. Bahasa Indonesia tidak punya konfigurasi stemmer bawaan di PostgreSQL — pakai `simple`, dan tambahkan `pg_trgm` untuk toleransi salah ketik ringan.

Pencarian **hanya** menjangkau entitas terpublikasi. Query search yang lupa `published()` membocorkan draft orang lain lewat hasil pencarian — dan itu tidak akan terlihat di test yang hanya mencari entitas milik sendiri.

> Uji dengan **membandingkan**: satu entitas published dan satu draft dengan nama sama persis; cari namanya, assert hanya yang published muncul.

**Phase 4 tidak memperluas pencarian.** Artikel dan item katalog **tidak** masuk pencarian internal (keputusan user 2026-12-10): nol `search_vector` di `entity_articles`, nol sentuhan pada `Entity::scopeMatching()`, nol endpoint pencarian kedua. Artikel tetap dapat ditemukan lewat **mesin pencari** (SSR + meta + sitemap lengkap), bukan lewat kotak pencarian Flocity. Flocity adalah direktori, bukan portal berita; pencarian multi-jenis tetap Phase 5.

> Uji dengan **membandingkan**: artikel terbit berjudul kata unik yang tidak ada di nama entitas mana pun → `GET /api/directory?q=<kata itu>` **nol hasil**; pembandingnya nama entitasnya sendiri → **ada**. Assert "artikel tidak muncul" saja akan hijau walau endpoint pencariannya rusak total.

---

## 8. Audit log

`AuditLog::record()` adalah penulis tunggal. Wajib dicatat beserta **aktornya**: verifikasi, perubahan role & izin, publikasi, perubahan status akun, pembayaran, dan nanti refund.

`actor_id` NULL hanya untuk aksi sistem, dan saat itu `actor_type` = `'system'`.

**Aksi Phase 4 yang wajib beraktor** (2026-12-17):

| Aksi | Kenapa ia di sini |
|---|---|
| publikasi & pembatalan publikasi artikel | ia mengubah apa yang dilihat publik |
| **hapus kiriman formulir** — satu-satu **dan** sekaligus | hard delete data pribadi warga, tidak bisa dibatalkan. Penghapusan sekaligus menghasilkan **N baris log untuk N kiriman**, bukan satu |
| **ekspor kiriman formulir** | baris log memuat **jumlah baris** yang keluar. Log yang hanya mencatat "ekspor dilakukan" tidak bisa menjawab pertanyaan satu-satunya yang penting saat insiden |
| perubahan status iklan (`publish`, `pause`) | ia menentukan apa yang dilihat seluruh pengunjung |

Yang **tidak** dicatat per kejadian, dan itu disengaja: kunjungan profil, klik kontak, dan impresi iklan. Semuanya kejadian pengunjung anonim yang diagregasi; mencatatnya di audit log berarti menyimpan jejak perilaku orang yang tidak punya akun — kebalikan dari pembatasan data pribadi (PRD §11.4).

Action yang ada per Phase 2 Tahap 4:

| Action | Aktor | Subject | Kapan |
|---|---|---|---|
| `plan.created`, `plan.updated`, `plan.features.synced` | `user` | `plan` | admin mengubah paket/fitur (Tahap 3) |
| `invoice.issued` | `user` | `invoice` | checkout — aktornya pengelola yang menekan bayar |
| `payment.paid` | `system` | `invoice` | webhook terverifikasi, pembayaran lunas |
| `payment.failed` | `system` | `invoice` | `deny`/`cancel`, atau `gross_amount` < invoice (`changes.rejected_reason`) |
| `payment.expired` | `system` | `invoice` | `expire` |
| `payment.pending` | `system` | `invoice` | `pending`, atau `capture` + fraud `challenge` |
| `payment.refunded` | `system` | `invoice` | `refund`/`partial_refund` |
| `subscription.activated` | `system` | `entity` | aktivasi; `changes` memuat `from_plan_id`, `to_plan_id`, `reason`, `ends_at` |

Lima action `payment.*` beraktor `system` karena pemicunya webhook, bukan orang — `changed_by` di `subscription_history` juga NULL di jalur ini, dan aktornya tercatat di sini.

---

## 9. CORS & env

Origin web diizinkan **eksplisit dari env**, tidak pernah `*`. Sudah terpasang di `api/config/cors.php` lewat `FRONTEND_URL`; `supports_credentials` tetap `false` karena token dikirim di header `Authorization`, bukan cookie.

Nama env yang benar (verifikasi 2026-12-08, jangan tebak ulang):

| Sisi | Variabel |
|---|---|
| API | `FRONTEND_URL` — origin web yang diizinkan CORS |
| Web | `NEXT_PUBLIC_API_BASE_URL` — base URL API |
| Web | `NEXT_PUBLIC_WEB_BASE_URL` — base URL web sendiri, untuk canonical/OG/sitemap |

Kunci R2 dan server key Midtrans **tidak pernah** ada di sisi web — variabel berprefiks `NEXT_PUBLIC_` masuk bundle browser.

---

## 10. Siapa yang memanggil rute **A** (keputusan user 2026-12-09)

Token JWT disimpan di **cookie httpOnly**, bukan `localStorage`. CLAUDE.md mewajibkan token tidak bisa dibaca script pihak ketiga, dan `localStorage` maupun `document.cookie` keduanya terbaca script mana pun yang berhasil masuk ke halaman.

Akibatnya browser **tidak pernah** memanggil `api.flocity.id` untuk rute **A**. Yang memanggil adalah proses Next.js:

```
browser → POST /api/auth/masuk (Route Handler Next.js)
            └→ POST api.flocity.id/api/auth/login
            ←  { access_token, expires_in }
          ← Set-Cookie: fc_at=…; HttpOnly; SameSite=Lax

server component → cookies().get('fc_at')
                 → fetch(api, { Authorization: `Bearer …` })
```

**Kontrak API tidak berubah.** API tetap hanya melihat bearer token di header, persis seperti klien lain — Next.js adalah perantara, bukan pemilik sesi. `supports_credentials` tetap `false`, dan `FRONTEND_URL` tetap satu-satunya origin yang diizinkan.

Penjawab tunggalnya di web: `web/lib/auth/session.ts` (di mana token hidup) dan `web/lib/api/authed-client.ts` (satu-satunya yang mengirim `Authorization`). Keduanya `import "server-only"` — build gagal kalau salah satu terseret ke bundle browser. `web/lib/api/client.ts` adalah kebalikannya: ia **tidak pernah** mengirim `Authorization` dan hanya melayani rute **P**.
