import Link from "next/link";

const tabs = [
  { slug: "", label: "Ringkasan" },
  { slug: "profil", label: "Profil" },
  { slug: "lokasi", label: "Lokasi" },
  { slug: "kontak", label: "Kontak" },
  { slug: "galeri", label: "Galeri" },
  { slug: "katalog", label: "Katalog" },
  { slug: "artikel", label: "Artikel" },
  { slug: "formulir", label: "Formulir" },
  { slug: "statistik", label: "Statistik" },
  { slug: "anggota", label: "Anggota" },
  { slug: "qr", label: "QR Code" },
  { slug: "langganan", label: "Langganan" },
  { slug: "tagihan", label: "Tagihan" },
] as const;

/** Navigasi sub-halaman satu entitas. Server component, tanpa state aktif JS. */
export function EntitySubNav({ ulid, active }: { ulid: string; active: string }) {
  return (
    <nav
      aria-label="Navigasi entitas"
      className="flex flex-wrap gap-1.5 border-b border-fc-line pb-0"
    >
      {tabs.map((tab) => {
        const href = tab.slug ? `/dashboard/entitas/${ulid}/${tab.slug}` : `/dashboard/entitas/${ulid}`;
        const isActive = tab.slug === active;
        return (
          <Link
            key={tab.slug}
            href={href}
            aria-current={isActive ? "page" : undefined}
            className={`inline-flex min-h-11 items-center border-b-2 px-3 text-fc-body-sm font-medium transition-colors ${
              isActive
                ? "border-fc-primary text-fc-primary"
                : "border-transparent text-fc-muted hover:text-fc-ink"
            }`}
          >
            {tab.label}
          </Link>
        );
      })}
    </nav>
  );
}
