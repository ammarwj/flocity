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
