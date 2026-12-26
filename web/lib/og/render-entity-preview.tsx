import "server-only";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import { cacheLife } from "next/cache";
import { ImageResponse } from "next/og";
import sharp from "sharp";
import { PREVIEW_SIZE, type EntityPreview } from "@/lib/og/entity-preview";
import { textColorForTint, tintOrDefault } from "@/lib/tint-contrast";

const COVER_HEIGHT = 340;
const LOGO_SIZE = 200;
const MAX_SOURCE_BYTES = 10 * 1024 * 1024;

/**
 * Kartu pratinjau tautan (WhatsApp, Facebook, dan lainnya) dalam JPEG.
 *
 * Dua hal yang menentukan bentuknya:
 * - Gambar di R2 berformat WebP, dan `next/og` tidak bisa membacanya. `sharp`
 *   mengubahnya lebih dulu, sekaligus mengecilkannya ke ukuran tampil.
 * - Hasil `next/og` selalu PNG; foto cover dalam PNG bisa di atas 1 MB dan
 *   WhatsApp tidak menampilkan pratinjau seberat itu. Karena itu JPEG.
 *
 * Disimpan dengan kunci isi kartunya saja, jadi permintaan berulang tidak
 * merender ulang. Kartu yang gambarnya gagal diambil hanya disimpan sebentar.
 */
export async function renderEntityPreview(
  preview: EntityPreview
): Promise<{ jpeg: Uint8Array<ArrayBuffer>; complete: boolean }> {
  "use cache";

  const [cover, logo, extraBold, semiBold] = await Promise.all([
    preview.coverUrl ? loadImage(preview.coverUrl, PREVIEW_SIZE.width, COVER_HEIGHT) : null,
    preview.logoUrl ? loadImage(preview.logoUrl, LOGO_SIZE, LOGO_SIZE) : null,
    readFile(join(process.cwd(), "assets/fonts/Inter-ExtraBold.ttf")),
    readFile(join(process.cwd(), "assets/fonts/Inter-SemiBold.ttf")),
  ]);

  const complete = (!preview.coverUrl || cover !== null) && (!preview.logoUrl || logo !== null);
  if (complete) cacheLife("days");
  else cacheLife("minutes");

  const tint = tintOrDefault(preview.tint);
  const onTint = textColorForTint(preview.tint);
  const banner = cover ?? (await tintBanner(tint, onTint));

  const png = await new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", backgroundColor: "#FFFFFF", fontFamily: "Inter" }}>
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={banner}
          alt=""
          width={PREVIEW_SIZE.width}
          height={COVER_HEIGHT}
          style={{ position: "absolute", top: 0, left: 0 }}
        />
        <div
          style={{
            position: "absolute",
            left: 56,
            top: COVER_HEIGHT - 64,
            width: LOGO_SIZE + 16,
            height: LOGO_SIZE + 16,
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            overflow: "hidden",
            borderRadius: 40,
            border: "8px solid #FFFFFF",
            backgroundColor: logo ? "#FFFFFF" : tint,
            color: onTint,
            fontSize: 104,
            fontWeight: 800,
          }}
        >
          {logo ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={logo} alt="" width={LOGO_SIZE} height={LOGO_SIZE} />
          ) : (
            (Array.from(preview.name.trim())[0] ?? "").toUpperCase()
          )}
        </div>
        <div
          style={{
            position: "absolute",
            left: 308,
            top: COVER_HEIGHT,
            width: PREVIEW_SIZE.width - 308 - 56,
            height: PREVIEW_SIZE.height - COVER_HEIGHT,
            display: "flex",
            flexDirection: "column",
            justifyContent: "space-between",
            paddingTop: 36,
            paddingBottom: 44,
          }}
        >
          <div
            style={{
              display: "block",
              lineClamp: 2,
              fontSize: nameSize(preview.name),
              fontWeight: 800,
              lineHeight: 1.12,
              letterSpacing: -1.5,
              color: "#1B2A47",
            }}
          >
            {preview.name}
          </div>
          <div style={{ display: "flex", alignItems: "flex-end", justifyContent: "space-between" }}>
            <div style={{ display: "block", lineClamp: 1, maxWidth: 620, fontSize: 30, fontWeight: 600, color: "#5B6B85" }}>
              {preview.caption}
            </div>
            <div style={{ display: "flex", fontSize: 38, fontWeight: 800, letterSpacing: -1, color: "#004AAD" }}>
              Flocity
            </div>
          </div>
        </div>
      </div>
    ),
    {
      ...PREVIEW_SIZE,
      fonts: [
        { name: "Inter", data: extraBold, weight: 800, style: "normal" },
        { name: "Inter", data: semiBold, weight: 600, style: "normal" },
      ],
    }
  ).arrayBuffer();

  const jpeg = await sharp(Buffer.from(png)).jpeg({ quality: 82, mozjpeg: true }).toBuffer();
  return { jpeg: Uint8Array.from(jpeg), complete };
}

/** Dua baris di lebar yang tersedia; nama yang lebih panjang lagi dipotong `lineClamp`. */
function nameSize(name: string): number {
  if (name.length <= 24) return 68;
  if (name.length <= 48) return 56;
  return 46;
}

/** Tanpa cover: warna kategori dengan peta titik-titik yang sama dengan footer. */
async function tintBanner(tint: string, dot: string): Promise<string> {
  const map = (await readFile(join(process.cwd(), "public/map-indonesia-dots.svg"), "utf8")).replace(
    "<svg ",
    `<svg fill="${dot}" fill-opacity="0.22" width="1120" height="429" `
  );
  const banner = await sharp({
    create: { width: PREVIEW_SIZE.width, height: COVER_HEIGHT, channels: 3, background: tint },
  })
    .composite([
      {
        input: await sharp(Buffer.from(map)).extract({ left: 0, top: 30, width: 1120, height: COVER_HEIGHT }).png().toBuffer(),
        left: 40,
        top: 0,
      },
    ])
    .png()
    .toBuffer();
  return `data:image/png;base64,${banner.toString("base64")}`;
}

/** Hanya dari host R2 yang dikonfigurasi. `null` = gagal, kartunya tetap jadi tanpa gambar itu. */
async function loadImage(url: string, width: number, height: number): Promise<string | null> {
  try {
    const { protocol, hostname } = new URL(url);
    if (protocol !== "https:" || hostname !== process.env.NEXT_PUBLIC_R2_HOSTNAME) return null;

    const response = await fetch(url, { redirect: "error", signal: AbortSignal.timeout(5000) });
    if (!response.ok || Number(response.headers.get("content-length") ?? 0) > MAX_SOURCE_BYTES) return null;

    // `flatten`: JPEG tidak punya transparansi, logo tembus pandang jadi berlatar putih.
    const resized = await sharp(Buffer.from(await response.arrayBuffer()))
      .resize(width, height, { fit: "cover" })
      .flatten({ background: "#FFFFFF" })
      .png()
      .toBuffer();
    return `data:image/png;base64,${resized.toString("base64")}`;
  } catch (error) {
    console.error("Gambar pratinjau gagal diambil", String(error));
    return null;
  }
}
