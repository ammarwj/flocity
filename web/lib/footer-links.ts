import type { FooterLink, FooterLinkType } from "@/lib/api/types";
import { linkHref } from "@/lib/entity-links";

/**
 * Satu tempat yang mengubah `footer_links` (jenis + nilai mentah dari API)
 * jadi apa yang dirender footer dan pratinjau di `/admin/tautan-footer`.
 *
 * Pembentukan `href` memakai `linkHref` milik profil entitas, jadi hanya
 * http(s), `tel:`, `mailto:`, dan `wa.me` yang pernah keluar dari sini;
 * nilai yang tidak bisa jadi tautan aman tidak dirender sama sekali.
 */

export const SOCIAL_TYPES = ["instagram", "facebook", "tiktok", "youtube", "x", "threads"] as const;
export type SocialType = (typeof SOCIAL_TYPES)[number];

export const CONTACT_TYPES = ["whatsapp", "phone", "email", "address"] as const;

export const FOOTER_LINK_TYPE_LABELS: Record<FooterLinkType, string> = {
  instagram: "Instagram",
  facebook: "Facebook",
  tiktok: "TikTok",
  youtube: "YouTube",
  x: "X",
  threads: "Threads",
  whatsapp: "WhatsApp",
  phone: "Telepon",
  email: "Email",
  address: "Alamat",
  link: "Tautan lain",
};

export function isSocialType(type: FooterLinkType): type is SocialType {
  return (SOCIAL_TYPES as readonly string[]).includes(type);
}

/** `null` untuk alamat (teks biasa) dan untuk nilai yang tidak bisa jadi tautan aman. */
export function footerLinkHref(link: Pick<FooterLink, "type" | "value">): string | null {
  if (link.type === "address") return null;
  // `link` dan akun sosial jatuh ke cabang http(s) milik `linkHref`.
  return linkHref(link.type === "link" ? "website" : link.type, link.value);
}

export function isExternalFooterLink(type: FooterLinkType): boolean {
  return type !== "phone" && type !== "email" && type !== "address";
}

/** Teks yang dibaca pengunjung: label pilihan admin, atau nilainya apa adanya. */
export function footerLinkText(link: Pick<FooterLink, "type" | "value" | "label">): string {
  if (link.label) return link.label;
  if (link.type === "link") return link.value.replace(/^https?:\/\/(www\.)?/i, "").replace(/\/$/, "");
  return link.value;
}

export type GroupedFooterLinks = {
  social: (FooterLink & { type: SocialType; href: string })[];
  contact: (FooterLink & { href: string | null })[];
  other: (FooterLink & { href: string })[];
};

/**
 * Tiga kelompok yang footer render di tiga tempat berbeda. Urutan di tiap
 * kelompok mengikuti urutan dari server; tautan yang `href`-nya tidak aman
 * dibuang, bukan dirender sebagai teks mati.
 */
export function groupFooterLinks(links: FooterLink[]): GroupedFooterLinks {
  const grouped: GroupedFooterLinks = { social: [], contact: [], other: [] };

  for (const link of links) {
    const href = footerLinkHref(link);

    if (isSocialType(link.type)) {
      if (href) grouped.social.push({ ...link, type: link.type, href });
    } else if (link.type === "link") {
      if (href) grouped.other.push({ ...link, href });
    } else if (link.type === "address" || href) {
      grouped.contact.push({ ...link, href });
    }
  }

  return grouped;
}
