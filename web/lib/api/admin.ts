import "server-only";

import { apiFetchAuthed } from "@/lib/api/authed-client";
import type { ApiResource, FooterLinkType, SiteBranding } from "@/lib/api/types";
import type {
  AdminCategory,
  AdminDiscountCode,
  AdminDiscountCodeDetail,
  AdminFaq,
  AdminFooterLink,
  AdminCollection,
  AdminEntity,
  AdminFeature,
  AdminPermissionClearResult,
  AdminPermissionSetResult,
  AdminPlan,
  AdminPublicService,
  AdminPublicServiceInput,
  AdminPublicServiceReport,
  AdminRegionCollection,
  AdminRegionUpdateResult,
  AdminUser,
  AdminUserCollection,
  AdminUserInput,
  AdminUserPermissionList,
  AdminVerification,
  DiscountType,
  AuditLogEntry,
  AdminInvoiceDetail,
  AdminPayment,
  FeatureType,
  PlatformRoleSlug,
  PublicServiceReportStatus,
  RegionLevel,
} from "@/lib/api/admin-types";
import type { PublicServiceCategory } from "@/lib/api/types";

/**
 * Klien API dashboard admin platform. Semua lewat `apiFetchAuthed` —
 * endpoint ini berada di balik `auth:api` + middleware `platform.staff`
 * (api/routes/api.php), jadi tanpa sesi atau tanpa role platform akan
 * mendarat 401/403 yang ditangani di sana atau di pemanggil.
 */

function buildQuery(params: Record<string, string | undefined>): string {
  const qs = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value) qs.set(key, value);
  }
  const s = qs.toString();
  return s ? `?${s}` : "";
}

// --- Pengguna ---------------------------------------------------------

export async function listAdminUsers(params: {
  status?: string;
  platform_role?: string;
  page?: number;
} = {}): Promise<AdminUserCollection> {
  return apiFetchAuthed<AdminUserCollection>(
    `/api/admin/users${buildQuery({ status: params.status, platform_role: params.platform_role, page: params.page ? String(params.page) : undefined })}`
  );
}

export async function createAdminUser(input: AdminUserInput): Promise<AdminUser> {
  const res = await apiFetchAuthed<ApiResource<AdminUser>>("/api/admin/users", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function getUserPermissions(ulid: string): Promise<AdminUserPermissionList> {
  return apiFetchAuthed<AdminUserPermissionList>(`/api/admin/users/${ulid}/permissions`);
}

export async function updateUserStatus(
  ulid: string,
  status: "active" | "suspended" | "banned"
): Promise<AdminUser> {
  const res = await apiFetchAuthed<ApiResource<AdminUser>>(
    `/api/admin/users/${ulid}/status`,
    { method: "PUT", body: { status } }
  );
  return res.data;
}

/** null mencabut role platform (jadi user biasa). Super admin saja (API). */
export async function updateUserPlatformRole(
  ulid: string,
  platformRole: PlatformRoleSlug | null
): Promise<AdminUser> {
  const res = await apiFetchAuthed<ApiResource<AdminUser>>(
    `/api/admin/users/${ulid}/platform-role`,
    { method: "PUT", body: { platform_role: platformRole } }
  );
  return res.data;
}

export async function setUserPermission(
  ulid: string,
  permission: string,
  effect: "grant" | "deny",
  reason?: string
): Promise<AdminPermissionSetResult> {
  return apiFetchAuthed<AdminPermissionSetResult>(
    `/api/admin/users/${ulid}/permissions`,
    { method: "PUT", body: { permission, effect, reason } }
  );
}

export async function clearUserPermission(
  ulid: string,
  permission: string
): Promise<AdminPermissionClearResult> {
  return apiFetchAuthed<AdminPermissionClearResult>(
    `/api/admin/users/${ulid}/permissions`,
    { method: "DELETE", body: { permission } }
  );
}

// --- Entitas ------------------------------------------------------------

export async function listAdminEntities(params: {
  status?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminEntity>> {
  return apiFetchAuthed<AdminCollection<AdminEntity>>(
    `/api/admin/entities${buildQuery({ status: params.status, page: params.page ? String(params.page) : undefined })}`
  );
}

export async function updateEntityStatus(
  ulid: string,
  status: "draft" | "published" | "unpublished" | "suspended"
): Promise<AdminEntity> {
  const res = await apiFetchAuthed<ApiResource<AdminEntity>>(
    `/api/admin/entities/${ulid}/status`,
    { method: "PUT", body: { status } }
  );
  return res.data;
}

// --- Kategori -------------------------------------------------------------

export async function listAdminCategories(params: { page?: number } = {}): Promise<
  AdminCollection<AdminCategory>
> {
  return apiFetchAuthed<AdminCollection<AdminCategory>>(
    `/api/admin/categories${buildQuery({ page: params.page ? String(params.page) : undefined })}`
  );
}

export async function createAdminCategory(input: {
  slug: string;
  name: string;
  parent?: string | null;
  tint?: string | null;
  icon?: string | null;
  sort_order?: number;
  is_active?: boolean;
}): Promise<AdminCategory> {
  const res = await apiFetchAuthed<ApiResource<AdminCategory>>("/api/admin/categories", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminCategory(
  slug: string,
  input: Partial<{
    slug: string;
    name: string;
    parent: string | null;
    tint: string | null;
    icon: string | null;
    sort_order: number;
    is_active: boolean;
  }>
): Promise<AdminCategory> {
  const res = await apiFetchAuthed<ApiResource<AdminCategory>>(`/api/admin/categories/${slug}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

// --- Verifikasi -----------------------------------------------------------

export async function listAdminVerifications(params: { status?: string; page?: number } = {}): Promise<
  AdminCollection<AdminVerification>
> {
  return apiFetchAuthed<AdminCollection<AdminVerification>>(
    `/api/admin/verifications${buildQuery({ status: params.status, page: params.page ? String(params.page) : undefined })}`
  );
}

/** Path param-nya ulid ENTITAS, bukan baris verifikasi (lihat admin-types.ts). */
export async function decideVerification(
  entityUlid: string,
  decision: "verified" | "rejected" | "suspended" | "pending",
  notes?: string
): Promise<AdminVerification> {
  const res = await apiFetchAuthed<ApiResource<AdminVerification>>(
    `/api/admin/verifications/${entityUlid}`,
    { method: "PUT", body: { decision, notes } }
  );
  return res.data;
}

// --- Audit log --------------------------------------------------------------

export async function listAuditLogs(params: {
  subject_type?: string;
  action?: string;
  page?: number;
} = {}): Promise<AdminCollection<AuditLogEntry>> {
  return apiFetchAuthed<AdminCollection<AuditLogEntry>>(
    `/api/admin/audit-logs${buildQuery({
      subject_type: params.subject_type,
      action: params.action,
      page: params.page ? String(params.page) : undefined,
    })}`
  );
}

// --- Paket & fitur (Phase 2 Tahap 3) ---------------------------------------
//
// `plans.view`/`plans.manage` — docs/api-contract.md §6. `syncPlanFeatures`
// adalah SYNC bukan MERGE: seluruh `plan_features` milik paket itu diganti
// oleh yang dikirim (`PlanConfigurationService::syncFeatures`), jadi
// pemanggil wajib mengirim keadaan LENGKAP, bukan hanya baris yang berubah.

export async function listAdminPlans(params: { page?: number } = {}): Promise<
  AdminCollection<AdminPlan>
> {
  return apiFetchAuthed<AdminCollection<AdminPlan>>(
    `/api/admin/plans${buildQuery({ page: params.page ? String(params.page) : undefined })}`
  );
}

export async function createAdminPlan(input: {
  slug: string;
  name: string;
  description?: string | null;
  price_monthly: number;
  price_yearly?: number | null;
  is_active?: boolean;
  is_default?: boolean;
  sort_order?: number;
}): Promise<AdminPlan> {
  const res = await apiFetchAuthed<ApiResource<AdminPlan>>("/api/admin/plans", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminPlan(
  ulid: string,
  input: Partial<{
    slug: string;
    name: string;
    description: string | null;
    price_monthly: number;
    price_yearly: number | null;
    is_active: boolean;
    is_default: boolean;
    sort_order: number;
  }>
): Promise<AdminPlan> {
  const res = await apiFetchAuthed<ApiResource<AdminPlan>>(`/api/admin/plans/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

/**
 * `PUT /admin/plans/{ulid}/features` — sync, bukan merge (lihat
 * docblock bagian atas). `rows` wajib berisi SELURUH fitur yang paket
 * ini punya sesudah panggilan ini, bukan hanya yang diubah.
 */
export async function syncAdminPlanFeatures(
  ulid: string,
  rows: { key: string; value?: number | null; enabled?: boolean }[]
): Promise<AdminPlan> {
  const res = await apiFetchAuthed<ApiResource<AdminPlan>>(
    `/api/admin/plans/${ulid}/features`,
    { method: "PUT", body: { features: rows } }
  );
  return res.data;
}

export async function listAdminFeatures(params: { page?: number } = {}): Promise<
  AdminCollection<AdminFeature>
> {
  return apiFetchAuthed<AdminCollection<AdminFeature>>(
    `/api/admin/features${buildQuery({ page: params.page ? String(params.page) : undefined })}`
  );
}

export async function createAdminFeature(input: {
  key: string;
  name: string;
  type: FeatureType;
  unit?: string | null;
}): Promise<AdminFeature> {
  const res = await apiFetchAuthed<ApiResource<AdminFeature>>("/api/admin/features", {
    method: "POST",
    body: input,
  });
  return res.data;
}

/** `key` sengaja tidak ada di input — API menolaknya diam-diam lewat
 * `UpdateFeatureRequest` yang tidak mendefinisikan field itu sama sekali. */
export async function updateAdminFeature(
  ulid: string,
  input: Partial<{ name: string; type: FeatureType; unit: string | null }>
): Promise<AdminFeature> {
  const res = await apiFetchAuthed<ApiResource<AdminFeature>>(`/api/admin/features/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

// --- Layanan publik (Phase 3 Tahap 3/5) ------------------------------------
//
// `/api/admin/public-services` tidak punya entity_id dan tidak punya
// pemilik (docs/phase3-progress.md §0.3) — murni gerbang platform, dua
// permission terpisah: `public_services.manage` (CRUD + verifikasi) dan
// `public_services.publish` (terbitkan/batalkan terbit). Identifier
// tulis selalu `ulid`, tidak pernah `slug` (itu punya API publik untuk
// jalur redirect, bukan di sini).

export async function listAdminPublicServices(params: {
  published?: boolean;
  category?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminPublicService>> {
  const qs = new URLSearchParams();
  if (params.published !== undefined) qs.set("published", params.published ? "1" : "0");
  if (params.category) qs.set("category", params.category);
  if (params.page && params.page > 1) qs.set("page", String(params.page));
  const s = qs.toString();
  return apiFetchAuthed<AdminCollection<AdminPublicService>>(
    `/api/admin/public-services${s ? `?${s}` : ""}`
  );
}

export async function getAdminPublicService(ulid: string): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>(
    `/api/admin/public-services/${ulid}`
  );
  return res.data;
}

export async function createAdminPublicService(
  input: AdminPublicServiceInput
): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>("/api/admin/public-services", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminPublicService(
  ulid: string,
  input: AdminPublicServiceInput
): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>(
    `/api/admin/public-services/${ulid}`,
    { method: "PUT", body: input }
  );
  return res.data;
}

export async function deleteAdminPublicService(ulid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/public-services/${ulid}`, { method: "DELETE" });
}

/** 422 ber-field `source`/`last_verified_at` kalau belum layak terbit (§0.1). */
export async function publishAdminPublicService(ulid: string): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>(
    `/api/admin/public-services/${ulid}/publish`,
    { method: "POST" }
  );
  return res.data;
}

export async function unpublishAdminPublicService(ulid: string): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>(
    `/api/admin/public-services/${ulid}/unpublish`,
    { method: "POST" }
  );
  return res.data;
}

/**
 * Tanpa body — `verified_by` SELALU `auth()->id()` di server, tidak
 * pernah dari request (§0.1 poin 2).
 */
export async function verifyAdminPublicService(ulid: string): Promise<AdminPublicService> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicService>>(
    `/api/admin/public-services/${ulid}/verify`,
    { method: "POST" }
  );
  return res.data;
}

// --- Kategori layanan publik ------------------------------------------------
//
// Resource yang dipakai SAMA dengan endpoint publik
// (`PublicServiceCategoryResource`, bukan `Admin\...`) — lihat
// `Admin\PublicServiceCategoryController`. Tipenya `PublicServiceCategory`
// dari `lib/api/types.ts`, tidak diduplikasi di sini.

export async function listAdminPublicServiceCategories(): Promise<PublicServiceCategory[]> {
  const res = await apiFetchAuthed<ApiResource<PublicServiceCategory[]>>(
    "/api/admin/public-service-categories"
  );
  return res.data;
}

export async function createAdminPublicServiceCategory(input: {
  slug: string;
  name: string;
  icon?: string | null;
  sort_order?: number;
  is_emergency?: boolean;
}): Promise<PublicServiceCategory> {
  const res = await apiFetchAuthed<ApiResource<PublicServiceCategory>>(
    "/api/admin/public-service-categories",
    { method: "POST", body: input }
  );
  return res.data;
}

export async function updateAdminPublicServiceCategory(
  slug: string,
  input: Partial<{
    slug: string;
    name: string;
    icon: string | null;
    sort_order: number;
    is_emergency: boolean;
  }>
): Promise<PublicServiceCategory> {
  const res = await apiFetchAuthed<ApiResource<PublicServiceCategory>>(
    `/api/admin/public-service-categories/${slug}`,
    { method: "PUT", body: input }
  );
  return res.data;
}

/** 422 ber-field `category` kalau masih dipakai layanan publik (`restrictOnDelete`). */
export async function deleteAdminPublicServiceCategory(slug: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/public-service-categories/${slug}`, { method: "DELETE" });
}

// --- Antrean moderasi laporan warga (Phase 3 Tahap 6) ----------------------
//
// `public_services.manage` saja — BUKAN permission baru, BUKAN
// `publish` (`PublicServiceReportPolicy`). Menindak laporan TIDAK
// PERNAH menulis ke `public_services`; satu-satunya efek sampingnya
// ada di baris laporan itu sendiri.

export async function listAdminPublicServiceReports(params: {
  status?: PublicServiceReportStatus;
  publicService?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminPublicServiceReport>> {
  const qs = new URLSearchParams();
  if (params.status) qs.set("status", params.status);
  if (params.publicService) qs.set("public_service", params.publicService);
  if (params.page && params.page > 1) qs.set("page", String(params.page));
  const s = qs.toString();
  return apiFetchAuthed<AdminCollection<AdminPublicServiceReport>>(
    `/api/admin/public-service-reports${s ? `?${s}` : ""}`
  );
}

export async function getAdminPublicServiceReport(ulid: string): Promise<AdminPublicServiceReport> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicServiceReport>>(
    `/api/admin/public-service-reports/${ulid}`
  );
  return res.data;
}

/**
 * `status` hanya `resolved`/`rejected` — `pending` bukan keputusan yang
 * bisa ditulis balik (cerminan `HandleRequest::rules()`). `admin_note`
 * opsional; `handled_by` TIDAK ADA parameter di sini sama sekali,
 * server selalu mengambilnya dari aktor yang login.
 */
export async function handleAdminPublicServiceReport(
  ulid: string,
  status: "resolved" | "rejected",
  adminNote: string | null
): Promise<AdminPublicServiceReport> {
  const res = await apiFetchAuthed<ApiResource<AdminPublicServiceReport>>(
    `/api/admin/public-service-reports/${ulid}/handle`,
    { method: "POST", body: { status, admin_note: adminNote } }
  );
  return res.data;
}

// --- Wilayah ------------------------------------------------------------

export async function listAdminRegions(
  level: RegionLevel,
  params: { q?: string; province?: string; regency?: string; district?: string; page?: number } = {}
): Promise<AdminRegionCollection> {
  return apiFetchAuthed<AdminRegionCollection>(
    `/api/admin/regions/${level}${buildQuery({
      q: params.q,
      province: params.province,
      regency: params.regency,
      district: params.district,
      page: params.page ? String(params.page) : undefined,
    })}`
  );
}

export async function updateRegionName(
  level: RegionLevel,
  code: string,
  name: string
): Promise<AdminRegionUpdateResult> {
  return apiFetchAuthed<AdminRegionUpdateResult>(`/api/admin/regions/${level}/${code}`, {
    method: "PUT",
    body: { name },
  });
}

// --- FAQ beranda (PRD §8.7) ----------------------------------------------
//
// Gate `faqs.manage` — SENGAJA tidak ada di lantai role `admin`
// (`PermissionSeeder`), jadi sesudah deploy hanya super admin yang lolos
// sampai izinnya diberikan per-anggota. 403 di sini berarti "belum
// diberi izin", bukan error. Daftar tanpa paginasi (`AdminFaqResource::
// collection` atas `->get()`), bentuknya `{ data: [...] }`.

export type AdminFaqInput = {
  question: string;
  answer: string;
  sort_order: number;
  is_published: boolean;
};

export async function listAdminFaqs(): Promise<AdminFaq[]> {
  const res = await apiFetchAuthed<ApiResource<AdminFaq[]>>("/api/admin/faqs");
  return res.data;
}

export async function createAdminFaq(input: AdminFaqInput): Promise<AdminFaq> {
  const res = await apiFetchAuthed<ApiResource<AdminFaq>>("/api/admin/faqs", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminFaq(ulid: string, input: AdminFaqInput): Promise<AdminFaq> {
  const res = await apiFetchAuthed<ApiResource<AdminFaq>>(`/api/admin/faqs/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

export async function deleteAdminFaq(ulid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/faqs/${ulid}`, { method: "DELETE" });
}

// --- Tautan footer (media sosial, kontak) --------------------------------
//
// Gate `footer_links.manage`, pola `faqs.manage`: tidak di lantai role
// `admin`, jadi 403 berarti "belum diberi izin". Aturan nilai per jenis
// (https, angka, email) ditegakkan `StoreFooterLinkRequest`.

export type AdminFooterLinkInput = {
  type: FooterLinkType;
  value: string;
  label: string | null;
  sort_order: number;
  is_published: boolean;
};

export async function listAdminFooterLinks(): Promise<AdminFooterLink[]> {
  const res = await apiFetchAuthed<ApiResource<AdminFooterLink[]>>("/api/admin/footer-links");
  return res.data;
}

export async function createAdminFooterLink(input: AdminFooterLinkInput): Promise<AdminFooterLink> {
  const res = await apiFetchAuthed<ApiResource<AdminFooterLink>>("/api/admin/footer-links", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminFooterLink(
  ulid: string,
  input: AdminFooterLinkInput
): Promise<AdminFooterLink> {
  const res = await apiFetchAuthed<ApiResource<AdminFooterLink>>(`/api/admin/footer-links/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}

export async function deleteAdminFooterLink(ulid: string): Promise<void> {
  await apiFetchAuthed<void>(`/api/admin/footer-links/${ulid}`, { method: "DELETE" });
}

// --- Setelan pembayaran (finish URL Snap) --------------------------------
//
// Super admin SAJA (dicek di `Admin\PaymentSettingsController`, bukan
// izin yang bisa diberikan). `finish_url` null = ikut default kode;
// `effective_finish_url` adalah yang benar-benar dikirim ke Midtrans, dan
// halaman membaca itu alih-alih menyusunnya sendiri.

export type AdminPaymentSettings = {
  finish_url: string | null;
  default_finish_url: string;
  effective_finish_url: string;
  placeholders: string[];
  allowed_hosts: string[];
};

// --- Logo & favicon situs -------------------------------------------------
//
// Super admin SAJA (dicek di `Admin\SiteBrandingController`). Unggah dan
// hapus lewat Route Handler `app/api/admin/settings/branding/[asset]`
// (multipart, di atas batas 1MB Server Action).

export async function getAdminSiteBranding(): Promise<SiteBranding> {
  const res = await apiFetchAuthed<ApiResource<SiteBranding>>("/api/admin/settings/branding");
  return res.data;
}

// --- Transaksi -------------------------------------------------------------

/** `q`: order id (cocok sebagian) atau transaction id Midtrans (persis). */
export async function listAdminPayments(params: {
  status?: string;
  q?: string;
  page?: number;
} = {}): Promise<AdminCollection<AdminPayment>> {
  return apiFetchAuthed<AdminCollection<AdminPayment>>(
    `/api/admin/payments${buildQuery({
      status: params.status,
      q: params.q,
      page: params.page ? String(params.page) : undefined,
    })}`
  );
}

export async function getAdminInvoiceDetail(ulid: string): Promise<AdminInvoiceDetail> {
  const res = await apiFetchAuthed<ApiResource<AdminInvoiceDetail>>(
    `/api/admin/payments/invoices/${encodeURIComponent(ulid)}`
  );
  return res.data;
}

export async function getAdminPaymentSettings(): Promise<AdminPaymentSettings> {
  const res = await apiFetchAuthed<ApiResource<AdminPaymentSettings>>("/api/admin/settings/payment");
  return res.data;
}

export async function updateAdminPaymentSettings(finishUrl: string | null): Promise<AdminPaymentSettings> {
  const res = await apiFetchAuthed<ApiResource<AdminPaymentSettings>>("/api/admin/settings/payment", {
    method: "PUT",
    body: { finish_url: finishUrl },
  });
  return res.data;
}

// --- Kode diskon (keputusan user 2026-12-23) ---------------------------
// Gate `discount_codes.manage`, tidak ada di lantai role `admin`: sesudah
// deploy hanya super admin sampai izinnya diberikan per-anggota.

export type AdminDiscountCodeInput = {
  code?: string;
  description: string | null;
  type: DiscountType;
  value: number;
  billing_period: "monthly" | "yearly" | null;
  max_redemptions: number | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  plans: string[];
};

export async function listAdminDiscountCodes(params: { page?: number } = {}): Promise<
  AdminCollection<AdminDiscountCode>
> {
  return apiFetchAuthed<AdminCollection<AdminDiscountCode>>(
    `/api/admin/discount-codes${buildQuery({ page: params.page ? String(params.page) : undefined })}`
  );
}

export async function getAdminDiscountCode(ulid: string): Promise<AdminDiscountCodeDetail> {
  return apiFetchAuthed<AdminDiscountCodeDetail>(`/api/admin/discount-codes/${ulid}`);
}

export async function createAdminDiscountCode(input: AdminDiscountCodeInput): Promise<AdminDiscountCode> {
  const res = await apiFetchAuthed<ApiResource<AdminDiscountCode>>("/api/admin/discount-codes", {
    method: "POST",
    body: input,
  });
  return res.data;
}

export async function updateAdminDiscountCode(
  ulid: string,
  input: Omit<AdminDiscountCodeInput, "code">
): Promise<AdminDiscountCode> {
  const res = await apiFetchAuthed<ApiResource<AdminDiscountCode>>(`/api/admin/discount-codes/${ulid}`, {
    method: "PUT",
    body: input,
  });
  return res.data;
}
