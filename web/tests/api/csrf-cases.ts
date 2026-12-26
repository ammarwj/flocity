/**
 * Daftar Route Handler tulis `web/app/api/**` — satu baris per
 * (berkas, method). Dipakai DUA test, jadi ia hidup di berkas sendiri
 * (bukan di dalam salah satu test): `same-origin.test.ts` menembaknya
 * dengan tiga origin, dan `same-origin-coverage.test.ts` (audit
 * `security` 2026-12-17) membandingkannya dengan isi disk supaya
 * handler tulis baru tidak bisa mendarat tanpa baris di sini.
 */

export type Case = {
  /** Label laporan — "berkas method" supaya satu method = satu baris. */
  name: string;
  /** Path modul relatif ke `web/`, tanpa ekstensi, cocok alias `@/*`. */
  modulePath: string;
  method: "POST" | "PUT" | "DELETE";
  url: string;
  /** `props.params` yang Route Handler-nya `await` — bentuk persis signature file. */
  params?: Record<string, string>;
};

export const CSRF_CASES: Case[] = [
  // --- Auth (nol params) --------------------------------------------
  {
    name: "auth/login POST",
    modulePath: "@/app/api/auth/login/route",
    method: "POST",
    url: "https://flocity.id/api/auth/login",
  },
  {
    name: "auth/register POST",
    modulePath: "@/app/api/auth/register/route",
    method: "POST",
    url: "https://flocity.id/api/auth/register",
  },
  {
    name: "auth/logout POST",
    modulePath: "@/app/api/auth/logout/route",
    method: "POST",
    url: "https://flocity.id/api/auth/logout",
  },
  {
    name: "auth/impersonation/stop POST",
    modulePath: "@/app/api/auth/impersonation/stop/route",
    method: "POST",
    url: "https://flocity.id/api/auth/impersonation/stop",
  },
  {
    name: "admin/users/[ulid]/impersonate POST",
    modulePath: "@/app/api/admin/users/[ulid]/impersonate/route",
    method: "POST",
    url: "https://flocity.id/api/admin/users/u1/impersonate",
    params: { ulid: "u1" },
  },
  {
    name: "auth/forgot-password POST",
    modulePath: "@/app/api/auth/forgot-password/route",
    method: "POST",
    url: "https://flocity.id/api/auth/forgot-password",
  },
  {
    name: "auth/reset-password POST",
    modulePath: "@/app/api/auth/reset-password/route",
    method: "POST",
    url: "https://flocity.id/api/auth/reset-password",
  },
  {
    name: "auth/verify-email POST",
    modulePath: "@/app/api/auth/verify-email/route",
    method: "POST",
    url: "https://flocity.id/api/auth/verify-email",
  },
  {
    name: "auth/resend-verification POST",
    modulePath: "@/app/api/auth/resend-verification/route",
    method: "POST",
    url: "https://flocity.id/api/auth/resend-verification",
  },

  // --- Laporan warga anonim -------------------------------------------
  {
    name: "public-services/[slug]/reports POST",
    modulePath: "@/app/api/public-services/[slug]/reports/route",
    method: "POST",
    url: "https://flocity.id/api/public-services/damkar/reports",
    params: { slug: "damkar" },
  },

  // --- Media galeri (Phase 1 + Phase 4 Tahap 4) -----------------------
  {
    name: "entities/[ulid]/media POST (upload)",
    modulePath: "@/app/api/entities/[ulid]/media/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/media",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/media DELETE (hapus foto)",
    modulePath: "@/app/api/entities/[ulid]/media/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/media",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/media/reorder PUT (urutkan)",
    modulePath: "@/app/api/entities/[ulid]/media/reorder/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/media/reorder",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/media/[mediaUlid] PUT (keterangan)",
    modulePath: "@/app/api/entities/[ulid]/media/[mediaUlid]/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/media/m1",
    params: { ulid: "e1", mediaUlid: "m1" },
  },

  // --- Katalog (Phase 4 Tahap 2) ---------------------------------------
  {
    name: "entities/[ulid]/catalog POST",
    modulePath: "@/app/api/entities/[ulid]/catalog/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/catalog",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/catalog/layout PUT",
    modulePath: "@/app/api/entities/[ulid]/catalog/layout/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/catalog/layout",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/description PUT",
    modulePath: "@/app/api/entities/[ulid]/description/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/description",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/description DELETE",
    modulePath: "@/app/api/entities/[ulid]/description/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/description",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/contact-form PUT",
    modulePath: "@/app/api/entities/[ulid]/contact-form/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/contact-form",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/hours PUT",
    modulePath: "@/app/api/entities/[ulid]/hours/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/hours",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/cta PUT",
    modulePath: "@/app/api/entities/[ulid]/cta/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/cta",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/cta DELETE",
    modulePath: "@/app/api/entities/[ulid]/cta/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/cta",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/pages POST",
    modulePath: "@/app/api/entities/[ulid]/pages/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/pages",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/pages/reorder PUT",
    modulePath: "@/app/api/entities/[ulid]/pages/reorder/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/pages/reorder",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/pages/[pageUlid] POST",
    modulePath: "@/app/api/entities/[ulid]/pages/[pageUlid]/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/pages/p1",
    params: { ulid: "e1", pageUlid: "p1" },
  },
  {
    name: "entities/[ulid]/pages/[pageUlid] DELETE",
    modulePath: "@/app/api/entities/[ulid]/pages/[pageUlid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/pages/p1",
    params: { ulid: "e1", pageUlid: "p1" },
  },
  {
    name: "entities/[ulid]/banners POST",
    modulePath: "@/app/api/entities/[ulid]/banners/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/banners",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/banners/[bannerUlid] POST",
    modulePath: "@/app/api/entities/[ulid]/banners/[bannerUlid]/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/banners/b1",
    params: { ulid: "e1", bannerUlid: "b1" },
  },
  {
    name: "entities/[ulid]/banners/[bannerUlid] DELETE",
    modulePath: "@/app/api/entities/[ulid]/banners/[bannerUlid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/banners/b1",
    params: { ulid: "e1", bannerUlid: "b1" },
  },
  {
    name: "entities/[ulid]/promo POST",
    modulePath: "@/app/api/entities/[ulid]/promo/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/promo",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/promo DELETE",
    modulePath: "@/app/api/entities/[ulid]/promo/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/promo",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/business-card POST",
    modulePath: "@/app/api/entities/[ulid]/business-card/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/business-card",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/business-card DELETE",
    modulePath: "@/app/api/entities/[ulid]/business-card/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/business-card",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/articles/layout PUT",
    modulePath: "@/app/api/entities/[ulid]/articles/layout/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/articles/layout",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/catalog/reorder PUT",
    modulePath: "@/app/api/entities/[ulid]/catalog/reorder/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/catalog/reorder",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/catalog/[itemUlid] PUT",
    modulePath: "@/app/api/entities/[ulid]/catalog/[itemUlid]/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/catalog/c1",
    params: { ulid: "e1", itemUlid: "c1" },
  },
  {
    name: "entities/[ulid]/catalog/[itemUlid] DELETE",
    modulePath: "@/app/api/entities/[ulid]/catalog/[itemUlid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/catalog/c1",
    params: { ulid: "e1", itemUlid: "c1" },
  },
  {
    name: "entities/[ulid]/catalog/[itemUlid]/image POST",
    modulePath: "@/app/api/entities/[ulid]/catalog/[itemUlid]/image/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/catalog/c1/image",
    params: { ulid: "e1", itemUlid: "c1" },
  },

  // --- Artikel (Phase 4 Tahap 3) ---------------------------------------
  {
    name: "entities/[ulid]/articles POST",
    modulePath: "@/app/api/entities/[ulid]/articles/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/articles",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/articles/[articleUlid] PUT",
    modulePath: "@/app/api/entities/[ulid]/articles/[articleUlid]/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/articles/a1",
    params: { ulid: "e1", articleUlid: "a1" },
  },
  {
    name: "entities/[ulid]/articles/[articleUlid] DELETE",
    modulePath: "@/app/api/entities/[ulid]/articles/[articleUlid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/articles/a1",
    params: { ulid: "e1", articleUlid: "a1" },
  },
  {
    name: "entities/[ulid]/articles/[articleUlid]/publish POST",
    modulePath: "@/app/api/entities/[ulid]/articles/[articleUlid]/publish/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/articles/a1/publish",
    params: { ulid: "e1", articleUlid: "a1" },
  },
  {
    name: "entities/[ulid]/articles/[articleUlid]/unpublish POST",
    modulePath: "@/app/api/entities/[ulid]/articles/[articleUlid]/unpublish/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/articles/a1/unpublish",
    params: { ulid: "e1", articleUlid: "a1" },
  },
  {
    name: "entities/[ulid]/articles/[articleUlid]/image POST",
    modulePath: "@/app/api/entities/[ulid]/articles/[articleUlid]/image/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/articles/a1/image",
    params: { ulid: "e1", articleUlid: "a1" },
  },

  // --- Formulir (Phase 4 Tahap 5) --------------------------------------
  {
    name: "entities/[ulid]/forms POST",
    modulePath: "@/app/api/entities/[ulid]/forms/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/forms",
    params: { ulid: "e1" },
  },
  {
    name: "entities/[ulid]/forms/[formUlid] PUT",
    modulePath: "@/app/api/entities/[ulid]/forms/[formUlid]/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/forms/f1",
    params: { ulid: "e1", formUlid: "f1" },
  },
  {
    name: "entities/[ulid]/forms/[formUlid] DELETE",
    modulePath: "@/app/api/entities/[ulid]/forms/[formUlid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/forms/f1",
    params: { ulid: "e1", formUlid: "f1" },
  },
  {
    name: "entities/[ulid]/forms/[formUlid]/fields PUT",
    modulePath: "@/app/api/entities/[ulid]/forms/[formUlid]/fields/route",
    method: "PUT",
    url: "https://flocity.id/api/entities/e1/forms/f1/fields",
    params: { ulid: "e1", formUlid: "f1" },
  },
  {
    name: "entities/[ulid]/forms/[formUlid]/submissions DELETE (hapus massal)",
    modulePath: "@/app/api/entities/[ulid]/forms/[formUlid]/submissions/route",
    method: "DELETE",
    url: "https://flocity.id/api/entities/e1/forms/f1/submissions",
    params: { ulid: "e1", formUlid: "f1" },
  },
  {
    name: "entities/[ulid]/forms/[formUlid]/submissions/export POST (ekspor CSV)",
    modulePath: "@/app/api/entities/[ulid]/forms/[formUlid]/submissions/export/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/forms/f1/submissions/export",
    params: { ulid: "e1", formUlid: "f1" },
  },
  {
    name: "submissions/[ulid] DELETE (hapus satu kiriman)",
    modulePath: "@/app/api/submissions/[ulid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/submissions/s1",
    params: { ulid: "s1" },
  },
  {
    name: "public-forms/[slug]/[formSlug] POST (kiriman warga anonim)",
    modulePath: "@/app/api/public-forms/[slug]/[formSlug]/route",
    method: "POST",
    url: "https://flocity.id/api/public-forms/warung/pesan",
    params: { slug: "warung", formSlug: "pesan" },
  },

  // --- Analitik (Phase 4 Tahap 6) ---------------------------------------
  {
    name: "events POST (pencatatan kunjungan)",
    modulePath: "@/app/api/events/route",
    method: "POST",
    url: "https://flocity.id/api/events",
  },

  // --- Iklan admin (Phase 4 Tahap 7) -------------------------------------
  // Hanya unggah banner yang berupa Route Handler; CRUD, publikasi, dan
  // jeda iklan/pengiklan adalah Server Action (gerbang Origin bawaan Next.js,
  // sama dengan seluruh halaman `/admin`).
  {
    name: "admin/advertisements/[ulid]/image POST (banner iklan)",
    modulePath: "@/app/api/admin/advertisements/[ulid]/image/route",
    method: "POST",
    url: "https://flocity.id/api/admin/advertisements/ad1/image",
    params: { ulid: "ad1" },
  },
  {
    name: "admin/settings/branding/[asset] POST (unggah logo/favicon)",
    modulePath: "@/app/api/admin/settings/branding/[asset]/route",
    method: "POST",
    url: "https://flocity.id/api/admin/settings/branding/logo",
    params: { asset: "logo" },
  },
  {
    name: "admin/settings/branding/[asset] DELETE (kembalikan bawaan)",
    modulePath: "@/app/api/admin/settings/branding/[asset]/route",
    method: "DELETE",
    url: "https://flocity.id/api/admin/settings/branding/favicon",
    params: { asset: "favicon" },
  },

  // --- Undangan pengelola (sisi yang diundang) ---------------------------
  {
    name: "invitations/[ulid]/accept POST (terima undangan)",
    modulePath: "@/app/api/invitations/[ulid]/accept/route",
    method: "POST",
    url: "https://flocity.id/api/invitations/i1/accept",
    params: { ulid: "i1" },
  },
  {
    name: "invitations/[ulid] DELETE (tolak undangan)",
    modulePath: "@/app/api/invitations/[ulid]/route",
    method: "DELETE",
    url: "https://flocity.id/api/invitations/i1",
    params: { ulid: "i1" },
  },

  {
    name: "invitation-links/[token]/complete POST (akun baru buat kata sandi)",
    modulePath: "@/app/api/invitation-links/[token]/complete/route",
    method: "POST",
    url: "https://flocity.id/api/invitation-links/t1/complete",
    params: { token: "t1" },
  },
  {
    name: "invitation-links/[token]/accept POST (akun lama terima lewat tautan)",
    modulePath: "@/app/api/invitation-links/[token]/accept/route",
    method: "POST",
    url: "https://flocity.id/api/invitation-links/t1/accept",
    params: { token: "t1" },
  },
  {
    name: "account/initial-password POST (ganti kata sandi awal)",
    modulePath: "@/app/api/account/initial-password/route",
    method: "POST",
    url: "https://flocity.id/api/account/initial-password",
  },

  {
    name: "account/email PUT (ganti email yang belum dikonfirmasi)",
    modulePath: "@/app/api/account/email/route",
    method: "PUT",
    url: "https://flocity.id/api/account/email",
  },

  // --- Checkout (Phase 2) -----------------------------------------------
  {
    name: "invoices/[ulid]/payment POST (ganti metode bayar)",
    modulePath: "@/app/api/invoices/[ulid]/payment/route",
    method: "POST",
    url: "https://flocity.id/api/invoices/i1/payment",
    params: { ulid: "i1" },
  },
  {
    name: "entities/[ulid]/checkout POST",
    modulePath: "@/app/api/entities/[ulid]/checkout/route",
    method: "POST",
    url: "https://flocity.id/api/entities/e1/checkout",
    params: { ulid: "e1" },
  },
];
