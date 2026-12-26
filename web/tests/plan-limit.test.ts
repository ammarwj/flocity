import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { ArticleManager } from "@/components/dashboard/article-manager";
import { BannerManager } from "@/components/dashboard/banner-manager";
import { CustomCtaForm } from "@/components/dashboard/custom-cta-form";
import { EditProfileForm } from "@/components/dashboard/edit-profile-form";
import { FullDescriptionForm } from "@/components/dashboard/full-description-form";
import { PageManager } from "@/components/dashboard/page-manager";
import { PromoForm } from "@/components/dashboard/promo-form";
import { BrandMediaManager } from "@/components/dashboard/brand-media-manager";
import { FormDesigner } from "@/components/dashboard/form-designer";
import { BusinessCardEditor } from "@/components/dashboard/business-card-editor";
import { CARD_FIELDS, type BusinessCard, type CardFieldKey, type CardFieldLimit } from "@/lib/business-card";
import { CatalogManager } from "@/components/dashboard/catalog-manager";
import { ContactFormCard } from "@/components/dashboard/contact-form-card";
import { FormsManager } from "@/components/dashboard/forms-manager";
import { GalleryManager } from "@/components/dashboard/gallery-manager";
import { plansWithFeature, upgradePlans, type PlanOffer } from "@/lib/plan-upgrade";
import type { CatalogItem, CheckoutQuote, EntityDashboard, EntityForm, PublicPlan } from "@/lib/api/types";

vi.mock("@/app/dashboard/entitas/[ulid]/profil/actions", () => ({ updateProfileAction: async () => ({}) }));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh() {}, push() {} }) }));

function plan(name: string, price: number, items: number, catalog = true): PublicPlan {
  return {
    id: name,
    slug: name,
    name,
    description: null,
    price_monthly: price,
    price_yearly: null,
    is_default: price === 0,
    sort_order: 0,
    features: [
      { key: "catalog", name: "Katalog", type: "boolean", unit: null, value: null, enabled: catalog },
      { key: "catalog_max_items", name: "Item", type: "limit", unit: null, value: items, enabled: true },
    ],
  };
}

const item: CatalogItem = {
  id: "a",
  type: "product",
  name: "Nasi ayam",
  description: null,
  price: 25000,
  price_note: null,
  is_available: true,
  cta: null,
  image: null,
  sort_order: 0,
} as CatalogItem;

const quote = (slug: string): CheckoutQuote => ({
  plan: { id: slug, slug, name: slug },
  billing_period: "monthly",
  list_price: 50000,
  credit_amount: 0,
  credit_description: null,
  discount_amount: 0,
  discount_error: null,
  amount_due: 50000,
  is_upgrade: true,
  available: true,
  requires_payment: true,
});

const offer: PlanOffer = {
  plans: [
    { slug: "paket-x", name: "Paket X", description: null, limit: 20, priceMonthly: 50000 },
    { slug: "paket-y", name: "Paket Y", description: null, limit: 100, priceMonthly: 100000 },
  ],
  quotes: [quote("kecil"), quote("paket-x"), quote("paket-y")],
  access: "ok",
};

function catalog(limit: number, items: CatalogItem[] = [], canManage = true, planOffer = offer) {
  return renderToStaticMarkup(
    createElement(CatalogManager, { ulid: "e", initialItems: items, canManage, limit, planName: "Free", offer: planOffer })
  );
}

function articles(limit: number) {
  return renderToStaticMarkup(
    createElement(ArticleManager, {
      ulid: "e", initialArticles: [], canManage: true, limit, planName: "Free", offer,
      categorySlug: null, entitySlug: "e",
    })
  );
}

describe("paket yang membuka fitur", () => {
  const plans = [plan("Mahal", 100000, 100), plan("Free", 0, 50), plan("Sedang", 50000, 20), plan("Mati", 20000, 20, false)];

  it("hanya paket berbayar yang benar-benar menaikkan batas, termurah dulu", () => {
    expect(upgradePlans(plans, "catalog_max_items", 20, "catalog").map((p) => p.name)).toEqual(["Mahal"]);
    expect(upgradePlans(plans, "catalog_max_items", 100, "catalog")).toEqual([]);
    expect(upgradePlans(plans, "catalog_max_items", 0, "catalog").map((p) => p.name)).toEqual(["Sedang", "Mahal"]);
  });

  it("fitur nyala/mati: yang mati dan yang gratis tidak ikut", () => {
    expect(plansWithFeature(plans, "catalog").map((p) => p.name)).toEqual(["Sedang", "Mahal"]);
    expect(plansWithFeature(plans, "tidak_ada")).toEqual([]);
  });
});

describe("batas paket diberitahukan sebelum formulir dibuka", () => {
  it("katalog: paket tanpa katalog vs paket dengan katalog", () => {
    const without = catalog(0);
    expect(without).toContain("Katalog tidak termasuk paket Free");
    // Semua paket yang membuka katalog disebut, bukan hanya yang termurah.
    expect(without).toContain("Paket X");
    expect(without).toContain("Paket Y");
    expect(without).toContain("Pilih paket");
    expect(without).not.toContain("Tambah item");

    const withCatalog = catalog(20);
    expect(withCatalog).toContain("Tambah item pertama");
    expect(withCatalog).not.toContain("tidak termasuk");
  });

  it("katalog penuh: tidak bisa tambah, tetapi tetap bisa ubah dan hapus", () => {
    const full = catalog(1, [item]);
    expect(full).not.toContain("Tambah item");
    expect(full).toContain("sudah terpakai");
    expect(full).toContain("Hapus Nasi ayam");
    expect(catalog(2, [item])).toContain("Tambah item");
  });

  it("tanpa izin: tidak ada tombol tulis maupun ajakan paket", () => {
    const html = catalog(1, [item], false);
    expect(html).toContain("tidak berhak");
    expect(html).not.toContain("Hapus Nasi ayam");
    expect(html).not.toContain("Pilih paket");
  });

  it("tanpa izin membeli paket vs harga gagal dibaca", () => {
    const forbidden = catalog(0, [], true, { ...offer, quotes: [], access: "forbidden" });
    expect(forbidden).toContain("Minta pemilik entitas");
    expect(forbidden).not.toContain("<button");
    expect(forbidden).not.toContain("/langganan");

    const unavailable = catalog(0, [], true, { ...offer, quotes: [], access: "unavailable" });
    expect(unavailable).toContain("/dashboard/entitas/e/langganan");
    expect(unavailable).not.toContain("Minta pemilik entitas");
  });

  it("artikel: paket tanpa artikel vs paket dengan artikel", () => {
    expect(articles(0)).toContain("Artikel tidak termasuk paket Free");
    expect(articles(0)).not.toContain("Tulis artikel");
    expect(articles(10)).toContain("Tulis artikel");
  });

  const entity = (over: Partial<EntityDashboard>) =>
    ({ id: "e", plan: { slug: "free", name: "Free" }, can_manage_forms: true, can_upload_photo: true, gallery: [], ...over }) as EntityDashboard;

  it("formulir buatan sendiri: tidak termasuk vs penuh vs masih ada jatah", () => {
    const forms = (limit: number, used: number) =>
      renderToStaticMarkup(
        createElement(FormsManager, { entity: entity({ forms_limit: limit, forms_used: used }), forms: [], offer })
      );
    expect(forms(0, 0)).toContain("Formulir buatan sendiri tidak termasuk paket Free");
    expect(forms(0, 0)).toContain("Pilih paket");
    expect(forms(1, 1)).toContain("Jatah 1 formulir di paket ini sudah terpakai");
    expect(forms(5, 1)).not.toContain("Pilih paket");
    expect(forms(5, 1)).toContain("Buat formulir");
  });

  it("formulir kontak: tanpa jumlah, karena fiturnya nyala atau mati", () => {
    const contact = (has: boolean) =>
      renderToStaticMarkup(
        createElement(ContactFormCard, {
          entity: entity({ has_contact_form: has }),
          offer: { ...offer, plans: offer.plans.map((p) => ({ ...p, limit: null })) },
        })
      );
    expect(contact(false)).toContain("Formulir kontak tidak termasuk paket Free");
    expect(contact(false)).toContain("Pilih paket");
    expect(contact(false)).not.toContain("sampai");
    expect(contact(true)).not.toContain("Pilih paket");
  });

  it("galeri: ajakan saat masih ada jatah vs saat penuh", () => {
    const gallery = (used: number) =>
      renderToStaticMarkup(
        createElement(GalleryManager, { entity: entity({ gallery_limit: 3, gallery_used: used }), offer })
      );
    expect(gallery(0)).toContain("Butuh lebih banyak foto?");
    expect(gallery(0)).toContain("Pilih foto");
    expect(gallery(3)).toContain("Jatah 3 foto di paket ini sudah terpakai");
    expect(gallery(3)).not.toContain("Pilih foto");
    expect(gallery(3)).toContain("Pilih paket");
  });

  it("kartu nama: paket tanpa vs dengan, dan kartu yang sudah tersimpan", () => {
    const field = { show: false, text: null, x: 0, y: 0, size: 10 };
    const limit = { max_length: null, min_size: 1, max_size: 99 };
    const each = <T,>(value: T) => Object.fromEntries(CARD_FIELDS.map(({ key }) => [key, value])) as Record<CardFieldKey, T>;
    const editor = (enabled: boolean, saved: boolean) =>
      renderToStaticMarkup(
        createElement(BusinessCardEditor, {
          ulid: "e",
          initial: { design: "terang", saved, fields: each(field), text_color: "#000000", logo_url: null, image_url: null, slug: "e" } as unknown as BusinessCard,
          enabled,
          limits: each(limit) as unknown as Record<CardFieldKey, CardFieldLimit>,
          planName: "Free",
          offer: { ...offer, plans: offer.plans.map((p) => ({ ...p, limit: null })) },
        })
      );
    expect(editor(false, false)).toContain("Kartu nama tidak termasuk paket Free");
    expect(editor(false, false)).toContain("Pilih paket");
    expect(editor(false, false)).not.toContain("tetap tersimpan");
    expect(editor(false, true)).toContain("tetap tersimpan");
    expect(editor(false, true)).toContain("Hapus kartu");
    expect(editor(true, true)).not.toContain("Pilih paket");
    expect(editor(true, true)).toContain("Unduh kartu");
  });

  it("cover khusus: paket tanpa vs dengan, dan cover yang sudah tersimpan", () => {
    const cover = (allowed: boolean, saved: boolean) =>
      renderToStaticMarkup(
        createElement(BrandMediaManager, {
          entity: entity({
            name: "Entitas",
            can_manage_media: true,
            can_upload_cover: allowed,
            cover: saved ? ({ id: "c", url: null } as unknown as EntityDashboard["cover"]) : null,
          }),
          coverOffer: { ...offer, plans: offer.plans.map((p) => ({ ...p, limit: null })) },
        })
      );
    expect(cover(false, false)).toContain("Tidak termasuk paket Free.");
    expect(cover(false, false)).toContain("Ada di Paket X dan Paket Y, mulai Rp50.000 per bulan.");
    expect(cover(false, false)).toContain("Pilih paket");
    expect(cover(false, false)).not.toContain("tetap tersimpan");
    expect(cover(false, true)).toContain("tetap tersimpan");
    expect(cover(true, false)).not.toContain("Pilih paket");
    expect(cover(true, false)).toContain("Tambah cover");
  });

  it("perancang formulir: jatah isian habis vs masih ada", () => {
    const form = {
      id: "f", name: "Pesanan", description: null, success_message: null, is_active: true, can_edit: true, submissions_count: 0,
      fields: [{ id: "i", type: "text", label: "Nama", help_text: null, is_required: true, options: null }],
    } as unknown as EntityForm;
    const designer = (limit: number) =>
      renderToStaticMarkup(createElement(FormDesigner, { entity: entity({ form_fields_limit: limit }), form, offer }));
    expect(designer(1)).toContain("Jatah 1 isian di paket ini sudah terpakai");
    expect(designer(1)).toContain("Pilih paket");
    expect(designer(1)).not.toContain("Tambah isian");
    expect(designer(5)).not.toContain("Pilih paket");
    expect(designer(5)).toContain("Tambah isian");
    expect(designer(0)).toContain("Perancang formulir tidak termasuk paket Free");
  });

  it("tiga isian profil: paket tanpa vs dengan, dan isi yang sudah tersimpan", () => {
    const onOff = { ...offer, plans: offer.plans.map((p) => ({ ...p, limit: null })) };
    const cases = [
      { Form: FullDescriptionForm, name: "Deskripsi lengkap", flag: "can_set_full_description", saved: { full_description: "<p>a</p>" } },
      { Form: CustomCtaForm, name: "Tombol khusus", flag: "can_set_custom_cta", saved: { custom_cta: { label: "Pesan", url: "https://a.id" } } },
      { Form: PromoForm, name: "Banner promo", flag: "can_set_promo", saved: { promo: { title: "Diskon", url: null, starts_on: "2026-01-01", ends_on: "2026-01-02", phase: "ended", image: null } } },
    ];
    for (const { Form, name, flag, saved } of cases) {
      const html = (over: object) =>
        renderToStaticMarkup(createElement(Form, { entity: entity(over as Partial<EntityDashboard>), offer: onOff }));
      expect(html({ [flag]: false })).toContain("Tidak termasuk paket Free.");
      // Ringkas: nama modul cukup sekali, sebagai judul bagiannya.
      expect(html({ [flag]: false }).split(name)).toHaveLength(2);
      expect(html({ [flag]: false })).toContain("Pilih paket");
      expect(html({ [flag]: false })).not.toContain("tetap tersimpan");
      expect(html({ [flag]: false, ...saved })).toContain("tetap tersimpan");
      expect(html({ [flag]: false, ...saved })).toContain("Hapus");
      expect(html({ [flag]: true })).not.toContain("Pilih paket");
    }
  });

  it("kategori tambahan: satu kategori vs jatah lebih vs tersembunyi karena paket turun", () => {
    const profile = (limit: number, extra: EntityDashboard["extra_categories"]) =>
      renderToStaticMarkup(
        createElement(EditProfileForm, {
          entity: entity({ name: "E", extra_categories: extra, extra_categories_limit: limit }),
          categories: [],
          categoryOffer: offer,
        })
      );
    expect(profile(0, [])).toContain("hanya mencakup satu kategori.");
    expect(profile(0, [])).toContain("Jatah lebih besar ada di Paket X dan Paket Y");
    // Di dalam form profil: tombol modal tidak boleh ikut mengirim formulir.
    expect(profile(0, [])).toMatch(/<button[^>]*type="button"[^>]*>Pilih paket/);
    expect(profile(2, [])).not.toContain("Pilih paket");
    expect(profile(0, [{ slug: "a", name: "Olahraga", is_public: false }])).toContain("Tidak tampil di paket ini: Olahraga");
  });

  it("sub halaman dan banner sponsor: paket tanpa vs dengan vs penuh", () => {
    const pages = (enabled: boolean) =>
      renderToStaticMarkup(
        createElement(PageManager, { ulid: "e", initialPages: [], enabled, max: 10, publicBase: null, planName: "Free", offer })
      );
    expect(pages(false)).toContain("Halaman tambahan tidak termasuk paket Free");
    expect(pages(false)).toContain("Pilih paket");
    expect(pages(true)).not.toContain("Pilih paket");

    const banners = (limit: number, used: number) =>
      renderToStaticMarkup(createElement(BannerManager, { ulid: "e", banners: [], limit, used, planName: "Free", offer }));
    expect(banners(0, 0)).toContain("Banner sponsor tidak termasuk paket Free");
    expect(banners(1, 1)).toContain("Jatah 1 banner di paket ini sudah terpakai");
    expect(banners(3, 1)).not.toContain("Pilih paket");
    expect(banners(3, 1)).toContain("Tambah banner");
  });
});
