import { DashboardNav } from "@/components/dashboard/dashboard-nav";

/**
 * Layout dashboard — server component, membungkus seluruh `/dashboard/*`.
 * Tidak ada pengecekan sesi di sini: setiap halaman anak memanggil
 * `apiFetchAuthed` sendiri, yang sudah redirect ke `/masuk` tanpa sesi
 * (lib/api/authed-client.ts) — satu penjawab, bukan dua (layout + page).
 */
export default function DashboardLayout({ children }: LayoutProps<"/dashboard">) {
  return (
    <div className="flex min-h-full flex-1 flex-col bg-fc-bg">
      <DashboardNav />
      <div className="flex-1">{children}</div>
    </div>
  );
}
