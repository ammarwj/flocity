import Link from "next/link";
import { LogoutButton } from "@/components/dashboard/logout-button";

/**
 * Top bar dashboard — server component murni (hanya `LogoutButton` di
 * dalamnya yang client). Beda dari `SiteNav` publik: tidak ada menu
 * marketing, hanya wordmark + keluar, karena dashboard bukan halaman
 * yang dijelajahi anonim.
 */
export function DashboardNav() {
  return (
    <nav className="flex min-h-11 items-center justify-between border-b border-fc-line bg-fc-surface px-16 py-4 max-[900px]:px-6">
      <Link
        href="/dashboard"
        className="flex min-h-11 items-center text-[22px] font-extrabold tracking-[-0.5px] text-fc-primary"
      >
        Flo City
      </Link>
      <LogoutButton />
    </nav>
  );
}
