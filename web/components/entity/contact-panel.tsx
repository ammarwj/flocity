import { AtSign, Globe, Mail, MapPin, MessageCircle, Phone, type LucideIcon } from "lucide-react";
import { OpeningHours } from "@/components/entity/opening-hours";
import type { EntityLink, EntityLocationPublic, PublicOpeningHours } from "@/lib/api/types";
import {
  directionsHref,
  isExternalLink,
  linkDisplay,
  linkHref,
  linkLabel,
  linkTrack,
} from "@/lib/entity-links";

const ICONS: Record<string, LucideIcon> = {
  whatsapp: MessageCircle,
  phone: Phone,
  email: Mail,
  website: Globe,
};

/**
 * Panel "Lokasi & kontak" di profil publik. Server component. Di desktop
 * menempel di kolom samping; di ponsel ia tampil tepat sesudah kepala
 * profil — alamat dan nomor adalah alasan kebanyakan orang membuka
 * halaman ini, jadi ia tidak boleh tertimbun di bawah galeri.
 *
 * Wilayah ditulis dari yang terkecil ke terbesar, seperti alamat surat.
 * "Petunjuk arah" adalah tautan keluar berbasis teks alamat (tab baru),
 * BUKAN integrasi peta — keputusan peta masih terbuka (PRD §18 poin 8).
 */
export function ContactPanel({
  location,
  links,
  opening,
}: {
  location: EntityLocationPublic | null;
  links: EntityLink[];
  opening?: PublicOpeningHours | null;
}) {
  const region = location
    ? [location.village, location.district, location.regency, location.province].filter(Boolean)
    : [];
  // Desa dan kecamatan bisa bernama sama ("Kelapa Lima, Kelapa Lima").
  const regionText = region.filter((name, i) => name !== region[i - 1]).join(", ");
  const rows = links
    .map((link) => ({ link, href: linkHref(link.type, link.value) }))
    .filter((row): row is { link: EntityLink; href: string } => row.href !== null);
  const hasLocation = Boolean(location?.address || regionText);

  return (
    <section aria-labelledby="kontak-heading" className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
      <h2 id="kontak-heading" className="text-fc-h3-card font-semibold text-fc-ink">
        Lokasi & kontak
      </h2>

      {!hasLocation && !opening && rows.length === 0 && (
        <p className="mt-3 text-fc-body text-fc-muted">Pengelola belum menambahkan lokasi dan kontak.</p>
      )}

      {hasLocation && (
        <div className="mt-4 flex gap-3">
          <MapPin className="mt-1 size-4.5 shrink-0 text-fc-muted" aria-hidden />
          <div className="min-w-0">
            {location?.address && <p className="text-fc-body font-medium text-fc-ink">{location.address}</p>}
            {regionText && <p className="text-fc-body-sm text-fc-muted">{regionText}</p>}
            {location?.address && (
              <a
                href={directionsHref([location.address, location.regency, location.province].filter(Boolean).join(", "))}
                target="_blank"
                rel="noopener noreferrer"
                data-track="location"
                className="inline-flex min-h-11 items-center text-fc-body-sm font-semibold text-fc-primary hover:underline"
              >
                Petunjuk arah
              </a>
            )}
          </div>
        </div>
      )}

      {opening && (
        <div className={hasLocation ? "mt-2 border-t border-fc-line pt-2" : "mt-2"}>
          <OpeningHours opening={opening} />
        </div>
      )}

      {rows.length > 0 && (
        <ul className={hasLocation || opening ? "mt-2 border-t border-fc-line pt-2" : "mt-2"}>
          {rows.map(({ link, href }) => {
            const Icon = ICONS[link.type] ?? AtSign;
            const external = isExternalLink(link.type);
            return (
              <li key={`${link.type}-${link.value}`}>
                <a
                  href={href}
                  data-track={linkTrack(link.type)}
                  target={external ? "_blank" : undefined}
                  rel={external ? "noopener noreferrer" : undefined}
                  className="group flex min-h-11 items-center gap-3 py-1.5"
                >
                  <Icon className="size-4.5 shrink-0 text-fc-muted" aria-hidden />
                  <span className="w-18 shrink-0 text-fc-body-sm text-fc-muted">{linkLabel(link.type)}</span>
                  <span className="min-w-0 [overflow-wrap:anywhere] text-fc-body font-medium text-fc-ink group-hover:text-fc-primary group-hover:underline">
                    {link.type === "whatsapp" || link.type === "phone" ? link.value : linkDisplay(link)}
                  </span>
                </a>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
