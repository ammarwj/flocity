import { redirect } from "next/navigation";
import { AdminNav } from "@/components/admin/admin-nav";
import { getCurrentUser } from "@/lib/api/auth";

/**
 * Gerbang dashboard admin platform. `apiFetchAuthed` (dipanggil lewat
 * `getCurrentUser`) sudah redirect ke `/masuk` tanpa sesi — lapis di sini
 * HANYA menolak user yang punya sesi tapi BUKAN staf platform
 * (`is_platform_staff`, flag turunan dari `AuthUserResource`, bukan
 * `platform_role_id` mentah).
 *
 * `is_platform_staff` tidak membedakan super_admin dari admin — route
 * `/api/admin/*` sendiri sudah menggerbangi lewat `platform.staff` +
 * permission spesifik per endpoint, dan tiap halaman admin di bawah ini
 * menangkap 403 dari situ. Layout ini cuma menghalau yang jelas bukan
 * staf sama sekali, bukan menebak wewenang granular (CLAUDE.md "wewenang
 * datang dari izin per-anggota, bukan dari nama role").
 */
export default async function AdminLayout({ children }: LayoutProps<"/admin">) {
  const user = await getCurrentUser();

  if (!user.is_platform_staff) {
    redirect("/dashboard");
  }

  return (
    <div className="flex min-h-full flex-1 flex-col bg-fc-bg">
      <AdminNav user={user} />
      <div className="flex-1">{children}</div>
    </div>
  );
}
