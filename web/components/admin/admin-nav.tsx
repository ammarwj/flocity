import Link from "next/link";
import type { AuthUser } from "@/lib/api/types";
import { LogoutButton } from "@/components/dashboard/logout-button";

const links = [
  { href: "/admin/pengguna", label: "Pengguna" },
  { href: "/admin/entitas", label: "Entitas" },
  { href: "/admin/kategori", label: "Kategori" },
  { href: "/admin/faq", label: "FAQ" },
  { href: "/admin/layanan", label: "Layanan Publik" },
  { href: "/admin/laporan-layanan", label: "Laporan Layanan" },
  { href: "/admin/iklan", label: "Iklan" },
  { href: "/admin/paket", label: "Paket" },
  { href: "/admin/verifikasi", label: "Verifikasi" },
  { href: "/admin/wilayah", label: "Wilayah" },
  { href: "/admin/audit-log", label: "Audit Log" },
] as const;

/**
 * Top bar admin platform — server component murni (hanya `LogoutButton`
 * di dalamnya yang client, dipinjam dari dashboard entitas, skill
 * design-system "pisahkan bagian interaktif, jangan naikkan `use client`
 * ke atas pohon").
 *
 * Semua tautan selalu tampil ke siapa pun yang lolos gerbang
 * `platform.staff` di `AdminLayout` — menyembunyikan tautan per
 * permission di sini akan DUPLIKAT aturan server (CLAUDE.md "klien
 * tidak menyusun ulang aturan server"). Setiap halaman tujuan sendiri
 * yang menampilkan atau menolak isinya berdasarkan 403 dari API; link
 * yang menuju halaman yang akan menolak tetap diperlihatkan, bukan
 * ditebak dari role, karena halaman itu sendiri sudah menampilkan pesan
 * yang jelas ("Tidak berhak...") — bukan kontrol yang pasti ditolak
 * tanpa penjelasan (lihat §admin kontrol yang hanya bisa menjawab 422).
 */
export function AdminNav({ user }: { user: AuthUser }) {
  return (
    <nav className="border-b border-fc-line bg-fc-surface">
      <div className="mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-3 px-16 py-4 max-[900px]:px-6">
        <div className="flex flex-wrap items-center gap-6">
          <Link
            href="/admin"
            className="flex min-h-11 items-center text-[22px] font-extrabold tracking-[-0.5px] text-fc-primary"
          >
            Flo City Admin
          </Link>
          <div className="hidden items-center gap-5 md:flex">
            {links.map((link) => (
              <Link
                key={link.href}
                href={link.href}
                className="inline-flex min-h-11 items-center text-fc-nav font-medium text-fc-ink-soft transition-colors hover:text-fc-primary"
              >
                {link.label}
              </Link>
            ))}
          </div>
        </div>
        <div className="flex items-center gap-3">
          <span className="text-fc-body-sm text-fc-muted">{user.name}</span>
          <LogoutButton />
        </div>
      </div>
      <div className="flex gap-4 overflow-x-auto border-t border-fc-line px-6 py-2 md:hidden">
        {links.map((link) => (
          <Link
            key={link.href}
            href={link.href}
            className="inline-flex min-h-11 items-center whitespace-nowrap text-fc-body-sm font-medium text-fc-ink-soft"
          >
            {link.label}
          </Link>
        ))}
      </div>
    </nav>
  );
}
