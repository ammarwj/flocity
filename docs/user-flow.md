# User Flow — Flo City

Deliverable Phase 0 (PRD §13). Dokumen ini menjawab **apa yang dilihat dan dilakukan orang**, bukan endpoint apa yang dipanggil. Dibaca dua pihak:

- **Product Owner** — untuk menyetujui bahwa alurnya memang begini.
- **Tim dev** — sebagai acuan halaman, state kosong, dan pesan gagal yang wajib ada.

Sumber: PRD §5 (public platform), §6 (entity dashboard), §7 (pembayaran), §8 (admin), §12 (UI/UX), §14 (acceptance), §19 (prinsip PO). Aturan teknis dan invarian: `CLAUDE.md`. Kontrak visual: skill `design-system`. Skema: `docs/erd.md`.

Status: rancangan Phase 0. Kalau dokumen ini bertentangan dengan `CLAUDE.md`, `CLAUDE.md` menang dan dokumen ini yang salah.

---

## Cara membaca

| Tanda | Arti |
|---|---|
| **Langkah** | Satu baris = satu hal yang user lakukan atau satu layar yang ia lihat |
| **Dilihat user** | Isi layar dengan kata-kata yang benar-benar tampil |
| **Gagal** | Titik yang bisa gagal + pesan yang ditampilkan |
| **Kosong** | Keadaan ketika belum ada data |
| **Ketukan** | Jumlah ketukan/klik dari titik awal sampai tujuan |

### Aturan yang mengikat seluruh alur

Dilanggar = rencana di-revert. Semuanya dari PRD/`CLAUDE.md`, bukan selera.

1. **Profil publik, direktori, dan layanan publik dibuka tanpa login.** Tidak ada dinding login, tidak ada "daftar untuk melihat nomor telepon" (PRD §19 poin 3–4).
2. **Layanan darurat gratis, tanpa login, tanpa paket.**
3. **Konsekuensi dinyatakan sebelum klik.** Downgrade, pembatalan, hapus foto, hapus entitas — teks konsekuensinya ada di dialog konfirmasi, bukan ditemukan sesudahnya.
4. **"Belum diisi" dan "tidak tersedia di paket ini" adalah dua pesan berbeda.** Yang pertama mengajak mengisi, yang kedua mengajak upgrade. Keduanya tidak boleh dipakai bergantian.
5. **Kontrol yang hanya bisa menjawab 422 disembunyikan, bukan dikelabukan.** Tombol "Unggah foto" pada entitas yang sudah mencapai batas paket diganti baris penjelasan + tautan upgrade, bukan tombol kelabu yang membuat orang mengeklik berulang.
6. **Tidak ada emoji** di tombol, judul, label, state kosong, pesan error, maupun notifikasi (`CLAUDE.md`, PRD §18.1 poin 7).
7. **Nama aksi konsisten:** "Publikasikan" → status "Dipublikasikan". "Ajukan verifikasi" → "Menunggu verifikasi" → "Terverifikasi". Tidak pernah berganti kata di tengah alur.
8. **Bahasa pemilik warung.** "Profil Anda sudah bisa dilihat orang", bukan "status entity: published". Tidak ada kata *slug*, *endpoint*, *payload*, *webhook*, *cache* di antarmuka.
9. **Bentuk penolakan hanya tiga, dan dipilih satu per kasus:**
   - **Tidak berhak (role)** → "Hanya pemilik yang dapat melakukan ini." Kontrolnya tidak ditampilkan sejak awal.
   - **Tidak tercakup paket** → "Fitur ini tersedia pada paket Basic ke atas." + tombol "Lihat paket".
   - **Input salah** → pesan inline di bawah field yang salah, bukan toast.
10. **Satu aksen kuning per halaman.** Satu aksi paling penting saja yang berwarna `accent`.

---

## Ringkasan ketukan

Angka ini yang diuji saat UAT. Lebih dari 5 ketukan untuk tugas sederhana adalah masalah, dan di tabel ini disebut apa adanya.

| Alur | Ketukan | Nilai |
|---|---|---|
| 2. Darurat: beranda → menelepon ambulans | **2** (wilayah diingat: **1**) | Target. Wajib dijaga |
| 1. Anonim: beranda → aksi di profil | 3–4 | Wajar |
| 4. Berpindah entitas | 2 | Wajar |
| 8. Admin: antrean → putusan | 3 | Wajar |
| 7. Mengundang pengelola | 4 | Wajar |
| 5. Upgrade paket | 5 + pembayaran di luar aplikasi | Batas atas. Jangan ditambah |
| 3. Pemilik baru: daftar → profil terpublikasi | **13 pada alur PRD §6.2 apa adanya** | **Masalah.** Usul pemendekan ke **6** ada di §3.0 |

---

## 1. Pengunjung anonim mencari entitas

Tanpa login sama sekali. Ini alur yang menentukan apakah profil Free "dapat ditemukan masyarakat" (PRD §19 poin 4).

### 1.1 Tiga pintu masuk

| Pintu | Mendarat di | Catatan |
|---|---|---|
| Beranda `flocity.id` | Beranda | Pencarian, kategori, layanan darurat, rekomendasi |
| Hasil Google | **Langsung halaman profil** | Karena itu halaman profil wajib dirender di server (PRD §11.3) |
| Scan QR Code | **Langsung halaman profil** | Termasuk lewat slug lama; lihat §1.6 |

Pengunjung dari Google dan QR **tidak pernah melewati beranda**. Halaman profil karena itu harus bisa berdiri sendiri: ia menjelaskan apa itu Flo City lewat header dan satu baris di footer, bukan mengasumsikan orang sudah tahu.

### 1.2 Dari beranda

1. Buka beranda.
   **Dilihat user:** judul besar, satu baris penjelasan, bar pencarian ("Cari usaha, sekolah, organisasi, layanan…" + pemilih lokasi + tombol "Cari"), sepuluh tile kategori, panel **Layanan Darurat** (lihat alur 2), rekomendasi entitas, event terbaru, footer.
2. Dua jalan:
   - **Mengetik** di bar pencarian lalu "Cari".
   - **Mengetuk satu tile kategori** — ini jalan untuk orang yang tidak tahu harus mengetik apa, dan itu mayoritas.
3. Mendarat di **Direktori**, sudah tersaring sesuai yang dipilih.

**Gagal / kosong di beranda:** kalau API kategori tidak bisa dihubungi, beranda tetap tampil dengan bar pencarian dan panel layanan darurat; blok kategori diganti satu baris "Daftar kategori sedang tidak dapat dimuat. Coba muat ulang halaman." Panel layanan darurat **tidak pernah** ikut hilang karena kegagalan blok lain — ia blok terpisah.

### 1.3 Direktori dengan filter wilayah

4. Lihat hasil.
   **Dilihat user:** jumlah hasil ("128 entitas"), kartu entitas (logo, nama, kategori, lokasi, deskripsi singkat, badge "Terverifikasi" bila ada, tombol "Lihat profil"), filter, pengurutan, halaman berikutnya.
   **Filter:** Kategori → Provinsi → Kabupaten/Kota → Kecamatan, bertingkat. Kabupaten tidak bisa dipilih sebelum provinsi dipilih — dan daftar kabupaten **disembunyikan**, bukan ditampilkan kosong.
   **Urutan:** "Paling relevan", "Terbaru", "Nama A–Z".
   Entitas bersponsor punya penempatan khusus dan **wajib** berlabel "Sponsor" (PRD §5.5). Label itu tidak bisa diklik dan tidak bisa dimatikan.

**Kosong — nol hasil.** Ini state yang paling sering terlihat di awal hidup produk, jadi ia bukan pesan satu baris:

> **Belum ada entitas yang cocok**
> Tidak ada hasil untuk "kopi" di Kecamatan Oebobo.
> [Hapus filter kecamatan] [Hapus semua filter]
> Cari di seluruh Kota Kupang — 42 entitas
> Punya usaha di sini? [Daftarkan gratis]

Tiga hal yang wajib ada di state ini: menyebut filter mana yang menyebabkan nol, menawarkan pelonggaran **satu tingkat** (bukan "reset semua" saja), dan menawarkan pendaftaran. Nol hasil adalah momen akuisisi terbaik yang dimiliki produk ini.

**Gagal — pencarian error:** "Pencarian sedang tidak dapat diakses. Coba lagi sebentar." Filter yang sudah dipilih **tetap terpasang**, tidak direset.

### 1.4 Halaman profil entitas

5. Ketuk "Lihat profil". URL: `flocity.id/<kategori>/<slug>`.
   **Dilihat user, urut dari atas:** cover (bila paket mencakup) → logo, nama, kategori, badge verifikasi → **baris aksi** → alamat → jam operasional (dengan status "Buka sekarang" / "Tutup") → deskripsi → galeri → katalog → artikel → media sosial → footer.

**Baris aksi adalah bagian terpenting halaman ini.** Ia menempel (sticky) di bawah layar pada ponsel, karena 3 dari 4 tujuan orang membuka profil adalah menghubungi:

| Tombol | Hasil | Syarat |
|---|---|---|
| **Telepon** | Membuka aplikasi telepon dengan nomor terisi | Nomor telepon terisi |
| **WhatsApp** | Membuka WhatsApp dengan sapaan terisi | Paket Basic ke atas (PRD §2.1 B) + nomor terisi |
| **Arah** | Membuka aplikasi peta ke lokasi entitas | Koordinat atau alamat terisi |

**Yang tidak boleh terjadi di halaman ini:** tidak ada tombol "Login untuk melihat kontak", tidak ada popup minta daftar, tidak ada penundaan konten di balik JavaScript. Semua konten sudah ada di HTML yang dikirim server.

**Kosong — profil baru yang minim isi.** Profil Free yang baru dipublikasikan hanya punya nama, kategori, alamat, dan nomor. Halaman itu tetap harus terlihat utuh, bukan seperti halaman rusak:
- Tidak ada logo → kotak berisi inisial nama di atas tint kategori. Bukan ikon gambar rusak.
- Galeri kosong → **seluruh section galeri tidak dirender.** Judul "Galeri" sendirian di atas ruang kosong terlihat seperti bug.
- Deskripsi kosong → tidak dirender.
- Jam operasional kosong → tidak dirender. **Tidak** ditulis "Jam operasional: belum diisi" — itu pesan untuk pemilik di dashboard, bukan untuk pengunjung.

Aturannya: **di halaman publik, yang belum diisi tidak terlihat; di dashboard, yang belum diisi diberi tahu.** Pengunjung tidak perlu tahu apa yang pemiliknya lupa.

**Gagal di halaman profil:**

| Keadaan | Yang ditampilkan |
|---|---|
| Slug tidak ada | Halaman 404: "Profil ini tidak ditemukan. Mungkin tautannya salah atau profilnya sudah dihapus." + bar pencarian + "Buka direktori" |
| Profil masih draf / tidak dipublikasikan | 404 yang **sama**. Tidak pernah "profil ini belum dipublikasikan" — itu membocorkan keberadaan data orang lain |
| Profil disuspensi | 404 yang sama |
| API mati saat render | Halaman error dengan bar pencarian dan panel layanan darurat. Jangan pernah layar putih |

### 1.5 Aksi: telepon, WhatsApp, arah

6. Ketuk "Telepon" → aplikasi telepon terbuka, nomor terisi, user menekan panggil sendiri.
   Ketuk "WhatsApp" → WhatsApp terbuka dengan teks awal, misalnya "Halo, saya menemukan Kopi Nusantara di Flo City."
   Ketuk "Arah" → aplikasi peta terbuka ke lokasi.

**Ketukan total: 3–4** (kategori/cari → kartu → tombol aksi, plus satu ketukan filter bila dipakai). Ini di dalam batas.

**Gagal:** nomor tidak valid atau kosong → tombolnya **tidak ditampilkan**. Tombol telepon yang membuka panggilan ke nomor kosong adalah kegagalan yang terlihat di depan orang lain.

### 1.6 Masuk lewat QR Code dan slug lama

7. Scan QR di stiker warung → kamera membuka URL → **profil langsung terbuka**. Nol ketukan tambahan.
8. Kalau pemilik sudah mengubah nama sehingga slug berubah, URL lama dijawab **redirect permanen** ke slug baru. User tidak melihat apa pun selain profil yang benar — tidak ada halaman "Anda dialihkan".

Ini bukan fitur tambahan. Stiker yang sudah tertempel tidak bisa dicetak ulang (PRD §6.9, §14; invarian slug di `CLAUDE.md`).

---

## 2. Layanan darurat — alur paling genting

Orang di alur ini sedang panik, mungkin memegang ponsel dengan satu tangan, mungkin di jaringan buruk. Setiap elemen yang bukan nomor telepon adalah gangguan.

**Target: satu ketukan untuk menelepon, dua kalau wilayah belum diketahui.**

### 2.1 Alur

1. Buka beranda (atau `flocity.id/darurat` langsung).
2. **Panel Layanan Darurat tampil di beranda tanpa perlu menggulir ke bawah jauh** — ia berada langsung di bawah bar pencarian, bukan di tengah halaman, bukan di footer.
   **Dilihat user:** panel berlatar `danger-bg`, eyebrow "Layanan Darurat", nama wilayah aktif ("Kota Kupang") dengan tautan kecil "Ganti wilayah", lalu daftar tiga sampai lima layanan terpenting. Tiap baris: nama layanan, nomor dicetak besar, dan tombol **"Telepon"**.
3. Ketuk **"Telepon"** pada baris yang dibutuhkan → aplikasi telepon terbuka, nomor terisi.

**Ketukan: 1.**

### 2.2 Kalau wilayah belum diketahui

Nomor ambulans berbeda per wilayah, jadi wilayah harus diketahui. Tapi **menanyakan wilayah tidak boleh menunda tampilnya nomor**.

Urutan sumber wilayah, berhenti pada yang pertama berhasil:
1. Wilayah yang diingat dari kunjungan sebelumnya.
2. Wilayah hasil izin lokasi, **kalau izinnya sudah pernah diberikan**. Dialog izin lokasi tidak pernah dimunculkan di dalam alur darurat — menunggu orang membaca dialog izin browser saat panik adalah kegagalan desain.
3. Tidak ada keduanya → panel menampilkan **nomor nasional dan nomor lintas wilayah lebih dulu**, dengan satu baris di bawahnya: "Pilih wilayah untuk nomor terdekat".

**Ketukan saat wilayah belum diketahui: 2** (pilih wilayah → Telepon). Itu batas atas yang diizinkan untuk alur ini.

### 2.3 Halaman layanan publik lengkap

Untuk kategori di luar lima teratas (PLN, BPBD, SAR, instansi pemerintah):

1. Ketuk "Lihat semua layanan" di panel → halaman **Layanan Publik**.
2. Pilih kategori (Pemadam Kebakaran, Ambulans, Rumah Sakit, Puskesmas, Kepolisian, BPBD, SAR, PLN, Instansi Pemerintah, Lainnya).
3. Lihat daftar layanan di wilayah aktif.
4. Ketuk "Telepon" atau "Arah".

**Dilihat user per layanan:** nama, kategori, nomor, alamat, jam operasional, tombol "Telepon", tombol "Arah", dan **baris kecil "Sumber data: … · Terakhir diperiksa: 12 November 2026"**.

Baris sumber dan tanggal itu wajib tampil (PRD §5.6). Orang berhak tahu seberapa baru nomor yang akan ia tekan.

### 2.4 Gagal dan kosong

| Keadaan | Yang ditampilkan |
|---|---|
| Belum ada data layanan untuk wilayah itu | "Belum ada data layanan darurat terverifikasi untuk Kabupaten Kupang." + **nomor nasional dan nomor wilayah induk (provinsi) tetap ditampilkan** + tautan "Laporkan nomor yang kami lewatkan" |
| API layanan publik mati | Nomor yang terakhir berhasil dimuat **tetap ditampilkan** dari cache, dengan baris "Data mungkin tidak terbaru." Panel kosong di alur darurat tidak boleh terjadi hanya karena satu permintaan gagal |
| Nomor belum terverifikasi | **Tidak ditampilkan sama sekali.** Nomor darurat yang salah lebih berbahaya daripada nomor yang tidak ada (PRD §5.6, `docs/erd.md` §7) |

### 2.5 Yang sengaja tidak ada di alur ini

- Tidak ada login, tidak ada pembatasan paket, tidak ada iklan, tidak ada banner sponsor di dalam panel darurat.
- Tidak ada animasi masuk. Panel ini tampil langsung tanpa fade.
- Tidak ada nomor yang ditulis di dalam kode. Semua nomor berasal dari data yang diisi admin dan sudah diverifikasi (`CLAUDE.md`: nomor layanan darurat tidak hardcode).

---

## 3. Pemilik entitas baru

### 3.0 Temuan: alur PRD §6.2 terlalu panjang — usul pemendekan

PRD §6.2 menyebut sepuluh langkah pembuatan entitas, dan di luar itu masih ada registrasi serta verifikasi email. Dihitung apa adanya:

> beranda → form daftar → kirim → layar "cek email" → buka email → klik tautan → dashboard kosong → Tambah Entitas → pilih kategori → isi nama → isi deskripsi → isi alamat → isi kontak → unggah logo → Simpan → Publikasikan
> = **13 ketukan, 7 layar**, dengan satu lompatan keluar aplikasi (email) di tengah.

Untuk pemilik warung yang mendaftar dari ponsel sambil melayani pembeli, ini terlalu panjang. Tingkat putus di tengah akan tinggi, dan yang hilang justru profil Free — persis yang diminta PRD §19 poin 2 dan 4 untuk tumbuh.

**Usul pemendekan ke 6 ketukan, 4 layar:**

| Perubahan | Sebelum | Sesudah |
|---|---|---|
| Form pembuatan entitas | 5 layar bertahap | **Satu halaman**, satu tombol di bawah |
| Field wajib | kategori, nama, deskripsi, alamat, kontak, logo | **kategori, nama, wilayah, nomor telepon** — empat |
| Deskripsi & logo | wajib sebelum simpan | **opsional**, diminta sesudah publikasi lewat kartu "Lengkapi profil" |
| Simpan lalu publikasi | dua tombol, dua langkah | **satu tombol "Simpan dan publikasikan"**, dengan "Simpan sebagai draf" sebagai tautan sekunder |
| Verifikasi email | memblokir pembuatan entitas | **tidak memblokir pembuatan dan penyuntingan**; memblokir **publikasi** |

Yang terakhir perlu diperhatikan: user tetap harus memverifikasi email sebelum profilnya tampil ke publik, tapi ia bisa mengisi profil sambil menunggu email datang. Email yang lambat tidak lagi menjadi tembok di tengah alur.

**Tiga hal ini mengubah perilaku produk dan menunggu persetujuan Product Owner** — dirangkum ulang di §9: logo & deskripsi jadi opsional saat pembuatan, verifikasi email memblokir publikasi (bukan pembuatan), dan form satu halaman menggantikan wizard.

Alur di bawah ditulis dalam **bentuk yang sudah dipendekkan**. Kalau PO menolak, alur kembali ke PRD §6.2 apa adanya dan angka 13 ketukan di atas berlaku.

### 3.1 Daftar

1. Dari beranda, ketuk **"Buat profil gratis"**.
2. **Layar 1 — Daftar.**
   **Dilihat user:** judul "Buat akun Flo City", field Nama, Email, Password, satu kotak centang "Saya menyetujui Ketentuan Penggunaan dan menyatakan berhak mengelola informasi entitas yang saya daftarkan" (PRD §6.2), tombol **"Daftar"**, dan tautan "Sudah punya akun? Masuk".
   Satu baris di bawah tombol: "Membuat profil entitas gratis, tanpa biaya dan tanpa batas waktu." Itu menjawab kecurigaan pertama setiap pemilik usaha.
3. Ketuk "Daftar".

**Gagal di layar ini — semuanya inline di bawah field, bukan toast:**

| Keadaan | Pesan |
|---|---|
| Email sudah terdaftar | "Email ini sudah terdaftar. [Masuk] atau [lupa password]." Jangan "email sudah dipakai" tanpa jalan keluar |
| Format email salah | "Alamat email ini sepertinya belum lengkap. Contoh: nama@email.com" |
| Password terlalu pendek | "Password minimal 8 karakter." Ditampilkan **sambil mengetik**, bukan sesudah submit |
| Ketentuan belum dicentang | "Centang persetujuan ketentuan untuk melanjutkan." |
| Server mati | "Pendaftaran sedang tidak bisa diproses. Coba lagi sebentar." **Isi form tetap ada**, tidak dikosongkan |

### 3.2 Verifikasi email

4. **Layar 2 — Cek email.**
   **Dilihat user:** "Kami mengirim tautan verifikasi ke budi@email.com. Buka email itu untuk mengaktifkan akun Anda." Tombol **"Lanjut buat profil"** (ini kunci pemendekan — ia tidak terkunci), tautan "Kirim ulang email" (dengan jeda minimal 60 detik dan hitungannya terlihat), tautan "Ganti alamat email".
5. User membuka email dan mengetuk tautan — bisa sekarang, bisa nanti.
   **Dilihat user sesudah mengetuk:** "Email Anda sudah terverifikasi." + tombol lanjut ke dashboard.

**Gagal:**

| Keadaan | Pesan |
|---|---|
| Email tidak datang | Tautan "Kirim ulang email" + satu baris "Periksa juga folder Spam atau Promosi." |
| Tautan kedaluwarsa | "Tautan ini sudah kedaluwarsa. [Kirim tautan baru]" — bukan 404, bukan "invalid token" |
| Tautan sudah dipakai | "Email Anda sudah terverifikasi sebelumnya." + tombol ke dashboard. Bukan pesan error |
| Salah mengetik alamat email | "Ganti alamat email" tersedia di layar 2 **tanpa perlu login ulang** |

### 3.3 Buat entitas pertama

6. **Layar 3 — dashboard, keadaan kosong.** Kalau akun belum punya entitas, dashboard **tidak** menampilkan kartu statistik yang semuanya nol. Ia menampilkan satu kartu:

> **Belum ada entitas**
> Buat profil pertama Anda. Gratis, dan bisa ditemukan orang di Flo City hari ini juga.
> [Buat entitas]

7. Ketuk "Buat entitas" → **Layar 4 — Buat entitas**, satu halaman.
   **Dilihat user, urut:**
   - **Kategori** — pemilih visual sepuluh tile, bukan dropdown. Pemilik warung mengenali "Bisnis dan UMKM" dari gambar lebih cepat daripada dari daftar teks.
   - **Nama entitas** — di bawahnya, saat mengetik, muncul pemeriksaan duplikasi (PRD §6.2): "Sudah ada **Kopi Nusantara** di Kota Kupang. Kalau itu usaha Anda, [minta akses] daripada membuat profil baru." **Peringatan, bukan penghalang** — nama yang sama di kota berbeda itu normal.
   - **Wilayah** — Provinsi → Kabupaten/Kota → Kecamatan → Desa/Kelurahan, bertingkat. Alamat jalan opsional di sini.
   - **Nomor telepon** — satu field. Di bawahnya kotak centang "Nomor ini juga WhatsApp".
   - Blok lipat **"Tambahkan sekarang (opsional)"**: logo, deskripsi singkat, jam operasional, media sosial.
   - Tombol **"Simpan dan publikasikan"**, dengan tautan sekunder "Simpan sebagai draf".

8. Ketuk **"Simpan dan publikasikan"**.
   Dialog konfirmasi — konsekuensi dinyatakan **sebelum** klik:

> **Publikasikan profil ini?**
> Profil akan bisa dilihat siapa pun di `flocity.id/bisnis-umkm/kopi-nusantara` dan muncul di direktori serta hasil pencarian.
> Anda bisa menyembunyikannya kembali kapan saja.
> [Publikasikan] [Batal]

9. **Dipublikasikan.** Layar berhasil, bukan hanya toast:

> **Profil Anda sudah bisa dilihat orang**
> flocity.id/bisnis-umkm/kopi-nusantara  [Salin tautan]  [Lihat profil]
> [QR Code Anda sudah siap — Unduh]
> Lengkapi profil: logo, deskripsi, jam buka — 3 hal tersisa

**Ketukan: 6** (Buat profil gratis → Daftar → Lanjut buat profil → Buat entitas → Simpan dan publikasikan → Publikasikan). Verifikasi email berjalan paralel, di luar hitungan.

**Gagal di layar buat entitas:**

| Keadaan | Pesan |
|---|---|
| Nama kosong | Inline: "Isi nama entitas." Scroll otomatis ke field itu |
| Kategori belum dipilih | Inline di atas tile: "Pilih satu kategori." |
| Wilayah belum lengkap | "Pilih kabupaten/kota." Field yang belum bisa dipilih **disembunyikan**, tidak ditampilkan kelabu |
| Logo lebih dari 10MB | "Ukuran gambar maksimal 10MB. Gambar ini 14MB." Ditolak **di server**; pemeriksaan di browser hanya mempercepat kabar (`CLAUDE.md`) |
| Format logo tidak didukung | "Gunakan gambar JPG atau PNG." SVG ditolak dengan pesan yang sama |
| Unggahan gagal di tengah | "Logo gagal diunggah. Isi profil Anda sudah tersimpan — coba unggah lagi." **Jangan** kehilangan isian lain karena satu gambar gagal |
| Publikasi ditolak karena email belum terverifikasi | "Verifikasi email Anda dulu agar profil bisa dipublikasikan. [Kirim ulang email]" — **profilnya tetap tersimpan sebagai draf**, bukan hilang |
| Slug bentrok | Ditangani sistem, tidak diperlihatkan. Sistem menambah pembeda wilayah, bukan angka: `kopi-nusantara-kupang`, bukan `kopi-nusantara-2` |

### 3.4 QR Code

10. Dari menu **QR Code**.
    **Dilihat user:** gambar QR, URL di bawahnya, tombol **"Unduh gambar"** (PNG untuk layar) dan **"Unduh siap cetak"** (resolusi tinggi, dengan nama entitas dan logo Flo City di bawah kode).
    Satu baris: "QR ini tetap berfungsi meskipun Anda mengubah nama atau alamat profil." Itu menjawab kekhawatiran orang yang akan mencetak stiker.

**Kosong:** entitas yang masih draf tetap mendapat QR Code, dengan baris "Profil masih draf. QR ini akan menampilkan halaman tidak ditemukan sampai Anda mempublikasikan. [Publikasikan]" — konsekuensi dinyatakan sebelum ia mencetak seratus stiker.

---

## 4. Pemilik dengan banyak entitas

PRD §3.3: satu akun, banyak entitas, berpindah **tanpa login ulang**.

1. Masuk ke dashboard.
2. **Pemilih entitas ada di kiri atas header dashboard, terlihat di setiap halaman.**
   **Dilihat user:** logo kecil + nama entitas aktif + tanda panah. Diketuk, ia membuka daftar: tiap baris berisi logo, nama, badge paket ("Free", "Basic", "Advance", "Premium"), dan status ("Dipublikasikan", "Draf", "Menunggu verifikasi"). Paling bawah: **"Tambah entitas"**.
3. Ketuk satu entitas → seluruh dashboard berpindah konteks, **di halaman yang sama**. Kalau sedang di halaman Galeri entitas A, ia pindah ke Galeri entitas B, bukan dilempar ke Overview.

**Ketukan: 2.**

### 4.1 Yang wajib benar di alur ini

- **Entitas aktif selalu terlihat.** Pemilik empat entitas yang menghapus foto di entitas yang salah adalah kegagalan antarmuka, bukan kelalaian user. Nama entitas aktif ikut tampil di judul halaman dan di dialog konfirmasi apa pun yang merusak data: "Hapus foto ini dari **Kopi Nusantara**?"
- **Paket per entitas, bukan per akun.** Pemilik bisa punya Kopi Nusantara di Premium dan Warung Sejahtera di Free. Halaman galeri untuk keduanya memperlihatkan batas berbeda. Batas dibaca dari entitas aktif, bukan dari akun (invarian langganan, `CLAUDE.md`).
- **Role per entitas, bukan per akun.** Orang yang sama bisa owner di satu entitas dan editor di entitas lain. Menu yang tampil berganti ikut entitas, bukan ikut akun (lihat alur 7).

**Kosong:** satu entitas saja → pemilih tetap ditampilkan (supaya posisinya tidak berpindah-pindah saat entitas kedua dibuat), berisi satu baris + "Tambah entitas".

**Gagal:**

| Keadaan | Yang ditampilkan |
|---|---|
| Entitas aktif dihapus dari perangkat lain | "Entitas ini sudah tidak tersedia." + otomatis pindah ke entitas pertama yang masih ada |
| Akses dicabut pengelola lain di tengah sesi | "Akses Anda ke Warung Sejahtera sudah dicabut." + pindah ke entitas lain. Bukan layar 403 mentah |
| Mencoba membuka entitas orang lain lewat URL | Halaman "Anda tidak punya akses ke entitas ini." Tidak pernah membocorkan nama entitasnya |

---

## 5. Upgrade paket

PRD §7.2. Satu aturan di atas semuanya: **paket aktif hanya karena webhook terverifikasi**, bukan karena user kembali ke halaman sukses (`CLAUDE.md`).

### 5.1 Sadar batas

Momen ini terjadi di dalam pekerjaan, bukan di halaman harga. Pemilik sedang mengunggah foto kesebelas pada paket Basic.

1. Buka **Galeri**.
   **Dilihat user:** "10 dari 10 foto terpakai" dan, di tempat tombol unggah biasanya berada:

> **Batas foto paket Basic sudah penuh**
> Paket Advance memuat 30 foto, Premium 100 foto.
> [Lihat paket]

   Tombol "Unggah foto" **tidak ditampilkan**. Kontrol yang hanya bisa menjawab penolakan disembunyikan, bukan dikelabukan.

   Angka 10, 30, dan 100 pada teks itu **dibaca dari data paket**, bukan ditulis di kode — admin bisa mengubah batas tanpa deploy (PRD §2.2 aturan 4; invarian batas fitur di `CLAUDE.md`).

**Perbedaan dua pesan, di halaman yang sama:**

| Keadaan | Pesan |
|---|---|
| Galeri masih kosong, paket mencakup | "Belum ada foto. [Unggah foto]" — ini **belum diisi** |
| Galeri penuh, perlu paket lebih tinggi | Blok di atas — ini **tidak tersedia di paket ini** |
| Paket Free, galeri belum ada sama sekali | "Galeri foto tersedia pada paket Basic ke atas. [Lihat paket]" — **tidak** "Belum ada foto" |

Ketiga pesan itu tidak boleh saling menggantikan.

### 5.2 Lihat paket dan bayar

2. Ketuk "Lihat paket" → halaman **Paket & Langganan**.
   **Dilihat user:** kartu "Paket Anda sekarang: Basic · aktif sampai 14 Januari 2027", lalu empat kartu paket berdampingan dengan harga dan daftar fitur, lalu pemilih periode **Bulanan / Tahunan**, lalu riwayat transaksi.
   Fitur yang sudah dimiliki ditandai; yang menjadi tambahan pada paket lebih tinggi ditonjolkan. Satu kartu bertanda "Paling populer".
3. Ketuk **"Pilih Advance"**.
4. **Ringkasan sebelum bayar.** Tidak ada kejutan sesudah pembayaran:

> **Advance — Bulanan**
> Untuk entitas: **Kopi Nusantara**
> Rp50.000 per bulan
> Aktif sampai 8 Januari 2027
> Setelah itu diperpanjang hanya kalau Anda membayar lagi. Tidak ada tagihan otomatis.
> [Lanjut ke pembayaran]  [Batal]

   Nama entitas wajib ada di layar ini. Pemilik empat entitas yang membeli Advance untuk entitas yang salah adalah kegagalan yang mahal dan sulit dibatalkan.

5. Ketuk "Lanjut ke pembayaran" → halaman pembayaran Midtrans (virtual account, QRIS, kartu, e-wallet). Ini di luar antarmuka Flo City.
6. User membayar.
7. Kembali ke Flo City → **halaman status**, bukan halaman sukses.

**Ketukan di dalam Flo City: 5.** Pembayaran di luar aplikasi tidak dihitung. Jangan ditambah.

### 5.3 Halaman status sesudah bayar — titik gesekan nyata

Ini bagian alur yang paling mudah salah. Pembayaran yang sah bisa butuh beberapa detik sampai beberapa menit sampai notifikasi gateway masuk, dan halaman ini **tidak boleh** menyatakan berhasil sebelum itu.

| Status sebenarnya | Yang ditampilkan |
|---|---|
| Sudah dikonfirmasi | "Pembayaran diterima. Paket **Advance** aktif sampai 8 Januari 2027." + [Lihat bukti transaksi] + [Kembali ke galeri] |
| Belum dikonfirmasi | "**Kami sedang menunggu konfirmasi pembayaran.** Biasanya kurang dari satu menit. Halaman ini akan berubah sendiri." + nomor invoice. **Tidak ada** kata "berhasil" |
| Virtual account, belum dibayar | "Selesaikan pembayaran sebelum 9 Desember 2026, 14:30." + nomor VA + [Salin nomor] + [Cara membayar] |
| Gagal / kedaluwarsa | "Pembayaran tidak selesai dan tidak ada biaya yang terpotong. Paket Anda masih Basic. [Coba lagi]" |
| User menutup browser di tengah | Status terbaru selalu ada di **Paket & Langganan → Riwayat transaksi**, dengan tombol "Lanjutkan pembayaran" pada invoice yang masih pending |

Kalimat "tidak ada biaya yang terpotong" wajib ada pada status gagal. Itu pertanyaan pertama setiap orang, dan tanpa jawaban eksplisit ia akan menghubungi dukungan.

**Gagal lain:**

| Keadaan | Pesan |
|---|---|
| Gateway tidak bisa dihubungi | "Pembayaran sedang tidak bisa dimulai. Coba lagi sebentar." Invoice **tidak** dibuat dua kali |
| Uang sudah terpotong tapi paket belum aktif setelah beberapa menit | "Pembayaran Anda tercatat dan sedang diperiksa. Nomor invoice: INV-2026-00128. Hubungi kami dengan nomor ini kalau belum berubah dalam 1x24 jam." Jangan pernah menyarankan membayar ulang |
| Pengelola non-owner membuka halaman paket | Halaman tetap bisa dilihat, tombol pembelian **tidak ditampilkan**: "Hanya pemilik yang dapat mengubah paket." |

### 5.4 Sesudah paket aktif

8. Kembali ke Galeri → blok batas sudah berganti menjadi "10 dari 30 foto terpakai" dan tombol "Unggah foto" **muncul kembali**.

Halaman galeri tidak menghitung sendiri berapa foto yang boleh — ia membaca batas yang diterbitkan API (invarian "klien tidak menyusun ulang aturan server", `CLAUDE.md`).

---

## 6. Langganan berakhir

PRD §7.4. Dua janji yang tidak boleh dilanggar: **diberi tahu sebelum**, dan **data tetap ada**.

### 6.1 Sebelum berakhir

1. **14 hari sebelum:** email + notifikasi di dashboard. "Paket Advance untuk Kopi Nusantara berakhir 8 Januari 2027. [Perpanjang]"
2. **3 hari sebelum:** notifikasi kedua, nadanya lebih tegas dan **menyebutkan apa yang akan berubah**:

> **Paket Advance berakhir dalam 3 hari**
> Setelah 8 Januari 2027, Kopi Nusantara kembali ke paket Free. Yang berubah:
> - 24 foto galeri Anda tidak lagi tampil di profil publik
> - Tombol WhatsApp tidak lagi tampil
> - Katalog produk tidak lagi tampil
> **Semua data Anda tetap tersimpan** dan kembali tampil kalau Anda berlangganan lagi.
> [Perpanjang sekarang]

   Angka 24 dihitung dari data nyata entitas itu, bukan kalimat umum. Daftar yang berubah juga dihitung dari selisih fitur paket sekarang dengan paket Free **di data**, bukan daftar yang ditulis di kode — admin dapat mengubah isi paket tanpa deploy (`CLAUDE.md`). Pemilik berhak tahu persis apa yang hilang dari pandangan, sebelum kejadian.
3. Spanduk di dashboard entitas itu, dari 14 hari sebelum sampai hari berakhir.

### 6.2 Saat berakhir tanpa perpanjangan

4. Scheduler menurunkan entitas ke Free (PRD §7.4; `CLAUDE.md` — scheduler, bukan pemeriksaan saat request).
5. Email + notifikasi: "Kopi Nusantara sekarang di paket Free. Profil Anda tetap online dan tetap bisa ditemukan orang." Kalimat kedua penting — kekhawatiran pertama orang adalah profilnya hilang.
6. Dashboard:
   **Dilihat user:** badge paket berubah "Free". Halaman Galeri menampilkan:

> **24 foto disembunyikan**
> Galeri foto tidak tersedia pada paket Free. Semua foto Anda masih tersimpan dan akan tampil kembali kalau Anda berlangganan lagi.
> [Lihat paket]

   Foto yang disembunyikan **tetap terlihat di dashboard**, ditandai redup dengan label "Tidak tampil di paket Free". Logo tetap tampil — ia bagian paket Free (PRD §2.1 A), bukan bagian galeri.

   Kalau paket tujuan punya kuota galeri yang lebih kecil tapi bukan nol (misalnya Advance 30 → Basic 10), pemilik memilih **foto mana** yang masuk kuota — bukan sistem yang memilih diam-diam. Tanpa ini, downgrade terasa seperti kehilangan.
7. Profil publik: foto di luar kuota, tombol WhatsApp, dan katalog tidak dirender. **Tidak ada** pesan "fitur ini tidak tersedia" di halaman publik — pengunjung tidak perlu tahu paket pemiliknya.

**Yang tidak boleh terjadi:** tidak ada `DELETE` yang dijalankan sebagai akibat downgrade (invarian "downgrade menyembunyikan, tidak menghapus", `CLAUDE.md`). Profil tidak di-unpublish. Status verifikasi tidak dicabut — Verified datang dari keputusan petugas atas dokumen, tidak pernah dari paket (PRD §8.4).

### 6.3 Downgrade atas permintaan sendiri

Kalau pemilik memilih turun paket sebelum masa aktifnya habis, **dialog konfirmasi berisi daftar konsekuensi yang sama persis** dengan §6.1 langkah 2, dan tombolnya berbunyi "Turunkan ke Free", bukan "Lanjutkan". Nama tombol harus menyebut akibatnya.

**Gagal / kosong:**

| Keadaan | Yang ditampilkan |
|---|---|
| Email notifikasi tidak terkirim | Notifikasi di dashboard tetap ada. Dua jalur, karena email bisa gagal diam-diam |
| Scheduler mati dan langganan tidak turun | Terlihat sebagai langganan berbayar yang abadi. Ini **tidak terlihat di antarmuka** — karena itu monitoring scheduler wajib hidup di production (`CLAUDE.md`, Deployment) |
| Entitas yang sudah lama di Free | Tidak ada spanduk apa pun. Free bukan keadaan cacat yang perlu diingatkan terus-menerus (PRD §19 poin 2) |

---

## 7. Mengundang pengelola

PRD §3.2, §19 poin 7. **Catatan penting:** PRD §2.1 mencantumkan "Beberapa admin pengelola" sebagai fitur paket **Premium**. Jadi alur ini digerbang **dua sumbu sekaligus** — paket (apakah entitas boleh punya pengelola tambahan) dan role (apakah orang ini boleh mengundang). Ketegangan antara gerbang Premium itu dan prinsip PRD §19 poin 7 dicatat di §9 sebagai hal yang perlu diputuskan PO.

### 7.1 Owner mengundang

1. Buka **Pengaturan → Pengelola** pada entitas aktif.
   **Dilihat user:** daftar pengelola — tiap baris nama, email, role ("Owner", "Admin", "Editor", "Operator"), status ("Aktif" / "Undangan belum diterima"). Tombol **"Undang pengelola"**.
   **Kosong:** "Hanya Anda yang mengelola Kopi Nusantara. Undang orang lain untuk membantu mengurus profil ini. [Undang pengelola]"
   **Kalau paket tidak mencakup:** tombol **tidak ditampilkan**. Diganti: "Mengundang pengelola tambahan tersedia pada paket Premium. [Lihat paket]" — ini pesan **tidak tersedia di paket**, bukan pesan kosong.
2. Ketuk "Undang pengelola".
3. **Dilihat user:** field Email, lalu pemilih role berupa kartu — bukan dropdown — karena pilihan role adalah keputusan yang perlu dipahami, bukan dipilih cepat:

| Role | Teks yang ditampilkan |
|---|---|
| Admin | "Mengelola profil dan mengundang pengelola lain." |
| Editor | "Mengubah isi profil dan foto. **Tidak dapat mempublikasikan atau menyembunyikan profil.**" |
| Operator | "Melihat pesan masuk dari formulir dan statistik kunjungan." |

   Role Owner tidak ada di daftar ini — kepemilikan dipindahkan lewat alur terpisah, bukan diberikan sebagai undangan.
4. Ketuk **"Kirim undangan"**.
5. Baris baru muncul: "ani@email.com · Editor · Undangan belum diterima" + tautan "Kirim ulang" dan "Batalkan undangan".

**Ketukan: 4.**

### 7.2 Yang diundang menerima

6. Ani membuka email: "Budi mengundang Anda mengelola **Kopi Nusantara** di Flo City sebagai Editor." + tombol "Terima undangan".
7. Kalau Ani belum punya akun → ia mendaftar, dan undangan **otomatis tertempel** sesudah pendaftaran. Undangan tidak hilang karena ia harus daftar dulu.
8. Masuk dashboard. Kopi Nusantara sudah ada di pemilih entitas.

### 7.3 Apa yang berbeda di mata Editor

Yang tidak boleh dilakukan Editor **tidak ditampilkan**, bukan ditampilkan kelabu.

| Bagian | Owner | Editor |
|---|---|---|
| Profil, Galeri, Katalog, Artikel, Formulir (buat/ubah) | ada | ada |
| Tombol **"Publikasikan" / "Sembunyikan"** | ada | **tidak ada.** Diganti baris status: "Dipublikasikan" |
| Menu **Paket & Langganan** | ada | **tidak ada di navigasi** |
| Menu **Pengelola** | ada | **tidak ada di navigasi** |
| **Pesan masuk formulir** | ada | **tidak ada** — isinya data pribadi warga (PRD §11.4) |
| Statistik | ada | ada |
| QR Code | ada | lihat §9 — keputusan terbuka |
| Hapus entitas | ada | **tidak ada** |

**Satu kalimat wajib ada di dashboard Editor**, di bawah pemilih entitas: "Anda Editor di Kopi Nusantara." Tanpa itu, Editor yang mencari tombol Publikasikan akan mengira aplikasinya rusak.

**Gagal:**

| Keadaan | Pesan |
|---|---|
| Email yang diundang sudah jadi pengelola | "ani@email.com sudah mengelola entitas ini sebagai Editor. [Ubah role]" |
| Undangan kedaluwarsa | "Undangan ini sudah kedaluwarsa. Minta pemilik mengirim undangan baru." |
| Editor membuka URL halaman paket langsung | "Hanya pemilik yang dapat mengubah paket." + tombol kembali. Bukan 403 mentah |
| Owner mencabut akses saat Editor sedang bekerja | Simpanan berikutnya ditolak: "Akses Anda ke entitas ini sudah dicabut." Lihat alur 4 |
| Owner mencoba mengeluarkan dirinya sendiri | "Pemilik tidak dapat mengeluarkan dirinya sendiri. Pindahkan kepemilikan dulu." |

---

## 8. Admin memverifikasi entitas

PRD §8.4. Satu aturan di atas semuanya: **Verified tidak pernah datang dari paket** (`CLAUDE.md`, PRD §8.4). Membeli Premium tidak memverifikasi apa pun.

### 8.1 Pemilik mengajukan

1. Di dashboard entitas, pemilik melihat kartu:

> **Belum terverifikasi**
> Entitas terverifikasi mendapat badge di profil dan di hasil pencarian.
> [Ajukan verifikasi]

2. Ketuk "Ajukan verifikasi" → form: jenis entitas, nomor izin/NIB/SK bila ada, dan **unggah dokumen pendukung**. Satu baris penjelasan: "Dokumen hanya dilihat tim verifikasi Flo City dan tidak ditampilkan di profil publik."
3. Ketuk "Kirim pengajuan" → status berubah **"Menunggu verifikasi"**, dengan "Biasanya diperiksa dalam 3 hari kerja."

Sesudah ini, tombol "Ajukan verifikasi" **tidak lagi ditampilkan** — ia diganti status. Pengajuan ganda tidak dibuat mungkin.

### 8.2 Petugas memeriksa

1. Petugas masuk ke **dashboard admin → Verifikasi**.
   **Dilihat user:** antrean pengajuan, terurut paling lama menunggu di atas. Tiap baris: nama entitas, kategori, wilayah, tanggal pengajuan, lama menunggu.
   **Kosong:** "Tidak ada pengajuan yang menunggu." Bukan tabel kosong tanpa penjelasan.
2. Ketuk satu baris → halaman pemeriksaan.
   **Dilihat user:** di kiri, dokumen pendukung dapat dibuka besar; di kanan, data entitas (nama, alamat, nomor, tautan ke profil publik) untuk dibandingkan dengan isi dokumen. Di bawah: field **Catatan** dan dua tombol — **"Setujui"** dan **"Tolak"**.
3. **Setujui** → dialog: "Tandai Kopi Nusantara sebagai Terverifikasi? Badge akan tampil di profil publik dan hasil pencarian." → status **"Terverifikasi"**, pemilik diberi tahu lewat email dan notifikasi.
   **Tolak** → **catatan wajib diisi**, dan isinya dikirim ke pemilik. Penolakan tanpa alasan menghasilkan pengajuan ulang yang identik dan antrean yang tidak pernah habis. Status menjadi **"Ditolak"**, dan tombol "Ajukan verifikasi" kembali muncul di dashboard pemilik beserta catatan petugas.

**Ketukan: 3** (Verifikasi → baris → Setujui/Tolak, plus konfirmasi).

### 8.3 Yang dilihat pemilik di tiap status

| Status | Kartu di dashboard | Profil publik |
|---|---|---|
| Unverified | "Belum terverifikasi. [Ajukan verifikasi]" | tanpa badge |
| Pending | "Menunggu verifikasi. Diajukan 5 Desember 2026." | tanpa badge |
| Verified | "Terverifikasi sejak 8 Desember 2026." | badge "Terverifikasi" |
| Rejected | "Pengajuan ditolak. Catatan: *Nama di dokumen berbeda dengan nama entitas.* [Ajukan ulang]" | tanpa badge |
| Suspended | "Verifikasi dicabut. Catatan: …" + cara menghubungi | tanpa badge |

**Gagal:**

| Keadaan | Pesan |
|---|---|
| Dokumen gagal diunggah | "Dokumen gagal diunggah. Pengajuan Anda belum terkirim. Coba lagi." Status **tidak** berubah ke Pending |
| Dokumen lebih dari 10MB | "Ukuran dokumen maksimal 10MB." |
| Dua petugas membuka pengajuan yang sama | Petugas kedua melihat "Pengajuan ini sudah diputuskan oleh Rina pada 8 Desember 2026, 10:14." Bukan putusan ganda yang diam-diam saling menimpa |
| Petugas menolak tanpa catatan | Inline: "Tulis alasan penolakan. Alasan ini dikirim ke pemilik entitas." |

Setiap putusan verifikasi tercatat di audit log beserta **siapa** yang memutuskan (`CLAUDE.md`, PRD §9.2 aturan 7).

---

## 9. Hal yang perlu diputuskan Product Owner

Diangkat ke sini karena mengubah perilaku produk atau isi paket — bukan keputusan Technical Lead.

| # | Hal | Usul | Kalau ditolak |
|---|---|---|---|
| 1 | Logo & deskripsi **opsional** saat membuat entitas | Setujui — memangkas alur dari 13 ke 6 ketukan | Alur kembali ke PRD §6.2, 13 ketukan, putus di tengah tinggi |
| 2 | Verifikasi email memblokir **publikasi**, bukan pembuatan profil | Setujui — email lambat tidak lagi jadi tembok | Pembuatan entitas terkunci sampai email diklik |
| 3 | Form pembuatan entitas **satu halaman**, bukan wizard lima langkah | Setujui | Wizard; tambah 4 ketukan |
| 4 | **"Beberapa admin pengelola" adalah fitur Premium** (PRD §2.1 D), sementara PRD §19 poin 7 menyatakan satu entitas dapat punya beberapa pengelola sebagai prinsip. Keduanya tidak bisa benar sekaligus pada paket Free | Perlu putusan PO: apakah Free boleh punya **satu** pengelola tambahan, atau pengelola tambahan memang Premium saja | Alur 7 seluruhnya terkunci untuk Free–Advance |
| 5 | Apakah **Editor** boleh mengunduh QR Code | Usul: boleh — QR hanya berisi URL publik, tidak ada rahasia, dan menolaknya memaksa owner jadi perantara untuk urusan cetak stiker | Editor harus meminta ke owner |
| 6 | Sumber wilayah di alur darurat: mengingat pilihan terakhir di perangkat | Setujui — ini yang membuat alur jadi 1 ketukan | Alur darurat selalu 2 ketukan |
| 7 | **Nomor darurat nasional** harus diisi admin sebagai data terverifikasi sebelum rilis Phase 3 | Setujui — tanpa itu, state kosong §2.4 tidak punya nomor cadangan untuk ditampilkan | State kosong hanya berisi teks, tanpa nomor |

---

## 10. Pemetaan permission — penilaian dan rekomendasi

PRD §3.1 memberi **nama role dan satu kalimat tanggung jawab**, tidak memberi tabel permission per role. PRD §8 memberi **daftar kemampuan dashboard admin**, tanpa menyebut role mana yang memilikinya. Selisih itu diisi oleh `api/database/seeders/PermissionSeeder.php`: 23 permission (13 platform, 10 entitas) dan 57 baris `role_permissions`.

Bagian ini menilai pembagian itu dan memisahkan dengan tegas mana yang **menyimpang dari PRD**, mana yang **interpretasi tanpa dasar tabel**, dan mana yang **sudah tepat**. Yang perlu disetujui user ada di tabel terakhir.

### 10.1 Yang sudah tepat dan sebaiknya dipertahankan

1. **Dua sumbu permission dipisahkan lewat kolom `scope` dan `role_scope`.** Permission ber-scope `entity` tidak bisa dilekatkan ke role platform, dan sebaliknya. Ini menegakkan invarian "role platform dan role entitas adalah dua sumbu terpisah" di tingkat data, bukan di tingkat kebiasaan menulis kode.
2. **Editor tidak punya `entity.publish`.** Pemisahan "mengubah isi" dari "memutuskan isi itu tampil ke publik" adalah pemisahan yang benar dan menghasilkan perilaku yang jelas di alur 7.
3. **Editor tidak punya `entity.form_submissions.view`.** Data submission adalah data pribadi warga di bawah UU PDP (PRD §6.8, §11.4). Membatasinya ke Owner, Admin entitas, dan Operator adalah pembatasan yang tepat.
4. **Tidak ada permission yang bernama paket.** Tidak ada `premium.*` di daftar mana pun; gerbang paket tetap sepenuhnya di `plan_features`.
5. **`verification_officer` hanya punya `entities.view` dan `verifications.manage`.** Petugas verifikasi tidak bisa mengubah paket, tidak bisa menyentuh pembayaran, tidak bisa mengubah profil yang sedang ia periksa. Pemisahan tugas yang benar.

### 10.2 Menyimpang dari PRD — perlu diperbaiki

Tiga temuan. Semuanya bisa diperbaiki di seeder tanpa mengubah skema.

**A. `public_services.manage` menggabungkan mengubah dan mempublikasikan — melanggar PRD §5.6.**

PRD §5.6 menyatakan tegas: *"Informasi layanan darurat wajib melalui proses verifikasi sebelum dipublikasikan."* `docs/erd.md` §7 menerjemahkannya menjadi "`source` dan `last_verified_at` wajib terisi sebelum `is_published` boleh `true`".

Tapi seeder memberi satu permission tunggal `public_services.manage` kepada `admin` **dan** `content_operator`, dan permission itu mencakup penerbitan. Artinya seorang Content Operator dapat menerbitkan nomor ambulans tanpa melewati pihak mana pun. Permission tunggal itu membuat kewajiban PRD §5.6 tidak punya tempat untuk ditegakkan.

**Rekomendasi:** pecah menjadi dua.

| Permission | Diberikan ke |
|---|---|
| `public_services.manage` — menambah, mengubah, menonaktifkan layanan (tetap draf) | `super_admin`, `admin`, `content_operator` |
| `public_services.publish` — menerbitkan layanan, dan hanya mungkin bila `source` dan `last_verified_at` terisi | `super_admin`, `verification_officer` |

Ini menambah 1 permission (jadi 24) dan 2 relasi.

**B. `users.manage` mencakup pemberian role platform — `admin` dapat menaikkan dirinya menjadi `super_admin`.**

`users.manage` dideskripsikan sebagai "Mengubah status akun **dan role internal** pengguna", dan `admin` memilikinya. Konsekuensinya: perbedaan antara Admin dan Super Admin yang dibangun hati-hati di seeder (Admin sengaja tidak diberi `plans.manage` dan `verifications.manage`) dapat dilewati Admin sendiri dalam dua klik. Pembatasan yang bisa dicabut oleh yang dibatasi bukan pembatasan.

PRD §3.1 menyatakan Super Admin punya "akses penuh seluruh sistem" sementara Admin punya "pengelolaan operasional platform" — hierarki itu nyata di PRD, dan seeder membuatnya dapat dirobohkan.

**Rekomendasi:** pecah menjadi dua.

| Permission | Diberikan ke |
|---|---|
| `users.manage` — mengubah status akun (aktif/suspend/nonaktif) | `super_admin`, `admin` |
| `users.platform_role.manage` — memberikan atau mencabut role platform | `super_admin` saja |

Ini menambah 1 permission (jadi 25) dan 1 relasi.

**C. `payments.manage` (refund) diberikan ke `admin`.**

Refund mengeluarkan uang. PRD §8.6 menuliskan "memproses refund **melalui prosedur yang sesuai**" tanpa merinci prosedurnya, dan `docs/erd.md` §14 poin 7 sudah mencatat alur refund sebagai gap yang terbuka. Memberikan kemampuan mengeluarkan uang kepada role yang prosedurnya belum ada adalah mendahului keputusan yang belum diambil.

**Rekomendasi:** `payments.manage` ke `super_admin` saja sampai prosedur refund ditetapkan. `payments.view` tetap pada `admin` — melihat dan menelusuri transaksi adalah pekerjaan operasional harian, dan tidak ada risikonya.

### 10.3 Interpretasi tanpa dasar tabel PRD — perlu disetujui, bukan diperbaiki

Yang berikut **tidak melanggar** apa pun di PRD. Ia mengisi ruang yang PRD biarkan kosong. Ditulis di sini supaya user tahu apa yang ia setujui, bukan supaya diubah.

| # | Keputusan di seeder | Dasarnya | Konsekuensi kalau salah |
|---|---|---|---|
| 1 | `admin` platform **tidak** mendapat `verifications.manage` | Pemisahan tugas: verifikasi milik Verification Officer | **Ini yang paling mungkin menggigit.** PRD §8.3 mencantumkan "Mengelola verifikasi" di bawah Entity Management, yang secara wajar adalah pekerjaan Admin. Kalau tim verifikasi kecil atau satu orang, antrean berhenti saat petugas cuti dan tidak ada yang bisa menggantikan. **Usul: beri `verifications.manage` ke `admin`** |
| 2 | `admin` platform **tidak** mendapat `plans.manage` | Harga dan isi paket adalah keputusan bisnis | Perubahan harga butuh Super Admin. Ini pembatasan yang tepat, tapi pastikan ada lebih dari satu Super Admin |
| 3 | `content_operator` **tidak** mendapat `entities.manage` | Ia mengelola kategori dan layanan publik, bukan memutus profil orang | PRD §3.1 menyebut Content Operator "mengelola direktori dan informasi publik", dan direktori berisi entitas. Ia dapat melihat entitas bermasalah tapi tidak dapat menurunkannya, juga tidak punya `reports.review`. Kalau peran ini dimaksudkan sebagai penjaga kualitas direktori, ia kurang satu permission |
| 4 | `content_operator` **tidak** mendapat `reports.review` | Lihat di atas | Laporan menumpuk di Admin saja |
| 5 | Entity `admin` mendapat `entity.members.manage` | PRD §3.2: "Mengelola profil **dan anggota** sesuai izin" | Sesuai PRD. Tapi lihat §10.4 — ada satu pagar yang wajib ditambahkan |
| 6 | `editor` mendapat `entity.forms.manage` tanpa `entity.form_submissions.view` | PDP | Editor dapat membuat formulir yang mengumpulkan data pribadi yang ia sendiri tidak boleh baca. Aneh didengar, tapi benar: membuat wadah ≠ membaca isinya |
| 7 | `editor` **tidak** mendapat `entity.qrcode.view` | — | Tidak ada dasarnya di PRD maupun risiko keamanannya. Lihat §9 poin 5 |
| 8 | `operator` hanya mendapat `entity.form_submissions.view` + `entity.analytics.view` | PRD §3.2 Operator: "Mengelola bagian tertentu sesuai izin" | Lihat §10.4 poin berikutnya — frasa "sesuai izin" di PRD tidak terwakili oleh role template tetap |

### 10.4 Dua celah struktural yang permission-nya tidak bisa tutup sendiri

**A. PRD §3.2 mengatakan "sesuai izin", skema menyediakan role tetap.**

PRD §3.2 menuliskan hak akses Entity Admin sebagai "Mengelola profil dan anggota **sesuai izin**" dan Operator sebagai "Mengelola bagian tertentu **sesuai izin**". Frasa itu mengisyaratkan izin yang dapat disetel **per anggota**, bukan empat paket izin tetap. Sementara itu `entity_members` (ERD §2) hanya punya `entity_role_id` — tidak ada tempat untuk izin tambahan atau pengecualian per orang.

Ini bukan kesalahan seeder. Ini pertanyaan untuk PO: apakah pemilik entitas perlu bisa menyalakan dan mematikan izin per pengelola (misalnya "Operator ini boleh membalas formulir tapi tidak boleh melihat statistik"), atau empat role tetap sudah cukup?

- **Kalau cukup:** tidak ada perubahan. Catat frasa "sesuai izin" di PRD sebagai sudah terpenuhi oleh empat role.
- **Kalau tidak cukup:** dibutuhkan tabel `entity_member_permissions` (penambahan/pengecualian per anggota). Itu perubahan skema, dan **jauh lebih murah diputuskan sekarang daripada sesudah ada data nyata.**

Rekomendasi: **empat role tetap untuk MVP**, pertanyaan ini dicatat sebagai gap terbuka di `docs/erd.md` §14. Penambahan izin per anggota bisa dilakukan belakangan tanpa migrasi data yang merusak, karena ia hanya menambah tabel.

**B. Entity `admin` punya `entity.members.manage` — tidak ada yang melindungi Owner.**

Entity Admin dapat mengelola anggota. Tanpa pagar eksplisit, ia dapat mengeluarkan Owner atau menurunkan rolenya, dan entitas kehilangan pemiliknya. Permission tidak bisa menyatakan hal ini — ia harus ditegakkan di policy.

**Rekomendasi (aturan untuk `EntityMemberPolicy`, bukan permission baru):**
1. Baris dengan role `owner` tidak dapat diubah atau dihapus oleh siapa pun yang bukan owner itu sendiri.
2. Setiap entitas wajib punya minimal satu owner setiap saat.
3. Entity Admin tidak dapat memberikan role `admin` kepada orang lain — hanya Owner yang bisa membuat Admin. Tanpa ini, satu Admin dapat memperbanyak dirinya.
4. Pemindahan kepemilikan adalah alur tersendiri dengan konfirmasi, bukan hasil samping dari mengubah role di daftar anggota.

### 10.5 Ringkasan perubahan yang diusulkan

Kalau seluruhnya disetujui: **23 → 25 permission**, **57 → 61 relasi**.

| # | Perubahan | Jenis | Perlu persetujuan |
|---|---|---|---|
| 1 | Pecah `public_services.publish` dari `public_services.manage`; berikan ke `super_admin` + `verification_officer` | **Menyimpang dari PRD §5.6** | Ya — mengubah siapa yang boleh menerbitkan nomor darurat |
| 2 | Pecah `users.platform_role.manage` dari `users.manage`; `super_admin` saja | **Celah eskalasi hak akses** | Ya |
| 3 | `payments.manage` (refund) → `super_admin` saja | **Mendahului prosedur yang belum ada** (PRD §8.6) | Ya |
| 4 | Beri `verifications.manage` ke `admin` platform | Interpretasi — menutup risiko antrean mandek | Ya |
| 5 | Pertimbangkan `entities.manage` + `reports.review` untuk `content_operator` | Interpretasi — tergantung peran sebenarnya | Ya |
| 6 | Beri `entity.qrcode.view` ke `editor` | Interpretasi, risiko nol | Ya, ringan |
| 7 | Pagar Owner di `EntityMemberPolicy` (empat aturan di §10.4 B) | **Wajib**, bukan pilihan | Tidak — ini pencegahan kehilangan kendali entitas |
| 8 | Izin per anggota (`entity_member_permissions`) | Ditunda; dicatat sebagai gap terbuka | Ya, kalau PO menginginkannya di MVP |

**Yang paling mendesak dari daftar ini adalah nomor 1 dan 7.** Nomor 1 karena ia satu-satunya yang benar-benar bertentangan dengan pasal PRD, dan akibatnya menyentuh nomor telepon darurat. Nomor 7 karena ia tidak bisa diperbaiki lewat seeder sesudah ada entitas yang kehilangan ownernya.

---

## 11. Gap yang dinyatakan terbuka

Ditulis supaya tidak terlihat seperti kelupaan.

1. **Lupa password dan reset password** (PRD §6.1) belum ditulis sebagai alur sendiri di dokumen ini. Bentuknya standar, tetapi pesan gagalnya belum ditetapkan.
2. **Memindahkan kepemilikan entitas** disebut di alur 7 dan §10.4 B, alurnya belum ditulis.
3. **Menghapus entitas** belum ditulis. Pertanyaan terbuka: apakah penghapusan menghilangkan QR Code yang sudah dicetak — dan apa yang dilihat orang yang memindainya.
4. **Melaporkan entitas** (PRD §8.3 "Memeriksa laporan") belum punya alur dari sisi pelapor anonim.
5. **Alur refund** dari sisi user belum ada, mengikuti gap `docs/erd.md` §14 poin 7.
6. **Event Directory** (PRD §5.7) hanya disebut di beranda. Alurnya menunggu Phase 5.
7. **Pemilihan foto mana yang masuk kuota sesudah downgrade** (§6.2 langkah 6) adalah perilaku yang diusulkan dokumen ini, belum ada di PRD. Perlu konfirmasi PO kalau dianggap menambah lingkup Phase 2.
8. **Provider peta** belum diputuskan (PRD §18 poin 8). Tombol "Arah" di alur 1 dan 2 untuk sementara membuka aplikasi peta bawaan perangkat, bukan peta tertanam.
