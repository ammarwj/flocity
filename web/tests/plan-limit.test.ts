import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { ArticleManager } from "@/components/dashboard/article-manager";
import { CatalogManager } from "@/components/dashboard/catalog-manager";
import { cheapestUpgrade } from "@/lib/plan-upgrade";
import type { CatalogItem, PublicPlan } from "@/lib/api/types";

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

const upgrade = { name: "Paket X", limit: 20, priceMonthly: 50000 };

function catalog(limit: number, items: CatalogItem[] = [], canManage = true) {
  return renderToStaticMarkup(
    createElement(CatalogManager, { ulid: "e", initialItems: items, canManage, limit, planName: "Free", upgrade })
  );
}

function articles(limit: number) {
  return renderToStaticMarkup(
    createElement(ArticleManager, {
      ulid: "e", initialArticles: [], canManage: true, limit, planName: "Free", upgrade,
      categorySlug: null, entitySlug: "e",
    })
  );
}

describe("cheapestUpgrade", () => {
  const plans = [plan("Mahal", 100000, 100), plan("Free", 0, 50), plan("Sedang", 50000, 20), plan("Mati", 20000, 20, false)];

  it("memilih paket berbayar termurah yang benar-benar menaikkan batas", () => {
    expect(cheapestUpgrade(plans, "catalog_max_items", 0, "catalog")?.name).toBe("Sedang");
    expect(cheapestUpgrade(plans, "catalog_max_items", 20, "catalog")?.name).toBe("Mahal");
    expect(cheapestUpgrade(plans, "catalog_max_items", 100, "catalog")).toBeNull();
  });
});

describe("batas paket diberitahukan sebelum formulir dibuka", () => {
  it("katalog: paket tanpa katalog vs paket dengan katalog", () => {
    const without = catalog(0);
    expect(without).toContain("Katalog tidak termasuk paket Free");
    expect(without).toContain("/dashboard/entitas/e/langganan");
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
    expect(html).not.toContain("Tingkatkan paket");
  });

  it("artikel: paket tanpa artikel vs paket dengan artikel", () => {
    expect(articles(0)).toContain("Artikel tidak termasuk paket Free");
    expect(articles(0)).not.toContain("Tulis artikel");
    expect(articles(10)).toContain("Tulis artikel");
  });
});
