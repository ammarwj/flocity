import type { EntityLink, EntityLocationPublic } from "@/lib/api/types";
import { directionsHref } from "@/lib/layanan-format";

/**
 * Satu tempat yang mengubah `entity_links` (tipe + nilai mentah dari API)
 * jadi tautan yang bisa diklik di profil publik. Dipakai panel kontak,
 * baris aksi, dan dock ponsel — tiga pembaca, satu aturan.
 */

export type LinkTrack = "whatsapp" | "phone";

const SOCIAL = new Set(["instagram", "facebook", "tiktok", "youtube", "x"]);

const LABELS: Record<string, string> = {
  whatsapp: "WhatsApp",
  phone: "Telepon",
  email: "Email",
  website: "Situs web",
  instagram: "Instagram",
  facebook: "Facebook",
  tiktok: "TikTok",
  youtube: "YouTube",
  x: "X",
};

export function linkLabel(type: string): string {
  return LABELS[type] ?? type;
}

/** Jenis kejadian analitik; tipe lain tidak dicatat. */
export function linkTrack(type: string): LinkTrack | undefined {
  return type === "whatsapp" || type === "phone" ? type : undefined;
}

/**
 * `null` kalau nilainya tidak bisa dijadikan tautan aman — misalnya akun
 * sosial yang tersimpan sebagai teks, bukan URL. Hanya http(s), `tel:`,
 * `mailto:`, dan `wa.me` yang pernah keluar dari fungsi ini.
 */
export function linkHref(type: string, value: string): string | null {
  if (type === "whatsapp") {
    const digits = value.replace(/[^0-9]/g, "");
    return digits ? `https://wa.me/${digits}` : null;
  }
  if (type === "phone") return `tel:${value.replace(/[^0-9+]/g, "")}`;
  if (type === "email") return `mailto:${value}`;
  return /^https?:\/\//i.test(value) ? value : null;
}

export function isExternalLink(type: string): boolean {
  return type !== "phone" && type !== "email";
}

/** Teks yang dibaca pengunjung: label pilihan pemilik, atau nilai tanpa `https://`. */
export function linkDisplay(link: EntityLink): string {
  if (link.label) return link.label;
  // Akun sosial: nama akunnya, bukan URL utuh yang memecah baris.
  if (SOCIAL.has(link.type)) {
    const handle = link.value.replace(/\/+$/, "").split("/").pop()?.replace(/^@/, "");
    if (handle) return `@${handle}`;
  }
  return link.value.replace(/^https?:\/\/(www\.)?/i, "").replace(/\/$/, "");
}

export function findLink(links: EntityLink[], type: string): EntityLink | undefined {
  return links.find((link) => link.type === type);
}

/**
 * Tujuan "Petunjuk arah": tautan Google Maps dari pemilik kalau diisi, atau
 * pencarian dari teks alamat. `null` = tidak ada yang bisa dituju.
 */
export function locationHref(location: EntityLocationPublic | null): string | null {
  if (location?.maps_url?.startsWith("https://")) return location.maps_url;
  if (!location?.address) return null;
  return directionsHref([location.address, location.regency, location.province].filter(Boolean).join(", "));
}
