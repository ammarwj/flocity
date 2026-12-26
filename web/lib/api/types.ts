/**
 * Tipe TypeScript cerminan docs/api-contract.md. Ditulis manual di `web`,
 * BUKAN diturunkan dari kode PHP di `api/` — monorepo ini satu repo, dua
 * aplikasi yang hanya berkontrak lewat HTTP (CLAUDE.md "Tata letak
 * monorepo"). Kalau bentuk response API berubah, file ini diubah terpisah,
 * tidak lewat import lintas aplikasi.
 */

export type ApiPaginationMeta = {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
};

export type ApiCollection<T> = {
  data: T[];
  meta: ApiPaginationMeta;
};

export type ApiResource<T> = {
  data: T;
};

/**
 * `tint` NULLABLE — `categories.tint` nullable di migration, dan
 * `StoreCategoryRequest`/`UpdateCategoryRequest` mengizinkan admin
 * mengosongkannya. Type ini sebelumnya `string` dan membuat
 * `textColorForTint(category.tint)` melempar saat prerender beranda
 * ("Cannot read properties of null"), yaitu `bun run build` GAGAL
 * total karena satu baris data — bukan error tipe, jadi `tsc` hijau.
 * Pemakainya WAJIB memakai `tintOrDefault()` (lib/tint-contrast.ts),
 * bukan nilai ini apa adanya.
 */
export type CategorySummary = {
  slug: string;
  name: string;
  tint: string | null;
};

/** GET /api/categories — pohon kategori aktif (docs/api-contract.md §6). */
export type Category = CategorySummary & {
  /** Nama ikon lucide kebab-case, diatur admin. Dipetakan `lib/icons.ts`. */
  icon: string | null;
  sort_order: number;
  children: Category[];
};

export type Province = {
  code: string;
  name: string;
};

export type Regency = {
  code: string;
  name: string;
};

export type District = {
  code: string;
  name: string;
};

export type Village = {
  code: string;
  name: string;
};

/** "unverified" / "pending" / "verified" / "rejected" — docs/api-contract.md §4. */
export type VerificationStatus = "unverified" | "pending" | "verified" | "rejected";

/** Baris GET /api/directory. */
export type DirectoryEntity = {
  id: string;
  name: string;
  slug: string;
  category: CategorySummary;
  /** Kategori tambahan yang dicakup paket. Opsional: API lama belum mengirimnya. */
  extra_categories?: { slug: string; name: string }[];
  short_description: string | null;
  is_published: boolean;
  verification_status: VerificationStatus;
  /** Opsional dan boleh `null`, sama dengan di `PublicEntity`. */
  logo?: PublicImage | null;
  cover?: PublicImage | null;
  pages?: PageLink[];
  published_at: string;
};

/** GET /api/directory/featured. Labelnya wajib tampil di kartunya. */
/** Baris `GET /api/directory/areas`: jumlah entitas terbit per kategori dan kota. */
export type DirectoryArea = {
  /** Slug; `null` = semua kategori. */
  category: string | null;
  /** `null` = seluruh Indonesia. */
  regency: { code: string; slug: string; name: string; province: { code: string; name: string } } | null;
  total: number;
};

export type SponsoredEntity = DirectoryEntity & { sponsor_label: string };

export type EntityLink = {
  type: string;
  value: string;
  label: string | null;
};

export type EntityLocationPublic = {
  address: string | null;
  /** Tautan Google Maps dari pemilik. Opsional: API lama belum mengirimnya. */
  maps_url?: string | null;
  province: string | null;
  regency: string | null;
  district: string | null;
  village: string | null;
};

/** Bentuk katalog dan daftar artikel di profil publik, dipilih pengelola. */
export type ProfileLayout = "list" | "grid";

/** GET /api/entities/{slug}/public — 404 kalau belum terpublikasi. */
/** `ends_on` tanggal saja ("2026-12-31"), dan hari itu masih berlaku. */
export type PublicPromo = { title: string; url: string | null; image: PublicImage | null; ends_on: string };

/** Banner promo di dashboard; `phase` dijawab server. */
export type EntityPromo = PublicPromo & { starts_on: string; phase: "scheduled" | "running" | "ended" };

/** Sub halaman profil. `body` teks biasa: baris kosong memisahkan paragraf. */
export type PageLink = { slug: string; title: string };
export type EntityPage = PageLink & {
  id: string;
  body: string;
  image: PublicImage | null;
  updated_at: string;
};

/** Banner sponsor milik entitas. `state` dan kedua angkanya dijawab server. */
export type EntityBanner = {
  id: string;
  label: string;
  title: string;
  placement: "home" | "directory" | "profile";
  state:
    | "live"
    | "scheduled"
    | "review"
    | "rejected"
    | "paused"
    | "ended"
    | "unpublished"
    | "blocked"
    | "over_plan";
  review_note: string | null;
  starts_on: string;
  ends_on: string;
  image: PublicImage | null;
  impressions: number;
  clicks: number;
};

export type CustomCta = { label: string; url: string };

export type PublicEntity = {
  id: string;
  name: string;
  slug: string;
  category: CategorySummary;
  /** Kategori tambahan yang dicakup paket. Opsional: API lama belum mengirimnya. */
  extra_categories?: { slug: string; name: string }[];
  short_description: string | null;
  is_published: boolean;
  verification_status: VerificationStatus;
  location: EntityLocationPublic | null;
  links: EntityLink[];
  /**
   * Phase 4 Tahap 2 (docs/phase4-progress.md) — field BARU, sudah dipotong
   * batas paket SERVER-SIDE lewat `PlanVisibleSlice` (`catalog_max_items`).
   * Array kosong berarti "belum ada item" ATAU "paket tidak mencakup
   * katalog" — API tidak membedakan keduanya untuk pemanggil publik, jadi
   * `components/entity/catalog-list.tsx` tidak merender section apa pun
   * kalau array ini kosong (bukan heading tanpa isi).
   */
  catalog: PublicCatalogItem[];
  /** Opsional: API lama belum mengirimnya, dan itu berarti `list`. */
  catalog_layout?: ProfileLayout;
  article_layout?: ProfileLayout;
  /**
   * Phase 4 Tahap 5 — IDENTITAS formulir saja (id, slug, nama, deskripsi),
   * sudah dipotong batas paket server-side. Susunan field dibaca lewat
   * `getPublicForm()`; hitungan kiriman TIDAK pernah ada di sini. Array
   * kosong = tidak ada formulir yang boleh tampil — section tidak dirender.
   */
  forms?: PublicFormSummary[];
  /**
   * Field BARU 2026-12-20 — opsional supaya web tetap aman dibaca API yang
   * belum men-deploy-nya. `gallery` sudah dipotong batas paket server-side.
   * `cover` sudah `null` kalau paket tidak mencakup `custom_cover` walau
   * barisnya tersimpan — klien tidak menghitung ulang aturan itu.
   */
  gallery?: PublicGalleryItem[];
  logo?: PublicImage | null;
  cover?: PublicImage | null;
  /** Jam buka; `null` kalau belum diisi. */
  opening_hours?: PublicOpeningHours | null;
  /** HTML yang sudah disanitasi server; `null` juga kalau paket tidak mencakupnya. */
  full_description?: string | null;
  /** Tombol khusus; `null` juga kalau paket tidak mencakupnya. */
  cta?: CustomCta | null;
  /** Menu sub halaman; kosong juga kalau paket tidak mencakupnya. */
  pages?: PageLink[];
  /** Banner promo; `null` di luar tanggalnya atau kalau paket tidak mencakupnya. */
  promo?: PublicPromo | null;
  published_at: string;
};

/** Dihitung API menurut zona waktu entitas; jangan dihitung ulang di web. */
export type OpeningStatus =
  | { is_open: true; closes_at: string | null }
  | { is_open: false; opens_at: string; opens_in_days: number; opens_on: Weekday };

export type PublicOpeningHours = {
  hours: OperatingHours;
  timezone_label: string | null;
  /** `null` kalau provinsi entitas belum diisi. */
  status: OpeningStatus | null;
};

export type PublicImage = {
  url: string;
  width: number | null;
  height: number | null;
};

export type PublicGalleryItem = {
  id: string | null;
  caption: string | null;
  url: string | null;
  width?: number | null;
  height?: number | null;
};

/** POST /api/auth/{register,login} — api/app/Http/Resources/AuthUserResource.php. */
export type AuthUser = {
  id: string;
  name: string;
  email: string;
  email_verified: boolean;
  status: string;
  is_platform_staff: boolean;
  /** Akun hasil undangan yang masih memakai kata sandi awal: wajib ke /sandi-baru. */
  must_change_password: boolean;
};

/**
 * GET /api/auth/me `impersonator`: super admin di balik sesi "masuk sebagai",
 * null untuk sesi biasa. Divalidasi API di setiap request.
 */
export type Impersonator = {
  name: string;
  email: string;
};

export type AuthTokenResponse = {
  user: AuthUser;
  access_token: string;
  token_type: "bearer";
  expires_in: number;
};

/**
 * GET/POST /api/entities, GET/PUT /api/entities/{ulid} — cerminan
 * `api/app/Http/Resources/EntityResource.php`. Flag `can_*` dan
 * `gallery_*` adalah turunan server (CLAUDE.md "klien tidak menyusun
 * ulang aturan server") — dipakai untuk gating UI, tidak dihitung ulang.
 *
 * `plan`, `subscription_active`, `subscription_ends_at` ditambahkan
 * Phase 2 Tahap 2 (2026-12-09) — field BARU, bukan breaking change
 * (docs/api-contract.md §4). `gallery_limit` sekarang dari
 * `FeatureResolver`/`plan_features`, bukan nilai Free tetap, tapi
 * tipenya tetap `number`.
 *
 * Jangan tulis `if (plan.slug === 'premium')` di komponen manapun yang
 * memakai tipe ini — `plan.slug` hanya untuk TAMPILAN nama paket,
 * aturan batas selalu lewat flag turunan lain di tipe ini.
 */
export type EntityDashboard = {
  id: string;
  name: string;
  slug: string;
  category: CategorySummary | null;
  short_description: string | null;
  status: "draft" | "published" | "unpublished" | string;
  is_published: boolean;
  published_at: string | null;
  verification_status: VerificationStatus;
  can_edit: boolean;
  can_publish: boolean;
  can_upload_photo: boolean;
  can_manage_members: boolean;
  /**
   * Phase 4 Tahap 4 (B) (keputusan user 2026-12-11) — flag PERMISSION
   * (`entity.catalog.manage`/`entity.articles.manage`), BUKAN batas
   * paket. Dulu `CatalogManager`/`ArticleManager` tampil OPTIMIS lalu
   * menyembunyikan diri REAKTIF begitu 403 polos datang — gap yang
   * `EntityResource` Phase 4 Tahap 2–3 catat eksplisit ("`EntityDashboard`
   * belum punya flag ini"). Sekarang ADA: gate proaktif + reaktif
   * dua-duanya (CLAUDE.md "Gate proaktif + reaktif"), bukan salah satu.
   */
  can_manage_catalog: boolean;
  can_manage_articles: boolean;
  /** Opsional: API lama belum mengirimnya; pemilihnya lalu tidak tampil. */
  catalog_layout?: ProfileLayout;
  article_layout?: ProfileLayout;
  gallery_limit: number;
  gallery_used: number;
  /**
   * Batas TAMPIL (`PlanVisibleSlice`), BUKAN gate "boleh tulis" —
   * `can_manage_catalog`/`can_manage_articles` di atas yang menjawab
   * itu. `0` berarti paket TIDAK mencakup modul ini sama sekali
   * ("tidak tersedia di paket ini"), BEDA dari modul yang tersedia
   * tapi belum diisi siapa pun ("belum diisi") — CLAUDE.md "'Belum
   * diisi' dan 'tidak tersedia di paket ini' adalah dua kalimat
   * berbeda". Dua angka ini TIDAK pernah dipakai untuk menghitung
   * ulang apakah tombol tulis boleh tampil — itu murni
   * `can_manage_catalog`/`can_manage_articles` + limit > used.
   */
  catalog_limit: number;
  catalog_used: number;
  articles_limit: number;
  articles_used: number;
  /**
   * Phase 4 Tahap 5 — TIGA wewenang formulir, tiga flag. `can_delete_form_submissions`
   * adalah hak KEPEMILIKAN (owner), bukan izin yang bisa diberikan —
   * operator yang diberi semua izin formulir tetap `false` di sini.
   * `forms_limit` 0 berarti paket tidak mencakup formulir ("tidak
   * tersedia di paket ini"), BUKAN "belum diisi".
   */
  can_manage_forms: boolean;
  can_view_form_submissions: boolean;
  can_delete_form_submissions: boolean;
  /** Paket mencakup formulir kontak sederhana. */
  has_contact_form?: boolean;
  forms_limit: number;
  forms_used: number;
  form_fields_limit: number;
  /**
   * Phase 4 Tahap 6 — sudah menggabungkan izin DAN paket
   * (`basic_analytics` / `advanced_analytics`). `analytics_history_days`
   * 0 = paket tanpa riwayat statistik.
   */
  can_view_analytics: boolean;
  can_view_analytics_breakdown: boolean;
  analytics_history_days: number;
  /**
   * `null` kalau pemanggil BUKAN anggota entitas ini. `EntityPolicy::view()`
   * meloloskan siapa pun yang login untuk entitas `published`, jadi API
   * menahan kolom komersial (paket, tanggal langganan, batas galeri) dari
   * non-anggota — lihat `EntityResource`. Komponen dashboard selalu
   * dipanggil untuk entitas milik sendiri, jadi ini praktis selalu terisi
   * di sana; tetap tangani `null` kalau ulid-nya datang dari luar.
   */
  plan: { slug: string; name: string } | null;
  subscription_active: boolean;
  subscription_ends_at: string | null;
  /**
   * Field BARU 2026-12-20, opsional: hanya dikirim `GET /api/entities/{ulid}`
   * dan hanya untuk ANGGOTA entitas (bukan respons update/publish, bukan
   * akun lain yang membuka entitas published). `gallery` memuat SEMUA foto
   * tersimpan; `is_public` dijawab server (`PlanVisibleSlice`) — klien tidak
   * menghitung sendiri foto mana yang tampil.
   */
  logo?: MediaItem | null;
  cover?: MediaItem | null;
  gallery?: DashboardGalleryItem[];
  can_manage_media?: boolean;
  can_upload_cover?: boolean;
  /** Kategori tambahan tersimpan; `is_public` dijawab server menurut paket. */
  extra_categories?: { slug: string; name: string; is_public: boolean }[];
  /** Jatah kategori tambahan, di luar kategori utama. */
  extra_categories_limit?: number;
  operating_hours?: OperatingHours | null;
  /** WIB, WITA, atau WIT menurut provinsi; `null` kalau lokasinya belum diisi. */
  timezone_label?: string | null;
  /** HTML deskripsi lengkap tersimpan; ada walau paket sedang menyembunyikannya. */
  full_description?: string | null;
  /** Izin DAN paket mencakup deskripsi lengkap. */
  can_set_full_description?: boolean;
  /** Tombol khusus tersimpan; ada walau paket sedang menyembunyikannya. */
  custom_cta?: CustomCta | null;
  /** Izin DAN paket mencakup tombol khusus. */
  can_set_custom_cta?: boolean;
  /** Banner promo tersimpan; ada walau sudah berakhir atau disembunyikan paket. */
  promo?: EntityPromo | null;
  can_set_promo?: boolean;
  /** WhatsApp tim dengan nama entitas terisi; `null` kalau paket tidak mencakup. */
  priority_support_url?: string | null;
  created_at: string;
  updated_at: string;
};

export type DashboardGalleryItem = MediaItem & { is_public?: boolean };

/**
 * GET/PUT /api/entities/{ulid}/location — cerminan
 * `api/app/Http/Resources/EntityLocationResource.php`. Konteks dashboard,
 * jadi `latitude`/`longitude` ikut (selalu null Phase 1 — peta ditunda ke
 * Phase 3, CLAUDE.md "Peta & geolocation").
 */
export type EntityLocationAuthed = {
  address: string | null;
  maps_url?: string | null;
  province: Province | null;
  regency: Regency | null;
  district: District | null;
  village: Village | null;
  latitude: number | null;
  longitude: number | null;
};

export type EntityLinkType =
  | "phone"
  | "whatsapp"
  | "email"
  | "website"
  | "instagram"
  | "facebook"
  | "tiktok"
  | "youtube"
  | "x";

/** GET/PUT /api/entities/{ulid}/links — cerminan `EntityLinkResource.php`. */
export type EntityLinkAuthed = {
  type: EntityLinkType;
  value: string;
  label: string | null;
  sort_order: number;
};

/** GET /api/entities/{ulid}/members — cerminan `EntityMemberResource.php`. */
export type EntityMember = {
  id: string;
  user?: { id: string; name: string; email: string };
  role?: "owner" | "operator" | string;
  is_owner: boolean;
  invited_at: string;
  accepted_at: string | null;
  is_pending: boolean;
  permissions?: { permission: string | null; effect: "grant" | "deny" }[];
};

/** POST /api/entities/{ulid}/media — cerminan `MediaResource.php`. */
export type MediaItem = {
  id: string;
  collection: "logo" | "cover" | "gallery" | string;
  caption: string | null;
  sort_order: number;
  url: string | null;
  mime: string | null;
  width: number | null;
  height: number | null;
  size_bytes: number | null;
  created_at: string | null;
};

// --- Phase 4 Tahap 2: katalog produk & layanan -------------------------

export type CatalogItemType = "product" | "service";
export type CatalogCtaType = "whatsapp" | "call" | "link";

/**
 * `cta` — WHITELIST tiga key, ditegakkan `StoreRequest`/`UpdateRequest`
 * server-side (`cta` adalah JSONB bebas secara skema, bukan secara
 * validasi). Klien tidak menambah key baru di objek ini.
 */
export type CatalogCta = {
  label: string;
  url: string;
  type: CatalogCtaType;
};

/**
 * GET/POST/PUT .../catalog — cerminan `CatalogItemResource.php`
 * (DASHBOARD, butuh token). `image` berbentuk objek `{id, url}` —
 * BEDA dari bentuk publik (`PublicCatalogItem.image`, string langsung)
 * karena `EntityPublicResource` memetakannya berbeda. Dua tipe, jangan
 * ditukar.
 */
export type CatalogItem = {
  id: string;
  type: CatalogItemType;
  name: string;
  description: string | null;
  price: number | null;
  price_note: string | null;
  is_available: boolean;
  cta: CatalogCta | null;
  image: { id: string; url: string } | null;
  sort_order: number;
  updated_at: string;
};

/**
 * Bagian `catalog` di GET /api/entities/{slug}/public — cerminan
 * `EntityPublicResource`. Sudah dipotong batas paket SERVER-SIDE lewat
 * `PlanVisibleSlice` — jangan hitung ulang limit di klien. `price`
 * murni tampilan (PRD §17: nol transaksi) — jangan render tombol
 * beli/keranjang di sekitar tipe ini.
 */
export type PublicCatalogItem = {
  id: string;
  type: CatalogItemType;
  name: string;
  description: string | null;
  price: number | null;
  price_note: string | null;
  is_available: boolean;
  cta: CatalogCta | null;
  image: string | null;
};

// --- Phase 4 Tahap 3: artikel & publikasi ------------------------------

export type ArticleStatus = "draft" | "published";

export type ArticleCover = { id: string; url: string };

/**
 * GET/POST/PUT .../articles — cerminan `EntityArticleResource.php`
 * (DASHBOARD, butuh token). `can_edit`/`can_publish` adalah flag turunan
 * SERVER (CLAUDE.md "klien tidak menyusun ulang aturan server") — tombol
 * "Ubah"/"Hapus" dan "Terbitkan"/"Batalkan terbit" dibaca dari sini per
 * baris, bukan dihitung ulang dari role/permission di klien. Nilainya
 * sama untuk setiap artikel milik entitas yang sama (keduanya pertanyaan
 * "apakah SAYA, di entitas INI, punya izin ini" — bukan sesuatu yang
 * berbeda per artikel), tapi tetap dibaca per baris karena itu bentuk
 * yang API kirim; tidak ada flag setara di level `EntityDashboard` untuk
 * entitas yang belum punya satu artikel pun (lihat `ArticleManager` untuk
 * cara ia menggerbangi tombol "Tulis artikel" tanpa flag itu).
 */
export type Article = {
  id: string;
  title: string;
  slug: string;
  excerpt: string | null;
  body: string;
  cover: ArticleCover | null;
  status: ArticleStatus;
  is_published: boolean;
  published_at: string | null;
  can_edit: boolean;
  can_publish: boolean;
  created_at: string;
  updated_at: string;
};

/**
 * GET /api/entities/{slug}/public/articles — cerminan
 * `EntityArticlePublicResource` bentuk DAFTAR (`includeBody: false`).
 * TIDAK membawa key `body` sama sekali — lihat docblock PHP-nya, daftar
 * artikel yang membawa isi penuh tiap baris adalah payload yang tidak
 * perlu untuk halaman indeks.
 */
export type PublicArticleSummary = {
  id: string;
  slug: string;
  title: string;
  excerpt: string | null;
  cover: ArticleCover | null;
  published_at: string;
};

/**
 * GET /api/entities/{slug}/public/articles/{articleSlug} — bentuk SATU
 * artikel (`includeBody: true`). `body` SUDAH disanitasi server lewat
 * `Purify::config('articles')` saat ditulis (CLAUDE.md "Keamanan") —
 * halaman yang me-render ini me-render HASIL sanitasi itu apa adanya,
 * TIDAK menambah sanitasi klien sebagai pengganti.
 */
export type PublicArticleDetail = PublicArticleSummary & {
  body: string;
};

/**
 * PUT/DELETE .../members/{memberUlid}/permissions — cerminan
 * `EntityMemberController::setPermission()`/`clearPermission()`, yang
 * membalas `{data: {...}}` manual (bukan lewat JsonResource), diverifikasi
 * dari kode PHP langsung.
 */
export type PermissionSetResult = {
  data: { permission: string; effect: "grant" | "deny" };
};

export type PermissionClearResult = {
  data: { permission: string; cleared: true };
};

// --- Phase 2 Tahap 8: paket, checkout, langganan, invoice --------------

/** `features.type` — satu fitur boolean, satu fitur angka, dua kontrol UI berbeda. */
export type PlanFeatureType = "boolean" | "limit";

/** Satu baris `plan_features`, cerminan `PlanPublicResource`/`SubscriptionHistoryResource`. */
export type PublicPlanFeature = {
  key: string;
  name: string;
  type: PlanFeatureType;
  unit: string | null;
  value: number | null;
  enabled: boolean;
};

/**
 * GET /api/plans — **publik**, tanpa token (docs/api-contract.md §6
 * "Publik", cerminan `PlanPublicResource`). Hanya paket `is_active`.
 * `price_yearly` nullable — paket berbayar bulanan bisa belum punya
 * harga tahunan (`StoreCheckoutRequest::after()` menolaknya saat
 * checkout, halaman harga tidak boleh menawarkan tombol untuk itu).
 */
export type PublicPlan = {
  id: string;
  slug: string;
  name: string;
  description: string | null;
  price_monthly: number;
  price_yearly: number | null;
  is_default: boolean;
  sort_order: number;
  features: PublicPlanFeature[];
};

export type BillingPeriod = "monthly" | "yearly";

/** `subscriptions.status` — dipakai untuk TAMPILAN keadaan saja, bukan
 * untuk menghitung ulang akses (itu wewenang `FeatureResolver` di server,
 * `gallery_limit` dkk sudah mencerminkannya). */
export type SubscriptionStatus = "active" | "grace" | "expired" | "cancelled";

/**
 * GET /api/entities/{ulid}/subscription — cerminan `SubscriptionResource`.
 * Field tanggal semuanya `null` kalau entitas belum pernah berlangganan
 * (paket default/Free) — `plan` dan `gallery_limit` TETAP terisi karena
 * paket default bukan "tidak ada paket" (docblock PHP).
 */
export type EntitySubscription = {
  plan: { slug: string; name: string };
  gallery_limit: number;
  started_at: string | null;
  ends_at: string | null;
  status: SubscriptionStatus | null;
  scheduled_plan: { slug: string; name: string } | null;
};

/** GET /api/entities/{ulid}/subscription/history — cerminan `SubscriptionHistoryResource`. */
export type SubscriptionHistoryEntry = {
  id: string;
  from_plan: { slug: string; name: string } | null;
  to_plan: { slug: string; name: string };
  reason: "upgrade" | "downgrade" | "renewal" | "expiration" | "admin" | string;
  changed_by: string | null;
  created_at: string;
};

export type InvoiceStatus = "pending" | "paid" | "failed" | "expired" | "refunded";

/** Cerminan `InvoiceResource` — dirender dari kolom `_snapshot`, bukan join `plans`. */
export type Invoice = {
  id: string;
  number: string;
  plan_name: string;
  billing_period: BillingPeriod;
  /** Yang ditagih dan dibayar (sesudah kredit). */
  amount: number;
  /** Harga normal paket; `null` pada invoice lama tanpa rincian. */
  list_price: number | null;
  /** Kredit sisa paket lama (upgrade prorata); 0 kalau tidak ada. */
  credit_amount: number;
  credit_description: string | null;
  /** Kode diskon yang dipakai (snapshot); `null` tanpa kode. */
  discount_code: string | null;
  /** Potongan kode diskon dari harga normal; 0 tanpa kode. */
  discount_amount: number;
  status: InvoiceStatus;
  period_start: string;
  period_end: string;
  issued_at: string;
  due_at: string;
  paid_at: string | null;
  /** Hanya di detail tagihan; `null` = metode belum dipilih. */
  payment_method?: string | null;
};

/**
 * GET /api/entities/{ulid}/checkout-quotes — harga, kredit upgrade prorata,
 * dan yang harus dibayar per paket x periode. Angka dan flag jadi dari
 * `CheckoutQuoteService`, rumus yang sama dengan yang menagih; web tidak
 * menghitung ulang.
 */
export type CheckoutQuote = {
  plan: { id: string; slug: string; name: string };
  billing_period: BillingPeriod;
  list_price: number;
  credit_amount: number;
  credit_description: string | null;
  /** Potongan kode diskon untuk baris ini; 0 tanpa kode atau kalau tidak berlaku. */
  discount_amount: number;
  /** Kenapa kode tidak berlaku untuk paket/periode ini; `null` kalau berlaku. */
  discount_error: string | null;
  amount_due: number;
  is_upgrade: boolean;
  available: boolean;
  /** `false` = diskon menutup seluruh tagihan, paket aktif tanpa Midtrans. */
  requires_payment: boolean;
};

/** Kode diskon yang lolos pemeriksaan untuk entitas ini (`checkout-quotes?code=`). */
export type AppliedDiscount = {
  code: string;
  type: "percent" | "amount";
  value: number;
};

/** Balasan 201 `POST /api/entities/{ulid}/checkout` (docs/api-contract.md §6). */
export type CheckoutResult =
  | { settled: false; snap_token: string; redirect_url: string; invoice: Invoice }
  /** Kode diskon menutup seluruh tagihan: invoice sudah lunas, tanpa Snap. */
  | { settled: true; snap_token: null; redirect_url: null; invoice: Invoice };

// --- Phase 3 Tahap 4: layanan publik -----------------------------------

/**
 * GET /api/public-services/categories — cerminan `PublicServiceCategoryResource`.
 * `icon` adalah nama ikon kebab-case bebas (mis. "ambulance",
 * "alert-triangle") yang diatur admin (PRD §5.2/§8.7) — DIPETAKAN ke
 * komponen lucide-react secara dinamis lewat `lib/icons.ts`, TIDAK
 * PERNAH dicocokkan ke daftar slug/nama kategori hardcode. `is_emergency`
 * adalah satu-satunya cara halaman darurat mengenali kategori darurat
 * (docs/phase3-progress.md §0.8) — jangan cocokkan `slug` di sini.
 */
export type PublicServiceCategory = {
  slug: string;
  name: string;
  icon: string | null;
  sort_order: number;
  is_emergency: boolean;
};

/** Bentuk `category` yang menumpang di `PublicServiceResource` — tanpa `is_emergency`/`sort_order`. */
export type PublicServiceCategorySummary = Pick<PublicServiceCategory, "slug" | "name" | "icon">;

export type PublicServiceRegionNode = { code: string; name: string } | null;

/** Wilayah berjenjang layanan publik — kode+nama saja, tidak pernah id numerik. */
export type PublicServiceRegion = {
  province: PublicServiceRegionNode;
  regency: PublicServiceRegionNode;
  district: PublicServiceRegionNode;
  village: PublicServiceRegionNode;
};

export type Weekday = "mon" | "tue" | "wed" | "thu" | "fri" | "sat" | "sun";

export type OperatingHoursSlot = { open: string; close: string } | null;

/** Bentuk `operating_hours` jsonb — divalidasi server (docs/phase3-progress.md Tahap 3), bukan di sini. */
export type OperatingHours = Partial<
  Record<Weekday, OperatingHoursSlot>
> & { always_open?: boolean };

/**
 * GET /api/public-services, GET /api/public-services/{slugOrUlid} —
 * cerminan `PublicServiceResource`. PUBLIK, anonim, tanpa gate paket
 * (docs/phase3-progress.md §0.3, §0.7).
 *
 * `source` dan `last_verified_at` WAJIB terisi untuk setiap baris yang
 * API kembalikan di sini — `isEligibleForPublishing()` menegakkannya
 * sebelum `is_published` bisa `true` (§0.1, §0.9). Tanggal tua TETAP
 * ditampilkan apa adanya, tidak pernah disembunyikan (§0.10) — jangan
 * tulis logika yang menyaring berdasarkan umurnya di web.
 *
 * `canonical_slug` nilainya SAMA dengan `slug` — keduanya slug AKTIF
 * model yang ditemukan. Perbandingannya baru berarti kalau dibandingkan
 * dengan slug yang ADA DI URL permintaan (lihat
 * `app/layanan/[slug]/page.tsx`): kalau beda, URL itu slug lama dan web
 * yang memutuskan redirect 308 — API sendiri tidak redirect (§0.11).
 *
 * TIDAK PERNAH ADA di sini: id numerik, `verified_by`, timestamp
 * internal, `is_published`, `latitude`/`longitude`.
 */
export type PublicService = {
  ulid: string;
  slug: string;
  canonical_slug: string;
  name: string;
  category: PublicServiceCategorySummary | null;
  description: string | null;
  phone: string;
  alt_phones: string[] | null;
  website_url: string | null;
  address: string | null;
  region: PublicServiceRegion;
  operating_hours: OperatingHours | null;
  source: string;
  last_verified_at: string;
};

// --- Phase 4 Tahap 5: formulir & kiriman -------------------------------

export type FormFieldType =
  | "name"
  | "email"
  | "phone"
  | "text"
  | "textarea"
  | "radio"
  | "checkbox"
  | "date";

/** Bagian `forms` di profil publik — identitas saja. */
export type PublicFormSummary = {
  id: string;
  slug: string;
  name: string;
  description: string | null;
};

export type PublicFormField = {
  id: string;
  type: FormFieldType;
  label: string;
  help_text: string | null;
  is_required: boolean;
  options: string[] | null;
};

/** GET /api/entities/{slug}/forms/{formSlug} — cerminan `PublicFormResource`. */
export type PublicForm = PublicFormSummary & {
  fields: PublicFormField[];
};

export type EntityFormField = PublicFormField & { sort_order: number };

/**
 * GET/POST/PUT .../forms — cerminan `EntityFormResource` (DASHBOARD).
 * Semua `can_*` dan `is_accepting_submissions` adalah jawaban server;
 * jangan dihitung ulang dari role. `submissions_count` `null` untuk
 * anggota tanpa izin lihat kiriman — bukan nol.
 */
export type EntityForm = {
  id: string;
  slug: string;
  /** `contact` = formulir kontak: isian tetap, di luar jatah formulir. */
  kind?: "custom" | "contact";
  name: string;
  description: string | null;
  success_message: string | null;
  is_active: boolean;
  is_accepting_submissions: boolean;
  fields?: EntityFormField[];
  submissions_count: number | null;
  can_edit: boolean;
  can_view_submissions: boolean;
  can_delete_submissions: boolean;
  /** Hak OWNER (bukan izin): menarik seluruh kiriman jadi berkas CSV. */
  can_export_submissions: boolean;
  created_at: string;
  updated_at: string;
};

/** Baris DAFTAR kiriman — sengaja tanpa isi (data pribadi warga). */
export type FormSubmissionRow = {
  id: string;
  submitted_at: string;
};

export type FormSubmissionAnswer = {
  label: string | null;
  type: FormFieldType | null;
  /** String, atau daftar string untuk `checkbox`. */
  value: string | string[] | null;
};

export type FormSubmissionDetail = FormSubmissionRow & {
  form: { id: string; slug: string; name: string };
  answers: FormSubmissionAnswer[];
  can_delete: boolean;
};

// --- Phase 4 Tahap 6: analitik -----------------------------------------

export type AnalyticsPoint = {
  date: string;
  views: number;
  unique_visitors: number;
} & Partial<Record<AnalyticsBreakdownKey, number>>;

export type AnalyticsBreakdownKey =
  | "whatsapp"
  | "phone"
  | "location"
  | "catalog"
  | "article"
  | "form"
  | "qr_download";

/**
 * GET /api/entities/{ulid}/analytics — cerminan `EntityAnalyticsController`.
 * `breakdown` TIDAK ADA (key-nya tidak dikirim) tanpa `advanced_analytics`;
 * jangan menyimpulkannya dari nol. `definitions` ditampilkan apa adanya.
 */
export type EntityAnalytics = {
  period: {
    from: string;
    to: string;
    days: number;
    history_days: number;
    timezone: string;
  };
  summary: { views: number; unique_visitors_daily_total: number };
  series: AnalyticsPoint[];
  capabilities: { has_breakdown: boolean; history_days: number };
  definitions: { views: string; unique_visitors: string };
  breakdown?: {
    items: Array<{ key: AnalyticsBreakdownKey; label: string; total: number }>;
  };
};

/**
 * GET /api/ads?placement=… — cerminan `PublicAdResource` (Phase 4 Tahap 7).
 *
 * `label` SELALU ada dan dirender apa adanya oleh `SponsoredSlot`; web
 * tidak punya salinan katanya (sumbernya satu: `Advertisement::LABEL` di
 * API). `target.host` hanya host — URL tujuan mentah sengaja tidak
 * dikirim, tautannya `click_url` yang mengalihkan di server.
 */
export type PublicAd = {
  id: string;
  label: string;
  title: string;
  placement: "home" | "directory" | "profile";
  image: { url: string; width: number; height: number } | null;
  target:
    | { type: "entity"; entity: { slug: string; name: string; category_slug: string | null }; host: null }
    | { type: "external"; entity: null; host: string | null };
  click_url: string;
  impression_url: string;
};

// --- FAQ beranda (PRD §8.7) ---------------------------------------------

/**
 * GET /api/faqs — FAQ terbit, sudah terurut dari server. `sort_order` dan
 * `is_published` sengaja tidak ikut (`FaqResource`): klien tidak
 * mengurutkan atau menyaring ulang.
 */
export type Faq = {
  ulid: string;
  question: string;
  answer: string;
};

// --- Tautan footer (media sosial, kontak) -----------------------------

/** Persis `FooterLink::TYPES` dan CHECK `footer_links_type_check` di API. */
export type FooterLinkType =
  | "instagram"
  | "facebook"
  | "tiktok"
  | "youtube"
  | "x"
  | "threads"
  | "whatsapp"
  | "phone"
  | "email"
  | "address"
  | "link";

/** GET /api/footer-links — yang terbit, sudah terurut dari server (`FooterLinkResource`). */
export type FooterLink = {
  ulid: string;
  type: FooterLinkType;
  value: string;
  label: string | null;
};

/**
 * GET /api/site-branding (`SiteBrandingResource`). `null` per aset =
 * masih bawaan kode: wordmark teks "Flocity" dan `public/favicon.ico`.
 * Gambar selalu WebP hasil konversi server, dimensinya ikut supaya ruang
 * dipesan sebelum gambar dimuat.
 */
export type SiteBrandingAsset = { url: string; width: number; height: number };

export type SiteBranding = {
  logo: SiteBrandingAsset | null;
  favicon: SiteBrandingAsset | null;
};

/**
 * Undangan pengelola yang menunggu jawaban pemanggil (`GET /api/invitations`).
 * Sengaja sempit: undangan bukan keanggotaan, jadi isi entitas tidak ikut.
 */
export type PendingInvitation = {
  id: string;
  entity: { id: string; name: string; category: string | null };
  role: string | null;
  invited_by: string | null;
  invited_at: string;
};

/** `GET /api/invitation-links/{token}`: tautan undangan dari email. */
export type InvitationLink = {
  entity: { id: string; name: string; category: string | null };
  invited_by: string | null;
  email: string;
  /** true = akun dibuat dari undangan dan belum punya kata sandi sendiri. */
  needs_password: boolean;
  expires_at: string;
};
