import Link from "next/link";
import { Button } from "@/components/ui/button";

const navLinks = [
  { href: "#direktori", label: "Direktori" },
  { href: "#layanan", label: "Layanan Publik" },
  { href: "#event", label: "Event" },
  { href: "#paket", label: "Paket" },
  { href: "#faq", label: "Bantuan" },
];

/** Navigasi utama. Server-rendered — tidak ada interaksi client di sini. */
export function SiteNav() {
  return (
    <nav className="relative z-[3] mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-3 px-16 py-6 max-[900px]:px-6 max-[900px]:py-4">
      <Link
        href="/"
        className="text-[24px] font-extrabold tracking-[-0.5px] text-fc-primary"
      >
        Flo City
      </Link>
      <div className="hidden items-center gap-7 md:flex">
        {navLinks.map((link) => (
          <Link
            key={link.href}
            href={link.href}
            className="text-fc-nav font-medium text-fc-ink-soft transition-colors hover:text-fc-primary"
          >
            {link.label}
          </Link>
        ))}
      </div>
      <div className="flex gap-2.5">
        <Button variant="outline" size="sm" render={<Link href="/masuk" />}>
          Masuk
        </Button>
        <Button variant="accent" size="sm" render={<Link href="/daftar" />}>
          Daftar Gratis
        </Button>
      </div>
    </nav>
  );
}
