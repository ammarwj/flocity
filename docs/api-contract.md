# Kontrak API Flo City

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

---

## 6. Endpoint Phase 1

Tanda: **P** publik tanpa token, **A** butuh token.

### Publik

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/directory` | **P** daftar entitas terpublikasi; `?q=`, `?category=`, `?province=`, `?regency=`, `?page=` |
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
| POST | `/api/entities/{ulid}/publish` | **A** butuh `entity.publish` |
| POST | `/api/entities/{ulid}/unpublish` | **A** |
| GET | `/api/entities/{ulid}/qr` | **A** `?format=svg` (default). **Body biner, bukan JSON** — satu-satunya di Phase 1. PNG belum bisa: `imagick` tidak ada di Dockerfile |
| POST | `/api/entities/{ulid}/media` | **A** upload → WebP, maks 10MB, ditegakkan server |
| DELETE | `/api/entities/{ulid}/media/{mediaUlid}` | **A** |
| GET/PUT | `/api/entities/{ulid}/location` | **A** wilayah berjenjang + alamat |
| GET/PUT | `/api/entities/{ulid}/links` | **A** kontak & media sosial |
| GET/POST/DELETE | `/api/entities/{ulid}/members` | **A** butuh `entity.members.manage` |
| PUT/DELETE | `/api/entities/{ulid}/members/{memberUlid}/permissions` | **A** owner saja (PRD §3.4) |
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
    "number": "INV-202612-0A1B2C3D4E",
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

Checkout **tidak** mengaktifkan langganan. Invoice lahir `pending` dan hanya webhook terverifikasi yang mengubahnya.

**Langganan, riwayat, dan invoice — Phase 2 Tahap 5 & 7** (belum didokumentasikan sebelumnya di bagian ini; ditambahkan sekaligus):

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/entities/{ulid}/subscription` | **A** butuh `entity.subscription.manage`. Lihat paket efektif + jadwal downgrade — Tahap 5 |
| POST | `/api/entities/{ulid}/subscription/downgrade` | **A** sama, `throttle:10,1`. Jadwalkan downgrade (akhir periode) — Tahap 5 |
| DELETE | `/api/entities/{ulid}/subscription/downgrade` | **A** sama, `throttle:10,1`. Batalkan downgrade terjadwal (NO-OP kalau tidak ada) — Tahap 5 |
| GET | `/api/entities/{ulid}/subscription/history` | **A** sama, gate `SubscriptionPolicy::subscribe()`. Riwayat perubahan paket, terbaru dulu, READ-ONLY — Tahap 7 |
| GET | `/api/entities/{ulid}/invoices` | **A** butuh `entity.subscription.manage` (gate `InvoicePolicy::viewAnyForEntity()`). Daftar invoice entitas ini — Tahap 7 |
| GET | `/api/invoices/{ulid}` | **A** pengelola berizin di entitas invoice ITU **atau** staf platform ber-`payments.view` (`InvoicePolicy::view()`). Detail satu invoice, dirender dari kolom `_snapshot` — Tahap 7 |
| GET | `/api/invoices/{ulid}/pdf` | **A** gate SAMA dengan baris di atas, `InvoicePolicy::view()` — bukan gate baru. Unduh invoice sebagai PDF (keputusan user 2026-12-10). Non-JSON **KEDUA** di Flo City setelah QR Code: balasan `Content-Type: application/pdf`, body biner (bukan JSON), header `Content-Disposition: attachment; filename="invoice-<number>.pdf"`. Blade hanya membaca kolom `_snapshot` yang sama — PDF lama tidak berubah saat admin menaikkan harga paket |

`GET /subscription/history` membalas array `data[]` berisi `{id, from_plan: {slug, name} | null, to_plan: {slug, name}, reason, changed_by, created_at}`. `from_plan`/`to_plan` dibaca dari `plans` **saat ini** (bukan snapshot) — nama paket di baris riwayat lama ikut berubah kalau admin mengubah nama paket, karena riwayat langganan menjawab "paket apa yang pernah dipakai", bukan "berapa yang pernah ditagih" (itu urusan invoice, yang snapshot). `reason ∈ upgrade, downgrade, renewal, expiration, admin`.

`GET /invoices/{ulid}` dan `GET /entities/{ulid}/invoices` memakai `InvoiceResource` yang sama dengan body `invoice` di balasan checkout di atas — satu bentuk, dua jalan masuk. **Tidak ada** endpoint yang mengubah status invoice/payment menjadi `paid`: rute itu tidak ada sama sekali, bukan ditolak gate (CLAUDE.md "Pembayaran" — admin tidak boleh mengubah `pending` jadi `paid` tanpa bukti sah, dan prosedurnya belum ada).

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

## 7. Search

PostgreSQL FTS. Kolom `tsvector` **tersimpan dan ter-generate** (bukan dihitung per query), index GIN di atasnya.

Yang dicari: nama entitas, deskripsi singkat, nama kategori. Bahasa Indonesia tidak punya konfigurasi stemmer bawaan di PostgreSQL — pakai `simple`, dan tambahkan `pg_trgm` untuk toleransi salah ketik ringan.

Pencarian **hanya** menjangkau entitas terpublikasi. Query search yang lupa `published()` membocorkan draft orang lain lewat hasil pencarian — dan itu tidak akan terlihat di test yang hanya mencari entitas milik sendiri.

> Uji dengan **membandingkan**: satu entitas published dan satu draft dengan nama sama persis; cari namanya, assert hanya yang published muncul.

---

## 8. Audit log

`AuditLog::record()` adalah penulis tunggal. Wajib dicatat beserta **aktornya**: verifikasi, perubahan role & izin, publikasi, perubahan status akun, pembayaran, dan nanti refund.

`actor_id` NULL hanya untuk aksi sistem, dan saat itu `actor_type` = `'system'`.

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
