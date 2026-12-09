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

export type CategorySummary = {
  slug: string;
  name: string;
  tint: string;
};

/** GET /api/categories — pohon kategori aktif (docs/api-contract.md §6). */
export type Category = CategorySummary & {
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
  short_description: string | null;
  is_published: boolean;
  verification_status: VerificationStatus;
  published_at: string;
};

export type EntityLink = {
  type: string;
  value: string;
  label: string | null;
};

export type EntityLocationPublic = {
  address: string | null;
  province: string | null;
  regency: string | null;
  district: string | null;
  village: string | null;
};

/** GET /api/entities/{slug}/public — 404 kalau belum terpublikasi. */
export type PublicEntity = {
  id: string;
  name: string;
  slug: string;
  category: CategorySummary;
  short_description: string | null;
  is_published: boolean;
  verification_status: VerificationStatus;
  location: EntityLocationPublic | null;
  links: EntityLink[];
  published_at: string;
};

/** POST /api/auth/{register,login} — api/app/Http/Resources/AuthUserResource.php. */
export type AuthUser = {
  id: string;
  name: string;
  email: string;
  email_verified: boolean;
  status: string;
  is_platform_staff: boolean;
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
  gallery_limit: number;
  gallery_used: number;
  created_at: string;
  updated_at: string;
};

/**
 * GET/PUT /api/entities/{ulid}/location — cerminan
 * `api/app/Http/Resources/EntityLocationResource.php`. Konteks dashboard,
 * jadi `latitude`/`longitude` ikut (selalu null Phase 1 — peta ditunda ke
 * Phase 3, CLAUDE.md "Peta & geolocation").
 */
export type EntityLocationAuthed = {
  address: string | null;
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
