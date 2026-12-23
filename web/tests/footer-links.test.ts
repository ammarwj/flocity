import { describe, expect, it } from "vitest";
import { footerLinkHref, footerLinkText, groupFooterLinks } from "@/lib/footer-links";
import type { FooterLink } from "@/lib/api/types";

function link(type: FooterLink["type"], value: string, label: string | null = null): FooterLink {
  return { ulid: `${type}-${value}`, type, value, label };
}

describe("footerLinkHref", () => {
  // Pembanding: jenis yang sama, nilai aman vs tidak aman. API sudah
  // menolak yang kedua, tapi footer tidak boleh bergantung pada itu saja.
  it("hanya meloloskan https untuk akun sosial dan tautan lain", () => {
    expect(footerLinkHref(link("instagram", "https://instagram.com/flocity"))).toBe("https://instagram.com/flocity");
    expect(footerLinkHref(link("instagram", "javascript:alert(1)"))).toBeNull();
    expect(footerLinkHref(link("link", "https://floevent.id"))).toBe("https://floevent.id");
    expect(footerLinkHref(link("link", "data:text/html,x"))).toBeNull();
  });

  it("membentuk wa.me, tel:, dan mailto: dari nilai mentah; alamat tanpa tautan", () => {
    expect(footerLinkHref(link("whatsapp", "+62 812-3456-7890"))).toBe("https://wa.me/6281234567890");
    expect(footerLinkHref(link("phone", "0380 123456"))).toBe("tel:0380123456");
    expect(footerLinkHref(link("email", "halo@flocity.id"))).toBe("mailto:halo@flocity.id");
    expect(footerLinkHref(link("address", "Jl. El Tari, Kupang"))).toBeNull();
  });
});

describe("groupFooterLinks", () => {
  it("memisahkan tiga tempat di footer dan menjaga urutan dari server", () => {
    const grouped = groupFooterLinks([
      link("youtube", "https://youtube.com/@flocity"),
      link("email", "halo@flocity.id"),
      link("instagram", "https://instagram.com/flocity"),
      link("address", "Kupang"),
      link("link", "https://floevent.id", "Flo Event"),
    ]);

    expect(grouped.social.map((item) => item.type)).toEqual(["youtube", "instagram"]);
    expect(grouped.contact.map((item) => item.type)).toEqual(["email", "address"]);
    expect(grouped.other.map((item) => item.label)).toEqual(["Flo Event"]);
  });

  it("membuang tautan yang tidak aman, bukan merendernya sebagai teks", () => {
    const grouped = groupFooterLinks([
      link("instagram", "https://instagram.com/flocity"),
      link("facebook", "facebook.com/tanpa-skema"),
      link("link", "javascript:alert(1)", "Jebakan"),
    ]);

    expect(grouped.social).toHaveLength(1);
    expect(grouped.other).toHaveLength(0);
  });
});

describe("footerLinkText", () => {
  it("memakai label kalau ada, kalau tidak nilainya tanpa skema untuk tautan lain", () => {
    expect(footerLinkText(link("email", "halo@flocity.id", "Layanan pelanggan"))).toBe("Layanan pelanggan");
    expect(footerLinkText(link("link", "https://www.floevent.id/"))).toBe("floevent.id");
    expect(footerLinkText(link("phone", "0380 123456"))).toBe("0380 123456");
  });
});
