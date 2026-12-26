import type { CSSProperties, ReactNode } from "react";
import {
  CARD_HEIGHT,
  CARD_WIDTH,
  type BusinessCard,
  type CardFieldKey,
  type CardTextKey,
} from "@/lib/business-card";

/**
 * Gambar kartu nama. Dipakai DUA kali: pratinjau di browser dan berkas PNG
 * siap cetak (`next/og`), supaya yang diunduh sama dengan yang terlihat.
 *
 * Karena itu semuanya `style` inline dengan flex dan posisi absolut saja:
 * `next/og` tidak mengenal kelas Tailwind, CSS variable, maupun grid. Warna
 * di bawah disalin dari token skill design-system §1. Jangan memakai `right`:
 * `next/og` diam-diam tidak menggambar elemennya, sementara browser menggambar.
 */
const PRIMARY = "#004AAD";
const DEEP = "#062B66";
const DEEP_INK = "#A9C6EE";
const INK = "#1B2A47";
const MUTED = "#5B6B85";
const WHITE = "#FFFFFF";

const CONTACTS: CardTextKey[] = ["phone", "email", "website", "address"];

export type CardImages = {
  logo: string | null;
  qr: string | null;
  background: string | null;
  /** Peta titik-titik untuk template Nusantara; `style` mengatur warnanya di browser. */
  map: { src: string; style?: CSSProperties };
};

/** Pembungkus isian desain sendiri; editor memakainya untuk memasang geser. */
export type WrapField = (key: CardFieldKey, style: CSSProperties, children: ReactNode) => ReactNode;

type Props = {
  card: Pick<BusinessCard, "design" | "text_color" | "fields">;
  images: CardImages;
  /** Piksel per satuan 0,1 mm. */
  scale: number;
  fontFamily: string;
  wrapField?: WrapField;
};

export function CardFace(props: Props) {
  const { card, scale, fontFamily } = props;
  const background = { terang: WHITE, blok: WHITE, nusantara: DEEP, custom: WHITE }[card.design];

  return (
    <div
      style={{
        position: "relative",
        display: "flex",
        overflow: "hidden",
        width: CARD_WIDTH * scale,
        height: CARD_HEIGHT * scale,
        backgroundColor: background,
        fontFamily,
        fontWeight: 600,
        textAlign: "left",
      }}
    >
      {card.design === "terang" && <Terang {...props} />}
      {card.design === "blok" && <Blok {...props} />}
      {card.design === "nusantara" && <Nusantara {...props} />}
      {card.design === "custom" && <Custom {...props} />}
    </div>
  );
}

function Terang({ card, images, scale: s }: Props) {
  const name = textOf(card, "name");
  const role = textOf(card, "role");
  const business = textOf(card, "business");
  const qr = card.fields.qr.show ? images.qr : null;
  const width = qr ? 610 : 800;

  return (
    <>
      <div style={{ position: "absolute", left: 50 * s, top: 48 * s, width: 800 * s, display: "flex", alignItems: "center" }}>
        {card.fields.logo.show && images.logo && <Logo src={images.logo} size={92} scale={s} gapRight={22} />}
        {business && <Line text={business} size={fit(business, 32, 640)} scale={s} color={INK} bold width={640} />}
      </div>
      <div
        style={{
          position: "absolute",
          left: 50 * s,
          bottom: 46 * s,
          width: width * s,
          display: "flex",
          flexDirection: "column",
        }}
      >
        {name && <Line text={name} size={fit(name, 52, width)} scale={s} color={INK} bold width={width} />}
        {role && <Line text={role} size={26} scale={s} color={PRIMARY} width={width} />}
        <Contacts card={card} scale={s} width={width} color={MUTED} gapTop={name || role ? 22 : 0} />
      </div>
      {qr && <Qr src={qr} size={160} scale={s} left={694} bottom={46} />}
    </>
  );
}

function Blok({ card, images, scale: s }: Props) {
  const name = textOf(card, "name");
  const role = textOf(card, "role");
  const business = textOf(card, "business");
  const width = 494;

  return (
    <>
      <div style={{ position: "absolute", left: 0, top: 0, width: 300 * s, height: CARD_HEIGHT * s, display: "flex", backgroundColor: PRIMARY }}>
        {card.fields.logo.show && images.logo && (
          <div style={{ position: "absolute", left: 50 * s, top: 50 * s, display: "flex" }}>
            <Logo src={images.logo} size={150} scale={s} />
          </div>
        )}
        {card.fields.qr.show && images.qr && <Qr src={images.qr} size={180} scale={s} left={50} bottom={50} />}
      </div>
      <div style={{ position: "absolute", left: 350 * s, top: 48 * s, width: width * s, display: "flex", flexDirection: "column" }}>
        {name && <Line text={name} size={fit(name, 52, width)} scale={s} color={INK} bold width={width} />}
        {role && <Line text={role} size={26} scale={s} color={PRIMARY} width={width} />}
      </div>
      <div style={{ position: "absolute", left: 350 * s, bottom: 46 * s, width: width * s, display: "flex", flexDirection: "column" }}>
        {business && <Line text={business} size={fit(business, 28, width)} scale={s} color={INK} bold width={width} />}
        <Contacts card={card} scale={s} width={width} color={MUTED} gapTop={business ? 10 : 0} />
      </div>
    </>
  );
}

function Nusantara({ card, images, scale: s }: Props) {
  const name = textOf(card, "name");
  const role = textOf(card, "role");
  const business = textOf(card, "business");
  const logo = card.fields.logo.show ? images.logo : null;
  const qr = card.fields.qr.show ? images.qr : null;
  const width = qr ? 610 : 800;
  const businessWidth = logo ? 660 : 800;

  return (
    <>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={images.map.src}
        alt=""
        width={1040 * s}
        height={398 * s}
        style={{
          position: "absolute",
          left: -70 * s,
          top: 76 * s,
          width: 1040 * s,
          height: 398 * s,
          maxWidth: "none",
          opacity: 0.13,
          ...images.map.style,
        }}
      />
      <div style={{ position: "absolute", left: 50 * s, top: 48 * s, width: businessWidth * s, display: "flex" }}>
        {business && <Line text={business} size={fit(business, 50, businessWidth)} scale={s} color={WHITE} bold width={businessWidth} />}
      </div>
      {logo && (
        <div style={{ position: "absolute", left: 744 * s, top: 46 * s, display: "flex" }}>
          <Logo src={logo} size={110} scale={s} />
        </div>
      )}
      <div style={{ position: "absolute", left: 50 * s, bottom: 46 * s, width: width * s, display: "flex", flexDirection: "column" }}>
        {name && <Line text={name} size={fit(name, 34, width)} scale={s} color={WHITE} bold width={width} />}
        {role && <Line text={role} size={24} scale={s} color={DEEP_INK} width={width} />}
        <Contacts card={card} scale={s} width={width} color={WHITE} gapTop={name || role ? 18 : 0} />
      </div>
      {qr && <Qr src={qr} size={160} scale={s} left={694} bottom={46} />}
    </>
  );
}

const BOLD: CardFieldKey[] = ["name", "business"];

/** Lebar tetap, bukan sisa kartu: teks tidak berganti baris saat digeser. */
const CUSTOM_WIDTH: Record<CardTextKey, number> = {
  name: 780,
  role: 600,
  business: 640,
  phone: 600,
  email: 600,
  website: 600,
  address: 600,
};

function Custom({ card, images, scale: s, wrapField }: Props) {
  const wrap: WrapField =
    wrapField ??
    ((key, style, children) => (
      <div key={key} style={style}>
        {children}
      </div>
    ));

  return (
    <>
      {images.background && (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={images.background}
          alt=""
          width={CARD_WIDTH * s}
          height={CARD_HEIGHT * s}
          style={{
            position: "absolute",
            left: 0,
            top: 0,
            width: CARD_WIDTH * s,
            height: CARD_HEIGHT * s,
            maxWidth: "none",
            objectFit: "cover",
          }}
        />
      )}
      {(["business", "name", "role", ...CONTACTS, "logo", "qr"] as CardFieldKey[]).map((key) => {
        const field = card.fields[key];
        const at: CSSProperties = { position: "absolute", left: field.x * s, top: field.y * s, display: "flex" };

        if (key === "logo" || key === "qr") {
          const src = images[key];
          if (!field.show || !src) return null;
          return wrap(key, at, key === "logo" ? <Logo src={src} size={field.size} scale={s} /> : <Qr src={src} size={field.size} scale={s} />);
        }

        const text = textOf(card, key);
        if (!text) return null;
        return wrap(
          key,
          at,
          <Line
            text={text}
            size={field.size}
            scale={s}
            color={card.text_color}
            bold={BOLD.includes(key)}
            width={CUSTOM_WIDTH[key]}
          />
        );
      })}
    </>
  );
}

function Contacts({ card, scale, width, color, gapTop }: { card: Props["card"]; scale: number; width: number; color: string; gapTop: number }) {
  const rows = CONTACTS.flatMap((key) => textOf(card, key) ?? []);
  if (rows.length === 0) return null;
  // Isi yang panjang mengecil satu tingkat, supaya tidak menabrak nama di atasnya.
  const lines = rows.reduce((sum, text) => sum + Math.ceil((text.length * 24 * 0.56) / width), 0);
  const size = lines > 5 ? 20 : 24;

  return (
    <div style={{ display: "flex", flexDirection: "column", marginTop: gapTop * scale }}>
      {rows.map((text, index) => (
        <Line key={index} text={text} size={size} scale={scale} color={color} width={width} lineHeight={1.4} />
      ))}
    </div>
  );
}

function Line({
  text,
  size,
  scale,
  color,
  bold = false,
  width,
  lineHeight = 1.18,
}: {
  text: string;
  size: number;
  scale: number;
  color: string;
  bold?: boolean;
  width: number;
  lineHeight?: number;
}) {
  return (
    <div
      style={{
        display: "block",
        fontSize: size * scale,
        fontWeight: bold ? 800 : 600,
        letterSpacing: bold ? -0.015 * size * scale : 0,
        lineHeight,
        color,
        maxWidth: width * scale,
        wordBreak: "break-word",
      }}
    >
      {text}
    </div>
  );
}

function Logo({ src, size, scale, gapRight = 0 }: { src: string; size: number; scale: number; gapRight?: number }) {
  return (
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={src}
      alt=""
      width={size * scale}
      height={size * scale}
      draggable={false}
      style={{
        width: size * scale,
        height: size * scale,
        maxWidth: "none",
        flexShrink: 0,
        marginRight: gapRight * scale,
        borderRadius: size * 0.16 * scale,
        backgroundColor: WHITE,
        objectFit: "cover",
      }}
    />
  );
}

function Qr({ src, size, scale, ...at }: { src: string; size: number; scale: number; left?: number; bottom?: number }) {
  const placed = Object.fromEntries(Object.entries(at).map(([side, value]) => [side, value * scale]));
  return (
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={src}
      alt=""
      width={size * scale}
      height={size * scale}
      draggable={false}
      style={{
        ...(Object.keys(placed).length > 0 ? { position: "absolute", ...placed } : {}),
        width: size * scale,
        height: size * scale,
        maxWidth: "none",
        backgroundColor: WHITE,
      }}
    />
  );
}

function textOf(card: Props["card"], key: CardTextKey): string | null {
  const field = card.fields[key];
  return field.show ? field.text?.trim() || null : null;
}

/** Perkecil teks sampai muat dua baris; kata terpanjang tetap satu baris. */
function fit(text: string, size: number, width: number): number {
  const longest = Math.max(...text.split(/\s+/).map((word) => word.length));
  const twoLines = (width * 1.6) / (text.length * 0.6);
  const oneWord = width / (longest * 0.62);
  return Math.max(22, Math.min(size, twoLines, oneWord));
}
