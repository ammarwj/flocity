import { UserCogIcon } from "lucide-react";
import { ImpersonationReturnButton } from "@/components/shell/impersonation-return-button";
import { getSession } from "@/lib/api/auth";

/**
 * Bilah "masuk sebagai", paling atas viewport, di atas bingkai aplikasi
 * (keputusan user 2026-12-23: di atas header, bukan di dalam konten).
 * Dirender hanya kalau API menyatakan sesi ini penyamaran (`impersonator`
 * di `/api/auth/me`), bukan dari keberadaan cookie simpanan: yang
 * menentukan adalah token yang sedang dipakai.
 *
 * Kuning pucat `icon-tint-1`, bukan `accent`: ia penanda keadaan, bukan
 * aksi, jadi aksen kuning halaman tetap milik satu tombol utama. Di atas
 * bingkai biru-tua kontrasnya tidak bisa terlewat.
 *
 * Teks sengaja satu frasa (nama + email): penjelasan audit log dan cara
 * kembali sudah dibaca di dialog konfirmasi sebelum masuk.
 *
 * Tinggi TETAP 40px (`h-10`), satu baris yang memotong teksnya alih-alih
 * membungkus: sidebar menempel tepat di bawahnya lewat `--fc-top-bar`
 * (app/globals.css), dan bilah yang tingginya berubah akan menimpa sidebar.
 * `data-impersonation-bar` adalah pemicu variabel itu.
 *
 * Server component; hanya tombol "Kembali" yang client.
 */
export async function ImpersonationBanner() {
  const { user, impersonator } = await getSession();

  if (!impersonator) return null;

  return (
    <section
      data-impersonation-bar
      aria-label="Masuk sebagai pengguna lain"
      className="sticky top-0 z-50 flex h-10 shrink-0 items-center gap-2.5 bg-fc-icon-tint-1 px-6 text-fc-ink lg:px-5"
    >
      <UserCogIcon aria-hidden className="size-4 shrink-0 text-fc-ink-soft" />
      <p className="min-w-0 flex-1 truncate text-fc-body-sm">
        Anda masuk sebagai <span className="font-semibold">{user.name}</span>
        <span className="text-fc-ink-soft max-md:hidden"> ({user.email})</span>
      </p>
      <ImpersonationReturnButton />
    </section>
  );
}
