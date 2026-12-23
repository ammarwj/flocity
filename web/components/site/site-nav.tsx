import { Suspense } from "react";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { readAccessToken } from "@/lib/auth/session";
import { SiteLogo, SiteWordmark } from "@/components/site/site-logo";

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

/**
 * Navigasi utama. Server-rendered — tidak ada interaksi client di sini.
 *
 * Tombol akun dibaca dari cookie sesi, dan HANYA bagian itu yang dinamis:
 * ia dibungkus `<Suspense>` supaya shell halaman publik tetap bisa
 * di-prerender (`cacheComponents`). Membaca `cookies()` langsung di sini
 * akan menarik seluruh halaman publik — beranda, direktori, profil — jadi
 * render per request.
 */
export function SiteNav() {
  return (
    // Grid `1fr auto 1fr` di md ke atas, bukan `justify-between`: dengan flex,
    // menu berada di tengah RUANG SISA antara logo (sempit) dan tombol akun
    // (lebar), jadi ia bergeser ke kiri, dan bergeser lagi saat tombolnya
    // berganti "Dashboard". Dua kolom 1fr yang sama lebar mengunci menu di
    // tengah halaman apa pun isi kedua sisinya.
    <nav className="relative z-[3] mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-3 px-16 py-6 md:grid md:grid-cols-[1fr_auto_1fr] max-[900px]:px-6 max-[900px]:py-4">
      {/*
        `min-h-11` (44px) wajib: CLAUDE.md "target sentuh ≥44px".
        Tinggi alaminya hanya 36px — cukup di mouse, terlalu kecil di
        ibu jari, dan ini tiga elemen yang paling sering disentuh di
        ponsel. Diukur lewat CDP di 390px, bukan ditaksir.
      */}
      <Link href="/" className="flex min-h-11 w-fit items-center">
        <Suspense fallback={<SiteWordmark placement="nav" />}>
          <SiteLogo placement="nav" />
        </Suspense>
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
      <div className="flex justify-end">
        <Suspense fallback={<GuestActions placeholder />}>
          <AccountActions />
        </Suspense>
      </div>
    </nav>
  );
}

/**
 * Ada sesi → satu tombol "Dashboard"; tidak ada → "Masuk" + "Daftar Gratis".
 *
 * Cukup memeriksa keberadaan cookie, tanpa memanggil API: cookie `fc_at`
 * kedaluwarsa bersamaan dengan tokennya (`maxAge = expires_in`,
 * lib/auth/session.ts), dan token yang sudah dicabut tetap dijaga di
 * `/dashboard` — `apiFetchAuthed` mengalihkan ke `/masuk` saat API
 * membalas 401. Satu panggilan API per kunjungan halaman publik hanya
 * untuk memilih label tombol bukan harga yang pantas.
 */
async function AccountActions() {
  const token = await readAccessToken();

  if (!token) return <GuestActions />;

  return (
    <div className="flex gap-2.5">
      {/* Tetap aksen kuning: ia menggantikan "Daftar Gratis" sebagai satu
          aksi terpenting nav (skill design-system §1, satu kuning per halaman). */}
      <Button variant="accent" size="sm" className="min-h-11" render={<Link href="/dashboard" />}>
        Dashboard
      </Button>
    </div>
  );
}

/**
 * `placeholder`: dipakai sebagai fallback Suspense. Tidak terlihat, tidak
 * bisa difokus, dan tidak terbaca pembaca layar — hanya menyewa lebar yang
 * sama supaya nav tidak melompat, dan supaya pengguna yang sudah masuk
 * tidak sempat melihat "Masuk/Daftar" berkedip sebelum "Dashboard".
 */
function GuestActions({ placeholder = false }: { placeholder?: boolean }) {
  return (
    <div
      className={placeholder ? "invisible flex gap-2.5" : "flex gap-2.5"}
      aria-hidden={placeholder || undefined}
      inert={placeholder || undefined}
    >
      {/*
        `min-h-11` menimpa tinggi `size="sm"` (36px) tanpa mengubah
        padding horizontalnya, jadi proporsi nav di desktop tetap
        seperti mockup sementara targetnya memenuhi 44px.
      */}
      <Button variant="outline" size="sm" className="min-h-11" render={<Link href="/masuk" />}>
        Masuk
      </Button>
      <Button variant="accent" size="sm" className="min-h-11" render={<Link href="/daftar" />}>
        Daftar Gratis
      </Button>
    </div>
  );
}
