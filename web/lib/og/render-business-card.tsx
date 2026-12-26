import "server-only";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import { ImageResponse } from "next/og";
import sharp from "sharp";
import { CardFace } from "@/components/business-card/card-face";
import { CARD_HEIGHT, CARD_WIDTH, type BusinessCard } from "@/lib/business-card";
import { loadImage } from "@/lib/og/load-image";

/** 2160 x 1320 px untuk kartu 90 x 55 mm, sekitar 610 dpi. */
const SCALE = 2.4;
const DENSITY = Math.round((CARD_WIDTH * SCALE) / (CARD_WIDTH / 10 / 25.4));

/**
 * Kartu nama siap cetak dalam PNG, dengan `CardFace` yang sama dengan
 * pratinjaunya. `null` kalau logo atau gambar latarnya gagal diambil: lebih
 * baik unduhan gagal daripada kartu tanpa logo terlanjur dicetak.
 *
 * `density` ditulis ke berkas supaya percetakan membukanya pada ukuran asli.
 */
export async function renderBusinessCard(card: BusinessCard, qrSvg: string | null): Promise<Uint8Array<ArrayBuffer> | null> {
  const wantsLogo = card.fields.logo.show && card.logo_url;
  const wantsBackground = card.design === "custom" && card.image_url;
  const qrSize = Math.round((card.design === "custom" ? card.fields.qr.size : 180) * SCALE);

  const [logo, background, qr, map, extraBold, semiBold] = await Promise.all([
    wantsLogo ? loadImage(wantsLogo, 720, 720) : null,
    wantsBackground ? loadImage(wantsBackground, CARD_WIDTH * SCALE, CARD_HEIGHT * SCALE) : null,
    qrSvg ? svgToPng(qrSvg, qrSize) : null,
    card.design === "nusantara" ? whiteMap() : "",
    readFile(join(process.cwd(), "assets/fonts/Inter-ExtraBold.ttf")),
    readFile(join(process.cwd(), "assets/fonts/Inter-SemiBold.ttf")),
  ]);

  if ((wantsLogo && !logo) || (wantsBackground && !background)) return null;

  const png = await new ImageResponse(
    <CardFace card={card} images={{ logo, qr, background, map: { src: map } }} scale={SCALE} fontFamily="Inter" />,
    {
      width: CARD_WIDTH * SCALE,
      height: CARD_HEIGHT * SCALE,
      fonts: [
        { name: "Inter", data: extraBold, weight: 800, style: "normal" },
        { name: "Inter", data: semiBold, weight: 600, style: "normal" },
      ],
    }
  ).arrayBuffer();

  return Uint8Array.from(await sharp(Buffer.from(png)).withMetadata({ density: DENSITY }).png().toBuffer());
}

/** Tepi kotak QR tetap tajam: SVG dirender pada kepadatan tinggi, lalu diperkecil tanpa penghalusan. */
async function svgToPng(svg: string, size: number): Promise<string> {
  const png = await sharp(Buffer.from(svg), { density: 288 }).resize(size, size, { kernel: "nearest" }).png().toBuffer();
  return `data:image/png;base64,${png.toString("base64")}`;
}

async function whiteMap(): Promise<string> {
  const svg = (await readFile(join(process.cwd(), "public/map-indonesia-dots.svg"), "utf8")).replace(
    "<svg ",
    `<svg fill="#FFFFFF" width="2496" height="956" `
  );
  const png = await sharp(Buffer.from(svg)).png().toBuffer();
  return `data:image/png;base64,${png.toString("base64")}`;
}
