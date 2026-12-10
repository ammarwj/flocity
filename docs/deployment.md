# Deployment — Flo City

Status: Phase 0/1 infrastruktur. Menutup checklist `CLAUDE.md` Phase 0 ("Konfigurasi nginx...", "`client_max_body_size`...") dan baris Phase 1 "Halaman publik < 2 detik di staging". Sumber kebenaran untuk urutan: `CLAUDE.md` section "Deployment", `.claude/agents/devops.md`. Langkah khusus Phase 2 (Midtrans, variabel env baru) ada di `docs/phase2-progress.md` §"Urutan deploy" — dokumen ini tidak mengulanginya, hanya merujuk.

> **Belum pernah dijalankan ke server sungguhan.** Berkas di `deploy/` adalah konfigurasi yang ditulis dan diverifikasi *sintaksnya* secara statis, bukan dipasang. Tidak ada VPS, DNS, atau sertifikat yang tersentuh oleh pekerjaan ini — lihat "Yang butuh tangan user" di bawah.

---

## 1. Topologi

```
Internet
  |
  |-- flocity.id / www.flocity.id ----> nginx :443 --> proxy_pass 127.0.0.1:3000 (Next.js, `bun run start`)
  |-- api.flocity.id ------------------> nginx :443 --> fastcgi_pass php8.4-fpm.sock (Laravel, public/index.php)
  |
  +-- :80 kedua host -> redirect 301 ke :443 (dan ACME http-01 challenge)
```

PostgreSQL dan Redis: proses native di VPS atau container terpisah, tidak di belakang nginx — hanya diakses dari `api/.env` (`DB_HOST`, `REDIS_HOST`), tidak ada port database yang di-expose ke internet di production (beda dari dev, lihat `CLAUDE.md` "Development environment").

Berkas konfigurasi yang ditulis task ini, di `deploy/` kecuali satu (`api/docker/php/uploads.ini`, dibakar ke image — lihat §2 untuk alasannya):

| Berkas | Isi |
|---|---|
| `deploy/nginx/flocity.id.conf` | vhost web: redirect HTTP→HTTPS, TLS, proxy ke Next.js, `client_max_body_size 12m` |
| `deploy/nginx/api.flocity.id.conf` | vhost API: redirect HTTP→HTTPS, TLS, PHP-FPM, `client_max_body_size 12m`, timeout upload/QR |
| `deploy/nginx/snippets/proxy-headers.conf` | header `X-Forwarded-*` untuk proxy ke Node (dipakai `flocity.id.conf`; vhost API pakai `fastcgi_param` sendiri karena `fastcgi_pass` tidak membaca `proxy_set_header`) |
| `api/docker/php/uploads.ini` | override `upload_max_filesize`/`post_max_size`/`memory_limit` PHP — **dibakar ke `api/Dockerfile`**, dipakai dev dan production (lihat §2) |
| `deploy/systemd/flocity-web.service` | unit systemd proses Node (`bun run start`) |
| `deploy/systemd/flocity-queue.service` | unit systemd `queue:work`, direstart tiap deploy |
| `deploy/systemd/flocity-scheduler.cron` | baris crontab `schedule:run` setiap menit |

---

## 2. `client_max_body_size` dan batas PHP — angka yang sejalan

Batas aplikasi: **10MB per berkas**, ditegakkan server di `api/app/Http/Requests/Media/StoreEntityMediaRequest.php` (`max:10240` KB) dan didokumentasikan di `api/.env.example` (`UPLOAD_MAX_FILE_SIZE_MB=10`).

Diperiksa **langsung dari container API yang berjalan sekarang** (`flocityid-api-run-25a70fb5a834`, `php -i`, 2026-12-09) — bukan diasumsikan:

```
upload_max_filesize => 2M   (default php.ini, image belum mengubahnya)
post_max_size        => 8M   (default php.ini)
memory_limit          => 128M
```

Keduanya **di bawah** 10MB. Nilai di atas adalah keadaan **sebelum** perbaikan (§2.1 di bawah) — saat diperiksa, `api/Dockerfile` dan `docker-entrypoint.sh` belum mengubah `upload_max_filesize`/`post_max_size`, dan dev memakai `php artisan serve` (CLI server) yang memuat `php.ini` default tanpa override apa pun.

Tiga angka wajib sejalan, yang terkecil menang:

| Lapis | Nilai dipasang | Berkas |
|---|---|---|
| nginx `client_max_body_size` | `12m` | `deploy/nginx/api.flocity.id.conf`, `deploy/nginx/flocity.id.conf` (production saja — nginx tidak ada di jalur dev) |
| PHP `upload_max_filesize` | `12M` | `api/docker/php/uploads.ini` |
| PHP `post_max_size` | `12M` | `api/docker/php/uploads.ini` |
| Laravel (`StoreEntityMediaRequest`) | `10240` KB = 10MB | `api/app/Http/Requests/Media/StoreEntityMediaRequest.php` (tidak diubah task ini) |

12MB dipilih, bukan 10MB persis, untuk margin overhead multipart (boundary + header per bagian form-data) — nilai 10MB persis di nginx/PHP bisa menolak berkas yang **tepat** 10MB karena body request selalu sedikit lebih besar dari isi berkasnya sendiri. Laravel tetap menolak apa pun di atas 10MB berkas asli; nginx/PHP hanya perlu tidak menolaknya **lebih dulu** dengan pesan yang tidak sampai ke log aplikasi.

### 2.1 `upload_max_filesize`/`post_max_size` sekarang SAMA di dev dan production — dan kenapa itu wajib

Sebelum perbaikan ini, nilai PHP di container dev adalah **default php.ini yang tidak pernah diubah**: `upload_max_filesize => 2M`, `post_max_size => 8M`, `memory_limit => 128M` (diperiksa langsung dari container API yang berjalan, `php -i`, 2026-12-09). `CLAUDE.md` "Development environment" menyatakan satu-satunya perbedaan dev/production yang diizinkan adalah port API ter-expose dan origin CORS dev — batas upload yang berbeda adalah perbedaan **kedua** yang tidak boleh ada, dan konsekuensinya nyata: `UploadLimitBypassProbeTest` (test Laravel, HTTP test client) menguji `StoreEntityMediaRequest::max:10240` dan **lolos**, tapi test client Laravel tidak pernah lewat SAPI PHP sungguhan (`php-fpm`/`php artisan serve`) — jadi ia tidak pernah menyentuh `upload_max_filesize`. Akibatnya invarian `CLAUDE.md` "unggah PNG 9MB, assert objek tersimpan berformat WebP dan lebih kecil" **lolos di suite test** tapi **belum pernah terbukti lewat upload HTTP nyata** di mana pun — upload 9MB sungguhan ke `php artisan serve` dev akan ditolak PHP di batas 2M, sebelum validasi Laravel sempat jalan, dan gejalanya bukan pesan "Ukuran berkas maksimal 10MB." milik aplikasi, melainkan koneksi putus / body kosong dari sisi PHP yang tidak muncul sebagai error Laravel — persis jenis kegagalan senyap yang `CLAUDE.md` "nginx" peringatkan untuk `413`, hanya satu lapis lebih dalam.

Diperbaiki (2026-12-09): `api/docker/php/uploads.ini` dibakar ke `api/Dockerfile` (`COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/99-flocity-uploads.ini`), jadi **satu image, satu angka**, dipakai ketiga peran (`app`, `queue`, `scheduler`) dan production — bukan file terpisah yang hanya ditempel manual di server production seperti draf pertama dokumen ini. Dibuktikan dengan `php -i` pada image yang baru dibangun (`docker run --rm --entrypoint php flocityid-api -i`):

```
max_execution_time => 0 => 0
memory_limit => 256M => 256M
post_max_size => 12M => 12M
upload_max_filesize => 12M => 12M
```

`php --ini` pada image yang sama mengonfirmasi `99-flocity-uploads.ini` masuk daftar "Additional .ini files parsed" sebelum ekstensi lain. Image baru (`sha256:168d292a...`) **belum** diterapkan ke container yang sedang berjalan (`flocity-api`, `flocity-queue`, `flocity-scheduler` dari image lama `sha256:0c89d0d1...`) — menunggu `docker compose up -d --build api queue scheduler` di siklus kerja berikutnya supaya tidak mengganggu agent lain yang sedang memakai container dev saat ini.

**Belum diverifikasi dengan upload HTTP nyata** (bukan `php -i`) — baik di dev (`php artisan serve` sesudah container direstart dengan image baru) maupun di production melalui nginx (belum ada VPS). Verifikasi yang wajib dilakukan: upload 9MB lolos sampai tersimpan sebagai WebP di R2, upload 11MB ditolak Laravel dengan pesan "Ukuran berkas maksimal 10MB." (bukan koneksi putus PHP atau `413` nginx polos). Ini pekerjaan `qa`, bukan bagian dari task ini — koordinator meminta nilai PHP dibuktikan, bukan suite upload dijalankan, karena `backend` sedang menyentuh jalur galeri yang sama di Tahap 2.

---

## 3. TLS kedua host

`deploy/nginx/*.conf` mengasumsikan Let's Encrypt via `certbot --nginx`, satu sertifikat yang mencakup **kedua** `server_name` sekaligus (bukan dua sertifikat terpisah) — supaya tidak ada kondisi "sertifikat `flocity.id` diperpanjang, `api.flocity.id` lupa", yang `CLAUDE.md` sebut sebagai risiko utama ("satu sertifikat yang lupa mencakup `api.` mematikan seluruh aplikasi bagi browser, bukan sebagian"). Perintah persisnya ada di §5 langkah 3 — ini **langkah di server sungguhan**, bukan sesuatu yang bisa disiapkan dari repo.

Auto-renew: `certbot` memasang systemd timer / cron sendiri saat instalasi (`certbot.timer` di distro berbasis systemd). Yang **wajib ditambahkan manual** dan belum ada di mana pun: monitoring kegagalan renew (`CLAUDE.md` "HTTPS... Auto-renew wajib, dan kegagalan renew wajib ter-monitor"). Tidak dikerjakan di sini — masuk kerja monitoring §6.

HSTS: `add_header Strict-Transport-Security "max-age=63072000" always;` dipasang di kedua vhost **tanpa** `includeSubDomains` dan **tanpa** `preload`. Alasan ditulis sebagai komentar di `flocity.id.conf` — menyalakan `includeSubDomains` memengaruhi `api.flocity.id` juga (ia adalah subdomain dari `flocity.id`), jadi itu keputusan yang harus diambil untuk kedua host bersamaan sesudah kedua host terbukti TLS-only, bukan efek samping dari menulis satu vhost.

---

## 4. Proses Node dan PHP-FPM — bukan dev environment

**Ini bukan pelanggaran invarian "web dijalankan user sendiri".** Invarian itu (`CLAUDE.md` "Development environment") mengatur **development**: `bun run dev` di host, di luar Docker Compose, dijalankan user — bukan agent. Di **production**, web tetap aplikasi yang harus hidup 24/7 di belakang nginx; itu bukan "development environment" dan tidak pernah disebut begitu di `CLAUDE.md` section "Deployment". `deploy/systemd/flocity-web.service` menjalankan `bun run start` (`next start`, hasil `bun run build`), bukan `bun run dev`.

API production **tidak** memakai `docker-entrypoint.sh` peran `app` (`php artisan serve`) — itu CLI dev server, satu-threaded, tidak untuk production.

> **Keputusan user 2026-12-09, menjawab pertanyaan terbuka §4/§9 sebelumnya: API production CONTAINERIZED, bukan bare-metal.**
>
> Alasan user: image Docker yang dipakai di production **sama** dengan image dev (`api/Dockerfile`) — `docker/php/uploads.ini` (`upload_max_filesize`/`post_max_size` 12M) dan ekstensi `gd`/WebP yang sudah terverifikasi di dev ikut terbawa ke production tanpa dipasang ulang manual. Jalur **bare-metal** (PHP-FPM paket distro langsung di VPS) ditolak secara eksplisit: ia membuka jalur di mana `upload_max_filesize` default sistem (2M, beda dari image) bisa lolos tanpa terdeteksi — persis kegagalan senyap yang §2.1 dokumen ini baru selesai memperbaiki untuk dev. Draf pertama dokumen ini masih menulis dua jalur sebagai opsi terbuka; itu sekarang **salah** dan sudah diperbaiki di bawah serta di `deploy/nginx/api.flocity.id.conf`.
>
> Topologi final:
> - `api/Dockerfile`: base image diganti dari `php:8.4-cli` menjadi **`php:8.4-fpm`**. Satu image, empat peran lewat `CONTAINER_ROLE` (`app`, `queue`, `scheduler` — tidak berubah perilakunya, image `-fpm` tetap menyertakan binary CLI `php` — dan peran baru `fpm` untuk production).
> - `api/docker-entrypoint.sh`: case baru `fpm)` menjalankan `exec php-fpm -F`. **Tidak** menjalankan `migrate --force` otomatis di peran ini — migration tetap langkah terpisah dan terlihat di deploy (§6 di bawah), bukan efek samping start container.
> - nginx tetap di **HOST VPS** (paket distro, bukan di container) — ia hanya perlu bicara ke PHP-FPM, tidak perlu berjalan di dalam Docker.
> - nginx (host) ↔ PHP-FPM (container) lewat **port TCP `127.0.0.1:9000`**, **bukan unix socket**. Alasan: nginx di host dan container PHP-FPM berada di filesystem namespace yang berbeda; unix socket butuh volume share tambahan yang tidak perlu untuk masalah ini. Port dibatasi ke `127.0.0.1` (localhost VPS), tidak pernah `0.0.0.0` — membuka 9000 ke internet berarti FastCGI mentah tanpa TLS atau validasi nginx di depannya.
> - `root` nginx (`/srv/flocity-api/api/public`) menunjuk path **host** hasil bind mount `./api:/var/www/html` (volume yang sudah ada di `docker-compose.yml` dasar) — clone repo di `/srv/flocity-api`, jadi isi container (termasuk `public/index.php`) juga terlihat di host pada path itu. `fastcgi_param SCRIPT_FILENAME` ditulis eksplisit ke path **container** (`/var/www/html/public$fastcgi_script_name`), bukan `$realpath_root$fastcgi_script_name` — nginx di host menemukan berkas lewat path host, tapi proses PHP-FPM yang membuka berkas itu jalan di dalam container dan hanya mengenal path container.
> - `deploy/nginx/api.flocity.id.conf` sudah ditulis ulang untuk satu jalur ini saja — percabangan "containerized vs bare-metal" yang dulu ada sebagai komentar sudah dihapus, diganti catatan bahwa bare-metal sudah ditolak dan kenapa.
> - Compose production: file **terpisah**, `docker-compose.prod.yml` di root — lihat §4.1 di bawah untuk isi dan alasannya.

### 4.1 `docker-compose.prod.yml` — overlay production, bukan file berdiri sendiri

`docker-compose.yml` di root tetap **development only** (komentar baris pertamanya tidak berubah). `docker-compose.prod.yml` adalah **overlay**, dijalankan selalu bersama file dasarnya:

```
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d postgres redis api queue scheduler
```

Isinya, dan kenapa:

- Service `api` diberi `CONTAINER_ROLE: fpm` (bukan `app`) dan `container_name: flocity-api-fpm`, lalu binding port tambahan `"127.0.0.1:9000:9000"` untuk PHP-FPM — dibatasi ke localhost VPS, tidak pernah `0.0.0.0` (lihat §4).
- **Catatan teknis yang wajib diketahui sebelum menambah overlay lain**: diverifikasi langsung lewat `docker compose -f docker-compose.yml -f docker-compose.prod.yml config` (Compose 2.22.0) bahwa Compose menggabungkan `ports:` dengan **append**, bukan replace — tag `!override`/`!reset` tidak berlaku untuk menghapus elemen sequence dari file dasar. Konsekuensinya: port `8000:8000` (role dev `app`) dan `5432`/`6379` (postgres/redis dev) **tetap muncul** di hasil merge, mereka tidak bisa "dihapus" lewat overlay ini.
  - Port 8000 pada `api` aman diabaikan: `CONTAINER_ROLE=fpm` menjalankan `php-fpm -F` (lihat `docker-entrypoint.sh`), tidak ada proses yang listen di 8000 dalam peran itu, jadi binding yang tidak terpakai bukan celah.
  - Port 5432/6379 pada `postgres`/`redis` **bukan diselesaikan lewat Compose** — ditutup lewat **firewall VPS** (ufw deny ke publik, hanya 80/443 terbuka, lihat §5 langkah 7 yang sudah ada). Ini sudah sejalan dengan `CLAUDE.md` "Deployment" ("tidak expose port database/redis ke luar kalau tidak perlu") karena firewall adalah lapis yang benar-benar menolak koneksi dari internet, terlepas dari apa yang Compose publish secara lokal di VPS.
- Service `queue` dan `scheduler`: tidak ada perubahan topologi (`CONTAINER_ROLE` tetap `queue`/`scheduler`, tetap image yang sama, tetap `php artisan queue:work`/loop scheduler) — hanya `restart: unless-stopped` ditambahkan supaya keduanya bangkit otomatis sesudah reboot VPS atau crash, yang tidak relevan di dev (`docker compose up -d` manual tiap sesi kerja).
- **Tidak ada service `web`** — ditulis eksplisit sebagai komentar di file itu sendiri. Lihat §4 di atas: production tetap menjalankan web lewat systemd, bukan Compose.

Divalidasi (2026-12-09) dengan `docker compose -f docker-compose.yml -f docker-compose.prod.yml config` — exit 0, `CONTAINER_ROLE=fpm` pada service `api` muncul di hasil merge, `127.0.0.1:9000` ter-bind, tidak ada service `web`. **Belum dijalankan ke VPS sungguhan** — validasi ini sintaks dan merge semantics saja.

---

## 5. Langkah instalasi — satu kali, butuh akses VPS/DNS

Daftar ini **instruksi untuk user**, bukan sesuatu yang sudah dijalankan. Ditulis eksplisit dan berurutan sesuai permintaan.

1. **DNS**: arahkan `A`/`AAAA` record `flocity.id`, `www.flocity.id`, `api.flocity.id` ke IP VPS. Tunggu propagasi sebelum lanjut (`dig flocity.id`, `dig api.flocity.id`).
2. **nginx + Docker + Node/Bun terpasang di VPS.** nginx dari paket distro (bukan container, lihat §4). Docker + Docker Compose terpasang untuk menjalankan `api`/`queue`/`scheduler` (image `api/Dockerfile`, keputusan §4). Clone repo ke `/srv/flocity-api` (nama direktori ini yang dipakai `root`/bind mount di §4.1 dan `deploy/nginx/api.flocity.id.conf` — path lain butuh menyesuaikan kedua berkas itu). Salin `deploy/nginx/*.conf` ke `/etc/nginx/sites-available/`, symlink ke `sites-enabled/`, salin `deploy/nginx/snippets/proxy-headers.conf` ke `/etc/nginx/snippets/`. `nginx -t` sebelum reload.
3. **Sertifikat TLS kedua host sekaligus**:
   ```
   certbot --nginx -d flocity.id -d www.flocity.id -d api.flocity.id
   ```
   Jalankan **sesudah** DNS kedua host resolve dan **sesudah** vhost HTTP (port 80) aktif — certbot butuh keduanya untuk ACME http-01 challenge. Verifikasi auto-renew: `certbot renew --dry-run`.
4. **Build & jalankan container API production**: dari `/srv/flocity-api`, `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build postgres redis api queue scheduler` (lihat §4.1). `api/docker/php/uploads.ini` sudah terbakar ke image (§2) — tidak ada langkah PHP-FPM manual terpisah, karena topologi production **containerized** (keputusan §4, bare-metal sudah ditolak). Verifikasi: `docker compose exec api php -i | grep -E 'upload_max_filesize|post_max_size'` dari container yang **sungguhan** dipakai nginx — lalu upload nyata 9MB vs 11MB lewat `api.flocity.id` sungguhan.
5. **systemd unit web**: salin `deploy/systemd/flocity-web.service` ke `/etc/systemd/system/`, sesuaikan `WorkingDirectory`/`User`/path `bun`. `systemctl daemon-reload && systemctl enable --now flocity-web`. (Queue dan scheduler API **tidak** memakai systemd di topologi containerized — keduanya container Compose, `restart: unless-stopped` di `docker-compose.prod.yml` menggantikan peran `flocity-queue.service`; unit systemd queue di `deploy/systemd/` adalah sisa draf bare-metal, lihat catatan di berkas itu kalau masih ada referensinya.)
6. **Scheduler**: pada topologi containerized, scheduler adalah container (`CONTAINER_ROLE: scheduler`, loop 60 detik di `docker-entrypoint.sh`) — **bukan** cron VPS. `deploy/systemd/flocity-scheduler.cron` adalah sisa draf bare-metal, tidak dipakai. Verifikasi sesudah container naik: `docker compose logs -f scheduler` menunjukkan baris `schedule:run` baru setiap menit.
7. **Firewall**: tutup port 5432 (PostgreSQL) dan 6379 (Redis) dari internet — di dev keduanya sengaja di-expose ke host (`docker-compose.yml`), di production itu **tidak boleh** terulang. Port 9000 (PHP-FPM) juga **tidak** dibuka di firewall publik — ia sudah dibatasi ke `127.0.0.1` di level Docker (§4.1), firewall menambah lapis kalau binding itu suatu saat salah dikonfigurasi. Hanya 80/443 terbuka publik.
8. **Kredensial production** (`api/.env`, `web/.env`) diisi user langsung di server dari nilai yang hanya Flobamora Technology pegang (`CLAUDE.md` "Keamanan") — **tidak pernah** dikirim lewat chat ini atau disalin dari `.env.example`.

---

## 6. Langkah deploy — berulang tiap rilis

Urutan ini **menegaskan** `CLAUDE.md` section "Deployment", tidak menggantikannya. API dulu, web menyusul.

### API

Topologi containerized (§4) — image dibangun ulang, bukan `composer install` di tempat:

1. `git pull` di `/srv/flocity-api`.
2. `docker compose -f docker-compose.yml -f docker-compose.prod.yml build api queue scheduler` — membangun ulang image dari `api/Dockerfile` (termasuk `composer install --no-dev --optimize-autoloader`, dijalankan di dalam build image, bukan langkah host terpisah).
3. Seeder wilayah & paket — **hanya saat perlu**, idempotent: `docker compose exec api php artisan db:seed --class=...` spesifik, bukan `db:seed` polos yang menjalankan semua.
4. `docker compose exec api php artisan migrate --force`.
5. `docker compose exec api php artisan config:cache && docker compose exec api php artisan route:cache`.
6. `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d api queue scheduler` — recreate ketiga container dari image baru. **Wajib**, bukan opsional (`CLAUDE.md`: worker/scheduler lama menjalankan kode lama) — `up -d` di topologi containerized menggantikan `systemctl restart flocity-queue` yang ditulis di versi bare-metal draf sebelumnya.
7. Verifikasi scheduler hidup: `docker compose logs --since 2m scheduler` menunjukkan baris `schedule:run` dalam 1-2 menit terakhir (bukan `crontab -l` — scheduler production adalah container, lihat §5 langkah 6).
8. Smoke test: `curl https://api.flocity.id/up` (health route Laravel default), satu endpoint publik (contoh `GET /api/entities/{slug}/public` pada entitas terpublikasi nyata), satu alur login (`POST /api/auth/login` kredensial uji).

### Web

1. `git pull` di `/srv/flocity-web`.
2. `bun install --frozen-lockfile`.
3. `bun run build`.
4. `systemctl restart flocity-web`.
5. `nginx -t && systemctl reload nginx` — **hanya kalau** konfigurasi nginx berubah di rilis ini.
6. Smoke test: `curl -s https://flocity.id/<kategori>/<slug-entitas-nyata> | grep -i '<h1'` — pastikan HTML dari server **berisi konten** (nama entitas muncul di markup), bukan shell kosong. Shell kosong lolos `200` tapi gagal SEO (`CLAUDE.md` §SEO) tanpa error apa pun yang terlihat.

Langkah Phase 2 tambahan (seeder fitur/paket, env Midtrans baru, daftar URL webhook di dashboard Midtrans, alarm `payment_webhooks`) — lihat `docs/phase2-progress.md` §"Urutan deploy", tidak diulang di sini.

---

## 7. Staging

**Belum ada.** Dibutuhkan untuk mencatat angka performa PRD §11.1 ("< 2 detik") dan untuk menguji webhook Midtrans sebelum production (`docs/phase2-progress.md` baris 9: "tanpa staging tidak ada tempat menguji webhook sebelum production").

### Apa yang staging butuh, dan siapa yang menyiapkannya

| Kebutuhan | Dari repo? | Keterangan |
|---|---|---|
| Host kedua (VPS terpisah, atau VM/container di VPS yang sama dengan resource terisolasi) | **Tidak** | Akses provisioning di luar repo — user/Flobamora Technology |
| Subdomain, misal `staging.flocity.id` dan `staging-api.flocity.id` | **Tidak** | DNS record baru, user |
| Sertifikat TLS staging | **Sebagian** — vhost nginx bisa disalin dari `deploy/nginx/*.conf` dengan `server_name` diganti | `certbot` tetap butuh DNS staging resolve dulu |
| Database PostgreSQL staging, terpisah dari production dan dev | **Tidak** | Instance baru atau database terpisah di server yang sama; kredensial milik Flobamora Technology |
| Bucket R2 **staging**, terpisah dari `dev-bucket` dan bucket production | **Tidak** | `CLAUDE.md` "Development environment": bucket dev dan production terpisah — staging perlu bucket ketiga dengan alasan yang sama (data uji tidak boleh bercampur dengan data nyata atau data dev lokal) |
| Midtrans **sandbox** (kredensial sudah ada, lihat `CLAUDE.md` checklist Phase 0) | **Ya, sebagian** — kredensial sandbox sudah terverifikasi valid. URL notifikasi webhook staging (`https://staging-api.flocity.id/api/webhooks/midtrans`) didaftarkan di dashboard Midtrans sandbox terpisah dari URL production | Langkah di luar repo, sama seperti production (`docs/phase2-progress.md` langkah 7) |
| `api/.env` dan `web/.env` staging | **Template ada** (`.env.example` kedua app, sudah lengkap) | Nilai staging diisi user; `APP_ENV=staging`, `APP_DEBUG=false` (bukan `true` — staging tetap bisa dicapai dari luar) |
| Konfigurasi nginx, systemd, cron | **Ya** — salin `deploy/nginx/*.conf`, `deploy/systemd/*` dengan `server_name`/path diganti ke staging | Bisa disiapkan sekarang sebagai varian `*-staging.conf` kalau user minta, belum dibuat karena host-nya belum ada untuk diuji |
| Pengukuran performa (`CLAUDE.md`/PRD §11.1) | **Tidak** — butuh staging hidup dulu | Setelah staging ada: `curl -w '%{time_total}'` atau Lighthouse CI terhadap halaman profil publik & direktori, dicatat sebagai angka di `docs/`, bukan kesan |

**Kesimpulan**: staging adalah provisioning infrastruktur (VPS/VM baru, DNS, database, bucket R2 ketiga) yang **tidak bisa disiapkan dari dalam repo** — satu-satunya yang repo ini bisa sediakan lebih dulu adalah konfigurasi nginx/systemd yang siap disalin begitu host-nya ada. Minta user menyediakan host (VPS kedua/VM terisolasi) dan kredensial database/R2/Midtrans sandbox staging sebelum langkah ini bisa dilanjutkan.

---

## 7.1 Audit `qa` Phase 3 (2026-12-10) — `trustProxies` dan port API

`qa` menemukan `api/bootstrap/app.php` tidak memanggil `trustProxies(...)`, sehingga `$request->ip()` di belakang nginx selalu membalas IP nginx, bukan IP pengunjung — rate limit per-IP (`throttle:5,1` login, dkk) jadi **efektif global**: satu pengunjung memakai limit, semua pengunjung lain ikut 429. `backend` memasang `$middleware->trustProxies(at: config('trustedproxy.proxies'), ...)` di `api/bootstrap/app.php`, dibaca dari `api/config/trustedproxy.php` dan env `TRUSTED_PROXIES` (`api/.env.example` baris 143, default `*`) — **ini perbaikan `backend`, bukan task ini**; bagian devops adalah memverifikasi topologi yang membuat `trustProxies(at: '*')` aman atau tidak.

**Verifikasi topologi, dengan bukti:**

- `docker-compose.yml` service `api`: port API dipublish `"${API_PORT:-8000}:8000"` — **tanpa IP di depan**, artinya bind `0.0.0.0:8000` di host mana pun file ini dijalankan, termasuk VPS production (base file ini di-reuse lewat overlay `docker-compose.prod.yml`, bukan diganti). Diverifikasi langsung: `docker port flocity-api` sebelum perbaikan menunjukkan `0.0.0.0:8000->8000/tcp`.
- Production juga mem-bind port 9000 (PHP-FPM) lewat `docker-compose.prod.yml`, dan di sana sudah ditulis `"127.0.0.1:9000:9000"` sejak awal — benar.
- Port 5432 (postgres) dan 6379 (redis) di `docker-compose.yml` juga **tanpa IP** (bind `0.0.0.0`), dan `docker-compose.prod.yml` (draf sebelum perbaikan ini) menulis di komentarnya bahwa keduanya "ditutup lewat firewall VPS (ufw)" — **ini tidak cukup**, dan sudah diperbaiki (lihat di bawah).

**Kesimpulan**: port API (8000), database (5432), dan Redis (6379) **bisa** terjangkau langsung dari internet di production kalau hanya mengandalkan firewall — Docker menulis rule iptables untuk port yang di-publish di chain miliknya sendiri, dievaluasi **sebelum** chain `INPUT` milik `ufw`, sehingga `ufw deny 5432/tcp` **tidak** memblokir koneksi ke port yang sudah dipublish Docker (gotcha Docker+ufw yang dikenal luas; butuh `ufw-docker` atau rule iptables tambahan yang tidak dipasang di dokumen ini). Kalau port 8000 pernah tercapai langsung dari internet di production, `trustProxies(at: '*')` (nilai `TRUSTED_PROXIES=*` default dev yang terlanjur dibawa ke production) **membalik** perbaikan `backend` jadi bypass rate-limit: siapa pun bisa kirim header `X-Forwarded-For` palsu dan dianggap IP manapun yang diinginkan.

**Ditutup** (2026-12-10, `docker-compose.yml` + `docker-compose.prod.yml`): ketiga binding (`api`, `postgres`, `redis`) sekarang eksplisit `127.0.0.1:<port>:<port>` di `docker-compose.yml` dasar — berlaku sama di dev maupun production tanpa bergantung pada overlay mengingatnya, dan tidak bergantung pada firewall dikonfigurasi benar. Diverifikasi dengan `docker compose -f docker-compose.yml -f docker-compose.prod.yml config` (exit 0): seluruh service membalas `host_ip: 127.0.0.1` untuk tiap port. Firewall VPS (§5 langkah 7) tetap dipasang sebagai lapis kedua, bukan satu-satunya lapis.

**Nilai `TRUSTED_PROXIES` yang benar untuk production** (ditulis di `api/.env.example` baris 143 sebagai default `*` — default itu untuk DEV, bukan boleh dibawa apa adanya ke production):

- Karena nginx production berjalan di **host VPS yang sama** (bukan container terpisah di jaringan lain — keputusan §4), request ke PHP-FPM datang dari `127.0.0.1` (nginx host → `127.0.0.1:9000`). Nilai yang benar di `api/.env` production: `TRUSTED_PROXIES=127.0.0.1`.
- **Syarat wajib** sebelum nilai ini aman: port 9000 dan 8000 **tidak pernah** terjangkau dari luar `127.0.0.1` (sudah ditutup di atas) — kalau topologi berubah nanti (nginx dipindah ke VPS/container lain, load balancer ditambah di depan), nilai ini **wajib** diubah ke IP/CIDR nyata reverse proxy tersebut, bukan dibiarkan `127.0.0.1` atau dinaikkan ke `*`.
- **Jangan** pakai `TRUSTED_PROXIES=*` di production — itu mempercayai header `X-Forwarded-For` dari siapa pun yang bisa mencapai port aplikasi, dan satu-satunya alasan ia aman di dev adalah karena port dev memang hanya tercapai dari host yang sama (bukan dari internet).

**Verifikasi sesudah deploy** (butuh VPS sungguhan — **belum bisa dijalankan dari sini**, tandai `[~]` sampai ada staging/production nyata):

1. `[~]` Dari VPS: `curl -I https://api.flocity.id/up` dua kali dengan `X-Forwarded-For` yang berbeda secara manual (`curl -H "X-Forwarded-For: 1.2.3.4"`) — kalau `trustProxies` dan binding benar, header ini **tidak berpengaruh** pada rate limit karena request tetap datang dari nginx di `127.0.0.1`, bukan dari internet langsung; Laravel hanya mempercayai `X-Forwarded-For` yang datang dari IP yang terdaftar di `TRUSTED_PROXIES`.
2. `[~]` Dari **luar** VPS (laptop/mesin lain): `nmap -p 8000,9000,5432,6379 <IP-VPS>` atau `curl --connect-timeout 3 http://<IP-VPS>:8000/up` — wajib **connection refused/timeout**, bukan membalas apa pun. Kalau membalas, binding `127.0.0.1` belum efektif (periksa `docker port` di VPS).
3. `[~]` Dari dua jaringan/IP berbeda (atau dua sesi curl dengan proxy berbeda): percobaan login gagal 5× dari IP A harus memicu 429 **hanya** untuk IP A — IP B tetap bisa login normal setelahnya. Ini bukti rate limit per-pengunjung, bukan global.
4. `[~]` `docker compose exec api php artisan tinker --execute="dd(request()->getTrustedProxies());"` (atau endpoint debug sementara) dari VPS untuk memastikan `TRUSTED_PROXIES` yang terbaca bukan `*` di production.

**`CACHE_STORE` untuk `RateLimiter`**: diverifikasi dari `api/.env.example` baris 54 — `CACHE_STORE=redis`, **bukan** `array`. Driver `array` hanya hidup selama satu proses PHP (tidak dibagi antar request/worker), yang membuat `RateLimiter::attempt()` selalu melihat counter kosong dan rate limit jadi hijau di test tapi mati total di production. `redis` benar untuk production (shared, atomic increment). **Belum diverifikasi dengan percobaan rate-limit nyata di production** — itu langkah verifikasi 3 di atas, butuh VPS.

## 7.2 Audit `qa` Phase 3 (2026-12-10) — container `queue` tidak hidup

`docker compose ps` di environment ini (2026-12-10) membalas `api`, `postgres`, `redis`, `scheduler` berjalan, **`queue` berstatus `Exited (0)`** sejak ±32 menit sebelum ditemukan — bukan crash (`exit 0`, bukan error code lain).

**Akar masalah, dibuktikan lewat `docker logs flocity-queue`**: `api/docker-entrypoint.sh` menjalankan `exec php artisan queue:work --tries=3 --max-time=3600` untuk role `queue`. `--max-time=3600` membuat Laravel **menghentikan worker secara bersih** (`Worker STOPPED Maximum run time exceeded`) setiap ±1 jam dengan sengaja — pola umum untuk membuang memory leak worker long-running, bukan bug `backend`. Yang **hilang** adalah pihak yang menghidupkannya kembali: `docker-compose.yml` (dev) sebelum perbaikan ini **tidak** punya `restart:` policy pada service apa pun, jadi begitu worker keluar bersih, container berhenti dan **diam** — tidak ada error, tidak ada alarm, container tetap `Exited (0)` sampai seseorang menjalankan `docker compose up -d` secara manual. `docker-compose.prod.yml` sudah punya `restart: unless-stopped` untuk `queue` sejak awal (production aman), tapi **dev tidak** — dan dev adalah tempat `backend`/`qa` kerja sehari-hari.

**Konsekuensi**: CLAUDE.md menyatakan Compose menjalankan "API + PostgreSQL + queue + scheduler", dan task ini membuktikan `queue` di dev **tidak benar-benar hidup terus-menerus** — ia mati diam-diam tiap ±1 jam sejak container pertama kali dibuat (23 jam sebelum ditemukan, menurut `docker inspect`). Artinya **job apa pun yang diasumsikan berjalan lewat queue** (email verifikasi, pemrosesan gambar, webhook berat — CLAUDE.md "Yang wajib hidup di production... Queue worker") punya jendela waktu di dev selama task ini berjalan di mana job yang di-dispatch tidak diproses sampai container dihidupkan manual lagi. Ini **tidak otomatis berarti** job belum pernah teruji — test feature Laravel memakai `Queue::fake()` atau `sync` driver yang tidak lewat container ini sama sekali — tapi berarti pengujian manual/E2E yang mengandalkan container `queue` sungguhan selama task ini berisiko job tertunda tanpa ada yang menyadarinya.

**Ditutup** (2026-12-10, `docker-compose.yml`): `restart: unless-stopped` ditambahkan ke service `api`, `queue`, dan `scheduler` di `docker-compose.yml` dasar (bukan hanya overlay production) — docker daemon menghidupkan ulang container begitu proses di dalamnya keluar, termasuk keluar bersih karena `--max-time`. **Diverifikasi dengan menjalankan ulang** (`docker compose up -d postgres redis api queue scheduler`): `docker inspect flocity-queue --format '{{.HostConfig.RestartPolicy.Name}}'` membalas `unless-stopped` sesudah perbaikan, dibandingkan string kosong sebelumnya.

**Catatan penting, bukan bagian dari perbaikan ini**: saat verifikasi di atas dijalankan, service `api`, `queue`, dan `scheduler` masuk status `Restarting (255)` berulang — **log menunjukkan ini disebabkan kode `api/bootstrap/app.php` yang sedang diedit `backend` secara paralel** (`trustProxies` dari §7.1 memanggil `config()` dalam closure `withMiddleware`, melempar `BindingResolutionException: Target class [config] does not exist` saat container reboot ke state kode yang belum selesai). Ini **bukan** akibat perubahan `docker-compose.yml`/`docker-compose.prod.yml` task ini (keduanya hanya mengubah `ports`/`restart`, diverifikasi valid lewat `docker compose config`) — ini efek samping kerja paralel di `api/bootstrap/app.php` yang di luar scope task ini (dilarang menyentuh `api/app/`, dan `bootstrap/app.php` adalah wilayah `backend` saat ini). `restart: unless-stopped` yang baru dipasang justru berguna di sini: begitu `backend` selesai, container akan bangkit sendiri tanpa campur tangan manual. **Tidak diperbaiki** di task ini — dilaporkan ke `backend`/koordinator, bukan disentuh.

---

## 8. Risiko & rencana mundur

Tidak ada migration tabel besar di scope task ini — tidak ada `ALTER TABLE` yang dijalankan. Perubahan task ini murni berkas konfigurasi baru di `deploy/` dan dokumen ini; **tidak menyentuh data**.

Rencana mundur kalau vhost nginx baru menyebabkan masalah di production: `nginx -t` gagal akan menolak reload (nginx tidak pernah menerapkan config yang tidak valid secara paksa) — rollback cukup `git checkout` versi `*.conf` sebelumnya dan `systemctl reload nginx`. Rencana mundur `uploads.ini`: karena sekarang dibakar ke image (§2), rollback berarti rebuild dari commit sebelumnya (`docker compose build api queue scheduler` pada revisi lama) — bukan menghapus satu file di server, karena satu file itu sudah tidak ada di luar image. Kalau bare-metal (jalur alternatif §5 langkah 4): hapus file override, `systemctl restart php8.4-fpm`, kembali ke default `php.ini` (yang berarti upload besar kembali gagal — ini bukan rollback yang aman untuk dibiarkan lama, hanya untuk debugging darurat).

---

## 9. Belum dikerjakan / di luar scope task ini

- **Backup PostgreSQL terjadwal + prosedur restore yang sudah dicoba** (`CLAUDE.md` "Deployment" wajib hidup di production, PRD §15 poin 11) — tidak ada draft skrip atau dokumen di task ini. Perlu task terpisah sebelum go-live production sungguhan.
- **Monitoring** error tracking, uptime kedua host, log terpusat, alarm webhook Midtrans gagal — tidak dikerjakan. Alarm `payment_webhooks` bahkan belum relevan sampai Tahap 4 Phase 2 selesai.
- ~~**Keputusan containerized vs bare-metal untuk API production** (§4)~~ — **TERJAWAB 2026-12-09, keputusan user**: containerized. Bare-metal ditolak (alasan di §4). `deploy/nginx/api.flocity.id.conf`, `docker-compose.prod.yml`, `api/Dockerfile` (base `php:8.4-fpm`), dan `api/docker-entrypoint.sh` (case `fpm`) sudah ditulis untuk jalur ini saja — tidak ada percabangan tertulis lagi di berkas manapun.
- Varian `*-staging.conf` untuk nginx belum dibuat — menunggu host staging ada supaya `server_name` dan path sertifikat bisa benar, bukan ditebak.
- **Midtrans: metode pembayaran (VA bank + QRIS)** — nama variabel env sudah ditambahkan di `api/.env.example` (lihat §10 di bawah), tapi pengaktifan metode spesifik di dashboard Midtrans (bank VA mana, QRIS) **belum dilakukan** — langkah tangan user, §10. Kode yang membaca variabel ini (Snap `enabled_payments`) adalah pekerjaan `backend` Tahap 4, bukan task ini.

---

## 10. Midtrans — metode pembayaran (VA bank + QRIS saja)

Keputusan user 2026-12-09: **hanya Virtual Account bank dan QRIS diaktifkan.** Kartu kredit dan e-wallet **tidak** diaktifkan. Ini infrastruktur/config saja — kode yang memakainya (`Snap::getSnapToken` dengan `enabled_payments`, webhook handler) adalah pekerjaan `backend` Tahap 4 Phase 2, **tidak ditulis di task ini**.

### 10.1 Variabel env ditambahkan

Di `api/.env.example`, blok `--- Midtrans ---` (nama variabel saja, tanpa nilai, sesuai pola berkas ini):

```
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true
MIDTRANS_ENABLED_PAYMENTS=bca_va,bni_va,bri_va,permata_va,other_va,gopay,qris
MIDTRANS_PAYMENT_EXPIRY_DURATION=24
MIDTRANS_PAYMENT_EXPIRY_UNIT=hour
```

- `MIDTRANS_ENABLED_PAYMENTS`: daftar dipisah koma, dibaca `backend` nanti jadi array untuk parameter Snap `enabled_payments` (`midtrans/midtrans-php` 2.6, dikonfirmasi lewat Context7 — `Snap::getSnapToken($transaction)` menerima `enabled_payments` sebagai array channel string, contoh resmi: `['credit_card','cimb_clicks','mandiri_clickpay','echannel']`). Nilai default yang ditulis di `.env.example` (`bca_va,bni_va,bri_va,permata_va,other_va,gopay,qris`) mencakup channel VA bank umum + QRIS (`gopay` muncul di payload Midtrans sebagai prasyarat teknis untuk kanal QRIS dinamis pada beberapa versi Snap — **bank spesifik mana yang benar-benar diaktifkan tetap keputusan user di dashboard, lihat §10.2**, nilai ini hanya contoh yang bisa langsung dipakai `backend` tanpa diubah strukturnya). Kartu kredit (`credit_card`) dan e-wallet lain (`shopeepay`, dll) **sengaja tidak** ada di daftar ini.
- `MIDTRANS_PAYMENT_EXPIRY_DURATION` + `MIDTRANS_PAYMENT_EXPIRY_UNIT`: dipasangkan jadi parameter Snap `custom_expiry` (`{"expiry_duration": N, "unit": "hour"}` pada payload `transaction_details`/root, sesuai dokumentasi Midtrans Snap). Default 24 jam — pembayaran VA/QRIS yang tidak dibayar dalam 24 jam otomatis `expired` (sejalan dengan status pembayaran satu-arah di `CLAUDE.md` "Pembayaran": `pending` → `expired`, scheduler/webhook yang menuliskannya, bukan dicek saat request).

Tidak ada nilai rahasia ditambahkan — hanya nama variabel dan contoh daftar channel (bukan secret).

### 10.2 Langkah tangan user — dashboard Midtrans (bukan kode, tidak ada test otomatis)

Dikerjakan **dua kali terpisah**: sekali di dashboard **sandbox** (sudah ada kredensialnya, lihat `CLAUDE.md` checklist Phase 0), sekali lagi di dashboard **production** nanti sesudah kredensial production diisi (`CLAUDE.md` "Keamanan": kredensial production milik Flobamora Technology, diisi user langsung di server). Keduanya **environment terpisah** di Midtrans — kredensial dan langkah di bawah tidak otomatis ikut dari sandbox ke production.

1. Login dashboard Midtrans (sandbox dulu, production nanti terpisah).
2. **Settings > Payment Methods** (nama menu sesuai dashboard Midtrans saat ini — Context7 tidak mencakup UI dashboard, hanya API, jadi label menu bisa sedikit berbeda; cari bagian pengaturan metode pembayaran kalau nama ini sudah berubah).
3. Aktifkan **Virtual Account** untuk bank yang diinginkan (BCA/BNI/BRI/Permata/Mandiri, atau kombinasi lain) — **pemilihan bank spesifik adalah keputusan bisnis user, bukan keputusan teknis**; tidak ditebak di task ini.
4. Aktifkan **QRIS**.
5. **Jangan** aktifkan kartu kredit atau e-wallet lain — keputusan user 2026-12-09 membatasi hanya ke VA bank + QRIS.
6. **Settings > Configuration > Payment Notification URL** (atau nama setara di dashboard saat ini): daftarkan URL webhook. Rute webhook **belum ada** di kode (`backend` belum menulis handler Tahap 4) — path yang **direncanakan** dan dipakai sebagai acuan `backend` nanti: `https://api.flocity.id/api/webhooks/midtrans` (sandbox: ganti host ke `https://staging-api.flocity.id/api/webhooks/midtrans` kalau staging sudah ada, lihat §7; sebelum staging ada, sandbox sementara menunjuk ke `api.flocity.id` yang sama dengan production — **wajib dipindah** ke host staging begitu §7 selesai, supaya notifikasi sandbox tidak pernah mendarat di endpoint production).
7. **Verifikasi tanda tangan webhook** (`signature_key` dari `MIDTRANS_SERVER_KEY` + `order_id` + `status_code` + `gross_amount`, sesuai algoritma resmi Midtrans) adalah kode `backend`, bukan langkah dashboard — dicatat di sini hanya sebagai pengingat urutan: URL **tidak boleh** didaftarkan dan dianggap "siap" sebelum handler verifikasi tanda tangan ada, karena endpoint tanpa verifikasi menerima notifikasi palsu sebagai asli.
8. Sandbox dan production **punya kredensial dan Payment Notification URL yang berbeda** — jangan menyalin pengaturan sandbox ke production dengan asumsi otomatis sama; tiap environment diisi terpisah.
