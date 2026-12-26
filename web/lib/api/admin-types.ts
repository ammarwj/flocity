/**
 * Tipe TypeScript cerminan `api/app/Http/Resources/Admin/*.php` dan
 * `api/app/Http/Controllers/Api/Admin/*.php` — diverifikasi langsung dari
 * kode PHP (CLAUDE.md, instruksi tugas: "Verifikasi dari sana, jangan
 * percaya docs/api-contract.md"). Dipisah dari `lib/api/types.ts` supaya
 * tidak bertabrakan dengan agent frontend lain yang memegang file itu.
 */

import type {
  ApiPaginationMeta,
  FooterLink,
  Invoice,
  InvoiceStatus,
  OperatingHours,
  PublicServiceCategorySummary,
  PublicServiceRegion,
  VerificationStatus,
} from "@/lib/api/types";

/** Dua role platform saja (CLAUDE.md "role platform dan role entitas
 * adalah dua sumbu terpisah") — tidak ada "content_operator" atau
 * "verification_officer" di sumbu ini, itu nama role ENTITAS lama yang
 * sudah tidak dipakai; wewenang sesungguhnya datang dari izin per-anggota. */
export type PlatformRoleSlug = "super_admin" | "admin";

/** GET /api/admin/users — cerminan `AdminUserResource`. */
export type AdminUser = {
  id: string;
  name: string;
  email: string;
  status: "active" | "suspended" | "banned" | string;
  platform_role: PlatformRoleSlug | null;
  is_platform_staff: boolean;
  /** Pemanggil boleh mengatur izin per-anggota baris ini (`PermissionOverrideService::platformRefusal`). */
  can_manage_permissions: boolean;
  /** Pemanggil boleh "masuk sebagai" akun ini (`UserPolicy::impersonate`). */
  can_impersonate: boolean;
  created_at: string;
};

/**
 * GET /api/admin/users: koleksi + `abilities` pemanggil. Dibaca dari
 * server, bukan ditebak dari baris pemanggil di halaman yang sedang tampil
 * (cara lama itu gagal di halaman 2 ke atas).
 */
export type AdminUserCollection = AdminCollection<AdminUser> & {
  abilities: { can_create_users: boolean; can_manage_roles: boolean; can_impersonate: boolean };
};

/** POST /api/admin/users */
export type AdminUserInput = {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  platform_role: PlatformRoleSlug | null;
};

/**
 * GET /api/admin/users/{ulid}/permissions — satu baris per permission
 * platform di tabel `permissions`. `effective` dihitung
 * `PermissionResolver::platform()`; klien menampilkannya, tidak
 * menghitung ulang dari `from_role` + `override`.
 */
export type AdminUserPermission = {
  slug: string;
  description: string;
  from_role: boolean;
  override: "grant" | "deny" | null;
  effective: boolean;
  delegable: boolean;
};

export type AdminUserPermissionList = {
  data: AdminUserPermission[];
  meta: { platform_role: PlatformRoleSlug | null; can_manage: boolean; reason: string | null };
};

/** GET /api/admin/entities — cerminan `AdminEntityResource`. */
export type AdminEntity = {
  id: string;
  name: string;
  slug: string;
  status: "draft" | "published" | "unpublished" | "suspended" | string;
  primary_category: string | null;
  verification_status: VerificationStatus;
  created_at: string;
};

/** GET/POST/PUT /api/admin/categories — cerminan `AdminCategoryResource`. */
export type AdminCategory = {
  slug: string;
  name: string;
  parent: string | null;
  tint: string | null;
  icon: string | null;
  sort_order: number;
  is_active: boolean;
};

/**
 * GET/PUT /api/admin/verifications — cerminan `AdminVerificationResource`.
 * `entity_verifications` tidak punya ulid sendiri (ERD §3, dicatat sebagai
 * gap di docblock resource PHP) — path param PUT adalah ulid ENTITASnya,
 * bukan baris verifikasi. Diteruskan apa adanya di sini.
 */
export type AdminVerification = {
  entity_id: string;
  entity_name: string;
  entity_slug: string;
  status: VerificationStatus | "suspended" | string;
  documents: unknown;
  notes: string | null;
  reviewed_by: string | null;
  reviewed_at: string | null;
  expires_at: string | null;
};

/** GET /api/admin/audit-logs — cerminan `AuditLogResource`. */
export type AuditLogEntry = {
  actor: string | null;
  /** Super admin yang memakai akun `actor` lewat "masuk sebagai"; null kalau bukan. */
  impersonator: string | null;
  actor_type: string;
  action: string;
  subject_type: string;
  changes: Record<string, unknown> | null;
  created_at: string;
};

export type AdminCollection<T> = {
  data: T[];
  meta: ApiPaginationMeta;
};

/**
 * PUT/DELETE /api/admin/users/{ulid}/permissions — `UserController` balas
 * manual `response()->json(['data' => [...]])`, bukan JsonResource.
 */
export type AdminPermissionSetResult = {
  data: { permission: string; effect: "grant" | "deny" };
};

export type AdminPermissionClearResult = {
  data: { permission: string; cleared: true };
};

/**
 * PUT /api/admin/regions/{level}/{code} — balas manual
 * `response()->json(['data' => ['code' => ..., 'name' => ...]])`.
 */
export type AdminRegionUpdateResult = {
  data: { code: string; name: string };
};

export type RegionLevel = "provinces" | "regencies" | "districts" | "villages";

export type RegionSummary = { code: string; name: string };

/**
 * Baris GET /api/admin/regions/{level} (`AdminRegionResource`). Induk
 * yang tidak berlaku untuk jenjangnya bernilai null (provinsi tidak
 * punya induk, kabupaten hanya punya provinsi).
 */
export type AdminRegion = RegionSummary & {
  province: RegionSummary | null;
  regency: RegionSummary | null;
  district: RegionSummary | null;
};

/** Daftar wilayah + nama induk yang dipakai sebagai filter. */
export type AdminRegionCollection = AdminCollection<AdminRegion> & {
  filters: Partial<Record<"province" | "regency" | "district", RegionSummary>>;
};

/** `features.type` — ERD §5. `value` hanya bermakna untuk `limit`;
 * `boolean` memakai `enabled`. Dua kontrol UI berbeda, bukan satu input
 * untuk keduanya (instruksi tugas Tahap 3 web poin 2). */
export type FeatureType = "boolean" | "limit";

/** GET/POST/PUT /api/admin/features — cerminan `Admin\FeatureResource`.
 * Katalog feature key, terpisah dari nilainya per paket (`AdminPlanFeature`
 * di bawah, yang hidup di `plan_features`). `key` tidak pernah diubah
 * sesudah dibuat — `UpdateFeatureRequest` di API tidak menerima field itu. */
export type AdminFeature = {
  id: string;
  key: string;
  name: string;
  type: FeatureType;
  unit: string | null;
  created_at: string;
  updated_at: string;
};

/** Baris `plan_features` sebagaimana disisipkan `Admin\PlanResource` ke
 * dalam `plan.features` ketika relasinya dimuat (selalu, dari `index`
 * dan `store`/`update`/`syncFeatures` — controller API memuat `features`
 * di setiap balasan). */
export type AdminPlanFeature = {
  key: string;
  name: string;
  type: FeatureType;
  unit: string | null;
  value: number | null;
  enabled: boolean;
};

/** GET/POST/PUT /api/admin/plans — cerminan `Admin\PlanResource`. Admin
 * mengelola paket, harga, fitur TANPA DEPLOY (PRD §2.2 aturan 4) — tidak
 * ada nama paket hardcode di kode manapun yang membaca tipe ini. */
export type AdminPlan = {
  id: string;
  slug: string;
  name: string;
  description: string | null;
  price_monthly: number;
  price_yearly: number | null;
  is_active: boolean;
  is_default: boolean;
  sort_order: number;
  features: AdminPlanFeature[];
  created_at: string;
  updated_at: string;
};

/**
 * Permission platform yang bisa diberi/cabut super admin ke admin lewat
 * izin per-anggota (`PermissionSeeder` scope 'platform'). Daftar ini
 * HANYA untuk mengisi pilihan di UI — server tetap sumber kebenaran dan
 * menolak slug yang tidak dikenal (422, `PermissionOverrideService`).
 * Dikelompokkan sesuai docblock `PermissionSeeder`; kalau seeder berubah,
 * daftar ini ikut diperbarui.
 */
/**
 * GET/POST/PUT /api/admin/public-services, GET /.../{ulid} — cerminan
 * `Admin\PublicServiceResource` (docs/phase3-progress.md Tahap 3).
 * Tambahan dari `PublicService` publik (`lib/api/types.ts`):
 * `is_published`, `verified_by` sebagai NAMA (bukan id), timestamp.
 * `canonical_slug` TIDAK ada di sini — itu hanya relevan di jalur
 * publik (redirect slug lama, §0.11); dashboard admin selalu memakai
 * `ulid` sebagai identifier tulis, tidak pernah slug.
 *
 * `source`/`last_verified_at` nullable DI SINI (berbeda dari tipe
 * publik yang mewajibkannya) — draft yang belum layak terbit memang
 * boleh kosong; `isEligibleForPublishing()` di server yang menegakkan
 * keduanya wajib terisi SEBELUM `publish` berhasil, bukan tipe ini.
 */
export type AdminPublicService = {
  ulid: string;
  slug: string;
  name: string;
  category: PublicServiceCategorySummary | null;
  description: string | null;
  phone: string;
  alt_phones: string[] | null;
  website_url: string | null;
  address: string | null;
  region: PublicServiceRegion;
  operating_hours: OperatingHours | null;
  source: string | null;
  last_verified_at: string | null;
  is_published: boolean;
  verified_by: string | null;
  /**
   * Kenyamanan UI SAJA — `Admin\PublicServiceResource` docblock:
   * "dashboard admin pakai ini untuk sembunyikan/nonaktifkan tombol
   * Terbitkan, BUKAN gerbang baru". Sumbernya
   * `hasPlatformPermission('public_services.publish')`, mekanisme SAMA
   * dengan `PublicServicePolicy::publish` — bukan logika kedua yang bisa
   * bersilang. Server tetap menolak `POST .../publish` lewat policy
   * terlepas dari apa yang field ini katakan; klien yang berbohong (flag
   * disabotase) masih ditangkap jalur reaktif 403 yang sudah ada.
   */
  can_publish: boolean;
  /**
   * Audit `qa` 2026-12-10: `PublicServicePolicy::view()` sekarang
   * longgar (`manage` ATAU `publish`), jadi admin `publish`-only BISA
   * membuka halaman ini tanpa boleh menulis datanya — `can_manage`
   * membedakan "boleh melihat" dari "boleh mengubah". Kenyamanan UI
   * saja, sama pola dengan `can_publish`: `PUT`/`DELETE` tetap ditolak
   * server (`PublicServicePolicy::update()`/`destroy()`, permission
   * `manage` saja) terlepas dari apa yang field ini katakan.
   */
  can_manage: boolean;
  /** `PublicService::isEligibleForPublishing()` — `source` DAN `last_verified_at` terisi. */
  is_eligible_for_publishing: boolean;
  created_at: string;
  updated_at: string;
};

/**
 * Body POST/PUT `/api/admin/public-services[/{ulid}]` — cerminan
 * `StoreRequest`/`UpdateRequest`. SENGAJA tidak punya `is_published`,
 * `last_verified_at`, `verified_by` — ketiganya tidak dikenal Form
 * Request manapun di API (§0.1); mengirimnya di sini tidak berbuat
 * apa-apa, bukan ditolak diam-diam.
 */
export type AdminPublicServiceInput = {
  name: string;
  category: string;
  description?: string | null;
  phone: string;
  alt_phones?: string[] | null;
  website_url?: string | null;
  address?: string | null;
  source?: string | null;
  operating_hours?: OperatingHours | null;
  province_code?: string | null;
  regency_code?: string | null;
  district_code?: string | null;
  village_code?: string | null;
};

/**
 * `public_service_reports.status` — dua yang BOLEH ditulis admin
 * (`PublicServiceReportService::ALLOWED_STATUSES`), satu nilai default
 * dari migration (`'pending'`). Daftar tertutup, cerminan API — jangan
 * tambah nilai di sini tanpa menambahkannya di server dulu.
 */
export type PublicServiceReportStatus = "pending" | "resolved" | "rejected";

/**
 * GET /api/admin/public-service-reports[/{ulid}] — cerminan
 * `Admin\PublicServiceReportResource` (docs/phase3-progress.md Tahap 6).
 * TIDAK ADA bentuk publik dari tipe ini — laporan memuat data pribadi
 * pelapor (UU PDP, CLAUDE.md "data formulir hanya untuk pengelola
 * berizin"), jadi tipe ini hanya dipakai di `app/admin/laporan-layanan/**`.
 */
export type AdminPublicServiceReport = {
  ulid: string;
  public_service: { ulid: string; slug: string; name: string } | null;
  issue_type: string;
  message: string;
  reporter_name: string | null;
  reporter_contact: string | null;
  status: PublicServiceReportStatus;
  handled_by: string | null;
  handled_at: string | null;
  admin_note: string | null;
  created_at: string;
};

// --- Iklan (Phase 4 Tahap 7) --------------------------------------------

export type AdPlacement = "home" | "directory" | "profile";

/** Yang ditulis penerbit: `draft`, `active`, `paused`, `rejected`. "Berjalan/selesai" bukan status — lihat `schedule_phase`. */
export type AdStatus = "draft" | "active" | "paused" | "rejected";

/** GET/POST/PUT /api/admin/advertisers — cerminan `AdvertiserResource`. */
export type AdminAdvertiser = {
  ulid: string;
  name: string;
  contact: { name?: string | null; phone?: string | null; email?: string | null; notes?: string | null } | null;
  entity: { ulid: string; slug: string; name: string } | null;
  is_active: boolean;
  advertisements_count?: number;
  created_at: string;
  updated_at: string;
};

/**
 * GET/POST/PUT /api/admin/advertisements — cerminan `AdvertisementResource`.
 * `is_live`, `schedule_phase`, `can_manage`, `can_publish` dihitung API;
 * klien tidak menurunkan "sedang tayang" dari tanggal dan status sendiri.
 */
export type AdminAdvertisement = {
  ulid: string;
  label: string;
  title: string;
  placement: AdPlacement;
  status: AdStatus;
  starts_at: string;
  ends_at: string;
  is_live: boolean;
  schedule_phase: "scheduled" | "running" | "ended";
  target_url: string | null;
  target_entity?: { ulid: string; slug: string; name: string; status: string } | null;
  advertiser?: { ulid: string; name: string; is_active: boolean };
  /** Terisi = banner buatan pemilik entitas ini, bukan admin. */
  owner_entity?: { ulid: string; name: string } | null;
  review_note: string | null;
  image: { url: string; width: number; height: number; size_bytes: number } | null;
  can_manage: boolean;
  can_publish: boolean;
  can_reject: boolean;
  created_at: string;
  updated_at: string;
};

/** `awaiting_review`: banner pemilik entitas yang menunggu diperiksa, di luar filter. */
export type AdminAdvertisementList = AdminCollection<AdminAdvertisement> & {
  meta: { awaiting_review: number };
};

export type AdminAdvertisementInput = {
  advertiser: string;
  title: string;
  placement: AdPlacement;
  starts_at: string;
  ends_at: string;
  target_url?: string | null;
  target_entity?: string | null;
};

export type AdminAdvertiserInput = {
  name: string;
  contact: { name?: string | null; phone?: string | null; email?: string | null; notes?: string | null } | null;
  is_active: boolean;
};

/** GET /api/admin/advertisements/{ulid}/stats */
export type AdminAdvertisementStats = {
  from: string;
  to: string;
  totals: { impressions: number; clicks: number };
  days: Array<{ date: string; impressions: number; clicks: number }>;
};

/** Entitas pemilik tagihan, cerminan `PaymentAdminResource::entitySummary()`. */
export type AdminPaymentEntity = { id: string; name: string; slug: string };

/**
 * GET /api/admin/payments — cerminan `Admin\PaymentAdminResource`.
 * `invoice`/`entity` hanya ada di daftar (relasinya dimuat di sana); di
 * dalam `payments` detail invoice keduanya absen.
 */
export type AdminPayment = {
  id: string;
  gateway: string;
  gateway_order_id: string;
  gateway_transaction_id: string | null;
  payment_type: string | null;
  amount: number;
  status: InvoiceStatus;
  fraud_status: string | null;
  paid_at: string | null;
  created_at: string;
  invoice?: Invoice;
  entity?: AdminPaymentEntity | null;
};

/** Satu kejadian tagihan dari `audit_logs`, bentuk terpilih (bukan `changes` mentah). */
export type AdminInvoiceHistoryEntry = {
  action: string;
  actor: string | null;
  actor_type: "user" | "system" | string;
  transaction_status: string | null;
  fraud_status: string | null;
  rejected_reason: string | null;
  created_at: string;
};

/** GET /api/admin/payments/invoices/{ulid} — `InvoiceResource` + tiga tambahan. */
export type AdminInvoiceDetail = Invoice & {
  entity: AdminPaymentEntity | null;
  payments: AdminPayment[];
  history: AdminInvoiceHistoryEntry[];
};

/** GET /api/admin/faqs — bentuk admin, termasuk draft dan urutannya (`AdminFaqResource`). */
export type AdminFaq = {
  ulid: string;
  question: string;
  answer: string;
  sort_order: number;
  is_published: boolean;
};

/** GET /api/admin/footer-links — termasuk yang disembunyikan (`AdminFooterLinkResource`). */
export type AdminFooterLink = FooterLink & {
  sort_order: number;
  is_published: boolean;
};

// --- Kode diskon (keputusan user 2026-12-23) ---------------------------

export type DiscountType = "percent" | "amount";

export type AdminDiscountCode = {
  id: string;
  code: string;
  description: string | null;
  type: DiscountType;
  value: number;
  /** `null` = kedua periode. */
  billing_period: "monthly" | "yearly" | null;
  /** `null` = tanpa batas. */
  max_redemptions: number | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  /** Kosong = semua paket berbayar. */
  plans: { id: string; name: string }[];
  /** Entitas yang sudah melunasi dengan kode ini. */
  redeemed_count: number;
  /** Entitas yang sedang menahan kuota (menunggu bayar, belum jatuh tempo). */
  held_count: number;
  /** Keadaan dari server, aturan yang sama dengan pemeriksa kode saat checkout. */
  state: "active" | "inactive" | "scheduled" | "ended" | "exhausted";
  created_at: string;
};

export type AdminDiscountRedemption = {
  invoice: {
    id: string;
    number: string;
    status: InvoiceStatus;
    plan_name: string;
    billing_period: "monthly" | "yearly";
    amount: number;
    discount_amount: number;
    issued_at: string;
    paid_at: string | null;
  };
  entity: { id: string; name: string; slug: string } | null;
};

export type AdminDiscountCodeDetail = {
  data: AdminDiscountCode;
  redemptions: AdminDiscountRedemption[];
};
