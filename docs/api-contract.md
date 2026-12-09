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
| `gallery_limit`, `gallery_used` | batas paket; Phase 2 mengisinya dari `plan_features`, Phase 1 memakai nilai Free |

Frontend **tidak pernah** menulis `if (role === 'owner')`. Role bukan wewenang — wewenang datang dari izin per-anggota (PRD §3.4), jadi satu-satunya pembaca yang benar adalah flag di atas.

---

## 5. Yang tidak pernah ada di response publik

Serializer yang mengembalikan seluruh model adalah kebocoran yang menunggu (CLAUDE.md "Keamanan"):

- email dan telepon **pemilik** (beda dari kontak publik entitas, yang memang untuk ditampilkan)
- `latitude`/`longitude` kalau entitas menandainya privat
- kolom internal: `created_by`, `deleted_at`, `*_id` numerik
- apa pun dari `form_submissions`
- `platform_role_id` mentah — pakai flag `is_platform_staff`

---

## 6. Endpoint Phase 1

Tanda: **P** publik tanpa token, **A** butuh token.

### Publik

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/directory` | **P** daftar entitas terpublikasi; `?q=`, `?category=`, `?province=`, `?regency=`, `?page=` |
| GET | `/api/entities/{slug}/public` | **P** profil publik; 404 kalau belum dipublikasikan |
| GET | `/api/categories` | **P** pohon kategori aktif |
| GET | `/api/regions/provinces` | **P** |
| GET | `/api/regions/provinces/{code}/regencies` | **P** |
| GET | `/api/regions/regencies/{code}/districts` | **P** |
| GET | `/api/regions/districts/{code}/villages` | **P** |

> Route publik **wajib tetap terbuka tanpa token** (PRD §19 poin 3–4). Guard `auth:api` dipasang per grup, tidak pernah global — `PublicRouteNoGuardTest` menjaga ini.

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

---

## 7. Search

PostgreSQL FTS. Kolom `tsvector` **tersimpan dan ter-generate** (bukan dihitung per query), index GIN di atasnya.

Yang dicari: nama entitas, deskripsi singkat, nama kategori. Bahasa Indonesia tidak punya konfigurasi stemmer bawaan di PostgreSQL — pakai `simple`, dan tambahkan `pg_trgm` untuk toleransi salah ketik ringan.

Pencarian **hanya** menjangkau entitas terpublikasi. Query search yang lupa `published()` membocorkan draft orang lain lewat hasil pencarian — dan itu tidak akan terlihat di test yang hanya mencari entitas milik sendiri.

> Uji dengan **membandingkan**: satu entitas published dan satu draft dengan nama sama persis; cari namanya, assert hanya yang published muncul.

---

## 8. Audit log

`AuditLog::record()` adalah penulis tunggal. Wajib dicatat beserta **aktornya**: verifikasi, perubahan role & izin, publikasi, perubahan status akun, dan nanti pembayaran & refund.

`actor_id` NULL hanya untuk aksi sistem, dan saat itu `actor_type` = `'system'`.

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
