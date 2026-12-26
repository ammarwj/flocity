import { describe, expect, it } from "vitest";
import { entityPreview, entityPreviewImages } from "@/lib/og/entity-preview";
import { facebookShareHref, whatsappShareHref } from "@/lib/share";

const entity = {
  name: "Rumah Kopi Bajawa",
  slug: "rumah-kopi-bajawa",
  category: { slug: "bisnis-dan-umkm", name: "Bisnis dan UMKM", tint: "#004AAD" },
  logo: { url: "https://cdn.test/logo.webp", width: 512, height: 512 },
  cover: null,
  location: { address: null, province: "Nusa Tenggara Timur", regency: "Kota Kupang", district: null, village: null },
} as unknown as Parameters<typeof entityPreview>[0];

describe("gambar pratinjau", () => {
  it("menyebut kota, lalu provinsi, lalu kategori saja", () => {
    expect(entityPreview(entity).caption).toBe("Bisnis dan UMKM di Kota Kupang");
    expect(entityPreview({ ...entity, location: { ...entity.location!, regency: null } }).caption).toBe(
      "Bisnis dan UMKM di Nusa Tenggara Timur"
    );
    expect(entityPreview({ ...entity, location: null }).caption).toBe("Bisnis dan UMKM");
  });

  it("alamatnya sama selama isinya sama, dan berubah saat logonya diganti", () => {
    const [before] = entityPreviewImages(entity);
    const [same] = entityPreviewImages({ ...entity });
    const [after] = entityPreviewImages({ ...entity, logo: { ...entity.logo!, url: "https://cdn.test/baru.webp" } });
    expect(before.url).toMatch(/^\/bisnis-dan-umkm\/rumah-kopi-bajawa\/pratinjau\.jpg\?v=[0-9a-f]{10}$/);
    expect(same.url).toBe(before.url);
    expect(after.url).not.toBe(before.url);
  });
});

describe("tautan bagikan", () => {
  it("nama dan alamat utuh walau berisi & dan #", () => {
    const url = "https://flocity.id/bisnis/kopi?a=1&b=2";
    const wa = new URL(whatsappShareHref("Kopi & Teh #1", url));
    expect(wa.searchParams.get("text")).toBe(`Kopi & Teh #1\n${url}`);
    expect(new URL(facebookShareHref(url)).searchParams.get("u")).toBe(url);
  });
});
