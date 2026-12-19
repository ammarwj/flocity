import Link from "next/link";
import { Button } from "@/components/ui/button";

/**
 * Setiap tautan adalah path absolut, bukan `#anchor` lepas. `SiteNav`
 * dipasang di sembilan halaman; `#direktori` dan `#paket` hanya bisa
 * berarti sesuatu di beranda, dan bahkan di sana anchor-nya tidak pernah
 * ada — tiga dari lima tautan nav tidak membawa ke mana pun.
 *
 * - Direktori dan Paket punya halaman sendiri, jadi tautannya ke sana.
 * - Bantuan → `/#faq`: FAQ hanya hidup di beranda, dan path absolut
 *   membuatnya bekerja dari halaman mana pun.
 * - Event DIHAPUS, bukan diarahkan ke section kosong: integrasi Flo Event
 *   adalah Phase 5 (PRD §13). Tautan itu kembali saat ada event yang bisa
 *   ditampilkan.
 */
const navLinks = [
  { href: "/direktori", label: "Direktori" },
  { href: "/layanan", label: "Layanan Publik" },
  { href: "/paket", label: "Paket" },
  { href: "/#faq", label: "Bantuan" },
];

/** Navigasi utama. Server-rendered — tidak ada interaksi client di sini. */
export function SiteNav() {
  return (
    <nav className="relative z-[3] mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-3 px-16 py-6 max-[900px]:px-6 max-[900px]:py-4">
      {/*
        `min-h-11` (44px) wajib: CLAUDE.md "target sentuh ≥44px".
        Tinggi alaminya hanya 36px — cukup di mouse, terlalu kecil di
        ibu jari, dan ini tiga elemen yang paling sering disentuh di
        ponsel. Diukur lewat CDP di 390px, bukan ditaksir.
      */}
      <Link
        href="/"
        className="flex min-h-11 items-center text-[24px] font-extrabold tracking-[-0.5px] text-fc-primary"
      >
        Flo City
      </Link>
      <div className="hidden items-center gap-7 md:flex">
        {navLinks.map((link) => (
          <Link
            key={link.href}
            href={link.href}
            className="inline-flex min-h-11 items-center text-fc-nav font-medium text-fc-ink-soft transition-colors hover:text-fc-primary"
          >
            {link.label}
          </Link>
        ))}
      </div>
      <div className="flex gap-2.5">
        {/*
          `min-h-11` menimpa tinggi `size="sm"` (36px) tanpa mengubah
          padding horizontalnya, jadi proporsi nav di desktop tetap
          seperti mockup sementara targetnya memenuhi 44px.
        */}
        <Button
          variant="outline"
          size="sm"
          className="min-h-11"
          render={<Link href="/masuk" />}
        >
          Masuk
        </Button>
        <Button
          variant="accent"
          size="sm"
          className="min-h-11"
          render={<Link href="/daftar" />}
        >
          Daftar Gratis
        </Button>
      </div>
    </nav>
  );
}
