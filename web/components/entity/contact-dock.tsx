import { MessageCircle, Navigation, Phone } from "lucide-react";
import { Button } from "@/components/ui/button";
import type { EntityLink, EntityLocationPublic } from "@/lib/api/types";
import { directionsHref, findLink, linkHref } from "@/lib/entity-links";

/**
 * Bilah aksi yang menempel di bawah layar ponsel (≤900px). Server
 * component, nol JavaScript — `position: fixed` saja. Di ponsel ia
 * MENGGANTIKAN baris tombol di kepala profil: jempol ada di bawah layar,
 * dan pengunjung yang sudah menggulir sampai daftar harga tetap bisa
 * memesan tanpa naik lagi. Di desktop tidak dirender sama sekali.
 *
 * `ContactDockSpacer` wajib dipasang di bawah footer supaya bilah ini
 * tidak menutupi baris terakhir halaman.
 */
export function ContactDock({
  links,
  location,
}: {
  links: EntityLink[];
  location: EntityLocationPublic | null;
}) {
  const actions = dockActions(links, location);
  if (actions.length === 0) return null;

  return (
    <nav
      aria-label="Hubungi"
      // Dibaca `BackToTop` supaya naik dan tidak menutupi tombol di sini.
      data-contact-dock
      className="fixed inset-x-0 bottom-0 z-40 flex gap-2 border-t border-fc-line bg-fc-surface px-4 pt-3 pb-[max(12px,env(safe-area-inset-bottom))] shadow-fc-panel min-[900px]:hidden"
    >
      {actions.map((action, index) => (
        <Button
          key={action.label}
          variant={index === 0 ? "default" : "outline"}
          className="flex-1 px-3"
          render={
            <a
              href={action.href}
              data-track={action.track}
              target={action.external ? "_blank" : undefined}
              rel={action.external ? "noopener noreferrer" : undefined}
            />
          }
        >
          <action.icon aria-hidden />
          {action.label}
        </Button>
      ))}
    </nav>
  );
}

export function ContactDockSpacer({ links, location }: { links: EntityLink[]; location: EntityLocationPublic | null }) {
  if (dockActions(links, location).length === 0) return null;
  return <div aria-hidden className="h-20 min-[900px]:hidden" />;
}

type DockAction = {
  label: string;
  href: string;
  track: "whatsapp" | "phone" | "location";
  external: boolean;
  icon: typeof Phone;
};

/** Juga dipakai baris aksi kepala profil di desktop — satu urutan, dua tempat. */
export function dockActions(links: EntityLink[], location: EntityLocationPublic | null): DockAction[] {
  const actions: DockAction[] = [];
  const whatsapp = findLink(links, "whatsapp");
  const phone = findLink(links, "phone");
  const waHref = whatsapp && linkHref("whatsapp", whatsapp.value);

  if (waHref) actions.push({ label: "WhatsApp", href: waHref, track: "whatsapp", external: true, icon: MessageCircle });
  if (phone) actions.push({ label: "Telepon", href: linkHref("phone", phone.value)!, track: "phone", external: false, icon: Phone });
  if (location?.address) {
    actions.push({
      label: "Arah",
      href: directionsHref([location.address, location.regency, location.province].filter(Boolean).join(", ")),
      track: "location",
      external: true,
      icon: Navigation,
    });
  }
  return actions;
}
