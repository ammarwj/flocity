import { mkdirSync, writeFileSync } from "node:fs";
import sharp from "sharp";
import { beforeAll, beforeEach, describe, expect, test, vi } from "vitest";
import { GET } from "@/app/api/entities/[ulid]/business-card/download/route";
import { CARD_FIELDS, cardFormData, type BusinessCard, type CardDesign, type CardFields } from "@/lib/business-card";

vi.mock("@/lib/auth/session", () => ({ readAccessToken: async () => "token" }));

const R2 = "https://r2.test";
const QR = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="400" height="400" fill="#fff"/><path d="M40 40h120v120h-120zM240 40h120v120h-120zM40 240h120v120h-120z"/></svg>';

const SHORT = {
  name: "Maria Jannah",
  role: "Pemilik",
  business: "Rumah Kopi Bajawa",
  phone: "0812 3456 7890",
  email: "halo@kopibajawa.id",
  website: "flocity.id/bisnis-dan-umkm/rumah-kopi-bajawa",
  address: "Jl. El Tari No. 12, Kota Kupang",
};
/** Setiap isian di batas panjangnya. */
const LONG = {
  name: "Maria Magdalena Kusumawardhani Prasetyo",
  role: "Kepala Bidang Hubungan Masyarakat Daerah",
  business: "Yayasan Pendidikan dan Kebudayaan Nusantara Timur Sejahtera",
  phone: "+62 812 3456 7890 / 0380 12345",
  email: "hubungan.masyarakat@yayasanpendidikannusantara-sejahtera.id",
  website: "flocity.id/yayasan-dan-sosial/yayasan-pendidikan-dan-kebudayaan-nusantara-timur",
  address: "Jl. Jenderal Soeharto No. 125, Kelurahan Naikoten Satu, Kecamatan Kota Raja, Kota Kupang, NTT 85111",
};
const AT: Record<string, [number, number, number]> = {
  name: [60, 200, 50], role: [60, 264, 26], business: [60, 60, 34], phone: [60, 340, 24], email: [60, 376, 24],
  website: [60, 412, 24], address: [60, 448, 24], logo: [730, 50, 110], qr: [690, 340, 150],
};

function card(design: CardDesign, texts: Record<string, string> = SHORT, hidden: string[] = []): BusinessCard {
  const fields = Object.fromEntries(
    CARD_FIELDS.map(({ key }) => [
      key,
      { text: texts[key] ?? null, show: !hidden.includes(key), x: AT[key][0], y: AT[key][1], size: AT[key][2] },
    ])
  ) as CardFields;
  return {
    saved: true, design, text_color: "#7A1F1F", fields, slug: "rumah-kopi-bajawa",
    logo_url: `${R2}/logo.webp`, image_url: design === "custom" ? `${R2}/latar.webp` : null,
  };
}

let logo: Uint8Array<ArrayBuffer>;
let background: Uint8Array<ArrayBuffer>;

beforeAll(async () => {
  const flat = async (width: number, height: number, color: string) =>
    Uint8Array.from(await sharp({ create: { width, height, channels: 3, background: color } }).webp().toBuffer());
  logo = await flat(512, 512, "#C73A4B");
  background = await flat(1800, 1100, "#FFE3A8");
  process.env.NEXT_PUBLIC_R2_HOSTNAME = "r2.test";
});

let requested: string[] = [];
beforeEach(() => {
  requested = [];
});

function serve(data: BusinessCard, options: { enabled?: boolean; status?: number; logoMissing?: boolean } = {}) {
  vi.stubGlobal("fetch", vi.fn(async (input: string | URL | Request) => {
    const url = String(input instanceof Request ? input.url : input);
    requested.push(url);
    if (url.endsWith("/business-card")) {
      return Response.json({ data, meta: { enabled: options.enabled ?? true, fields: {} } }, { status: options.status ?? 200 });
    }
    if (url.endsWith("/qr")) return new Response(QR);
    if (url === `${R2}/logo.webp`) return options.logoMissing ? new Response(null, { status: 404 }) : new Response(logo);
    if (url === `${R2}/latar.webp`) return new Response(background);
    throw new Error(`Permintaan tak terduga: ${url}`);
  }));
  return GET(new Request("https://flocity.id/api/entities/e1/business-card/download"), {
    params: Promise.resolve({ ulid: "e1" }),
  });
}

async function png(res: Response, name: string) {
  expect(res.status).toBe(200);
  const bytes = Buffer.from(await res.arrayBuffer());
  // Untuk diperiksa mata: `KARTU_DIR=/folder bun run test business-card`.
  if (process.env.KARTU_DIR) {
    mkdirSync(process.env.KARTU_DIR, { recursive: true });
    writeFileSync(`${process.env.KARTU_DIR}/${name}.png`, bytes);
  }
  return bytes;
}

async function pixel(bytes: Buffer, left: number, top: number) {
  const raw = await sharp(bytes).extract({ left, top, width: 1, height: 1 }).removeAlpha().raw().toBuffer();
  return [...raw];
}

describe("unduh kartu nama", () => {
  test("berkasnya seukuran kartu 90 x 55 mm, siap cetak", async () => {
    const res = await serve(card("terang"));
    expect(res.headers.get("content-disposition")).toBe('attachment; filename="kartu-nama-rumah-kopi-bajawa.png"');
    const meta = await sharp(await png(res, "terang")).metadata();
    expect([meta.format, meta.width, meta.height]).toEqual(["png", 2160, 1320]);
    expect((meta.width! / meta.density!) * 25.4).toBeCloseTo(90, 0);
  });

  test("tiap desain punya latarnya sendiri, dan desain sendiri memakai gambar unggahan", async () => {
    const corner = async (design: CardDesign) => pixel(await png(await serve(card(design)), design), 8, 8);
    expect(await corner("terang")).toEqual([255, 255, 255]);
    expect(await corner("blok")).toEqual([0, 74, 173]);
    expect(await corner("nusantara")).toEqual([6, 43, 102]);
    const [r, g, b] = await corner("custom");
    expect([Math.abs(r - 255) < 4, Math.abs(g - 227) < 4, Math.abs(b - 168) < 4]).toEqual([true, true, true]);
  });

  test("logo dan QR benar-benar tergambar di setiap desain", async () => {
    // Titik tengah logo dan titik di dalam penanda QR, dalam satuan kartu.
    const at: Record<CardDesign, { logo: [number, number]; qr: [number, number] }> = {
      terang: { logo: [96, 94], qr: [694 + 30, 344 + 30] },
      blok: { logo: [125, 125], qr: [50 + 30, 320 + 30] },
      nusantara: { logo: [799, 101], qr: [694 + 30, 344 + 30] },
      custom: { logo: [785, 105], qr: [690 + 30, 340 + 30] },
    };
    for (const design of ["terang", "blok", "nusantara", "custom"] as const) {
      const bytes = await png(await serve(card(design)), design);
      const point = ([x, y]: [number, number]) => pixel(bytes, Math.round(x * 2.4), Math.round(y * 2.4));
      const [r, g] = await point(at[design].logo);
      expect([Math.abs(r - 199) < 5, Math.abs(g - 58) < 5], `logo ${design}`).toEqual([true, true]);
      expect(await point(at[design].qr), `QR ${design}`).toEqual([0, 0, 0]);
    }
  });

  test("isian yang disembunyikan tidak tergambar; QR yang disembunyikan tidak diambil", async () => {
    const all = await png(await serve(card("custom")), "custom");
    // Pojok kotak penanda QR di letak yang tersimpan: (690 + 20, 340 + 20) x 2.4.
    expect(await pixel(all, 1704, 864)).toEqual([0, 0, 0]);
    requested = [];
    const none = await png(await serve(card("custom", SHORT, ["qr", "logo"])), "custom-tanpa-qr");
    expect((await pixel(none, 1704, 864))[0]).toBeGreaterThan(250);
    expect(requested.filter((url) => url.endsWith("/qr") || url.endsWith("logo.webp"))).toEqual([]);
  });

  test("isian terpanjang tetap menghasilkan kartu", async () => {
    for (const design of ["terang", "blok", "nusantara", "custom"] as const) {
      await png(await serve(card(design, LONG)), `${design}-panjang`);
    }
  });

  test("ditolak tanpa paket atau tanpa izin, dan gagal kalau logonya hilang", async () => {
    expect((await serve(card("terang"), { enabled: false })).status).toBe(403);
    expect(requested).toHaveLength(1);
    expect((await serve(card("terang"), { status: 403 })).status).toBe(403);
    expect((await serve(card("terang"), { logoMissing: true })).status).toBe(502);
  });
});

test("badan simpan: teks tidak ikut untuk logo dan QR, nilai lain bulat", () => {
  const data = card("custom");
  data.fields.name.x = 12.6;
  data.fields.role.show = false;
  const body = cardFormData(data, null);
  expect(body.get("fields[name][x]")).toBe("13");
  expect([body.get("fields[name][show]"), body.get("fields[role][show]")]).toEqual(["1", "0"]);
  expect([body.has("fields[logo][text]"), body.has("fields[qr][text]"), body.has("image")]).toEqual([false, false, false]);
});
