import type { ReactNode } from "react";
import Image from "next/image";
import Link from "next/link";
import { Check } from "lucide-react";

export type AuthAside = {
  heading: string;
  points: string[];
};

const defaultAside: AuthAside = {
  heading: "Satu akun untuk semua entitas yang Anda kelola.",
  points: [
    "Profil dasar gratis, selamanya",
    "Tautan profil dan QR Code tetap berlaku walau nama berubah",
  ],
};

/**
 * Bingkai halaman auth (masuk/daftar/lupa sandi/atur sandi), server-rendered.
 *
 * Dua kolom di desktop: panel `bg-hero` berisi peta kepulauan di kiri, form
 * di kanan. Panel itu menjawab "untuk apa akun ini" dengan hal yang paling
 * khas Flocity — profil yang bisa ditemukan di peta, beralamat
 * `flocity.id/<kategori>/<slug>` yang stabil (PRD §5.4, §6.9). Pada ≤900px
 * panel dilepas seluruhnya: di ponsel form adalah satu-satunya tugas.
 *
 * Form tetap lebih DULU di HTML; panel dipindah ke kiri hanya lewat
 * `order-first`. Dengan begitu Tab dan pembaca layar langsung sampai ke
 * kolom email tanpa melewati teks panel. Panel tidak punya elemen fokus,
 * jadi urutan visual dan urutan Tab tidak pernah saling bertentangan.
 *
 * Tanpa animasi muat halaman — skill design-system §6 menyisakan satu momen
 * motion untuk hero beranda. Pin di sini statis.
 */
export function AuthShell({
  title,
  description,
  footer,
  aside = defaultAside,
  children,
}: {
  title: string;
  description: string;
  footer?: ReactNode;
  aside?: AuthAside;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-1 bg-fc-bg">
      {/* `items-center`: panel dan blok form (logo ikut di dalamnya) berbagi
          satu garis tengah vertikal. Sebelumnya logo menempel di atas dan form
          `my-auto` di sisa ruang, jadi tengah form jatuh jauh di bawah tengah
          panel. Di ponsel kembali `items-start`: form mulai dari atas. */}
      <div className="mx-auto grid w-full max-w-[1280px] flex-1 grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] items-center gap-12 px-16 py-12 max-[900px]:grid-cols-1 max-[900px]:items-start max-[900px]:gap-0 max-[900px]:px-6 max-[900px]:py-8">
        <div className="mx-auto w-full max-w-[400px]">
          <Link
            href="/"
            className="inline-flex min-h-11 w-fit items-center text-[22px] font-extrabold tracking-[-0.5px] text-fc-primary"
          >
            Flocity
          </Link>

          <div className="mt-8 w-full max-[900px]:mt-6">
            <h1 className="text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]">{title}</h1>
            <p className="mt-3 text-fc-body text-fc-muted">{description}</p>

            <div className="mt-8">{children}</div>

            {footer && (
              <div className="mt-8 border-t border-fc-line pt-4 text-fc-body text-fc-muted">
                {footer}
              </div>
            )}
          </div>
        </div>

        <AuthAsidePanel aside={aside} />
      </div>
    </div>
  );
}

function AuthAsidePanel({ aside }: { aside: AuthAside }) {
  return (
    // Tidak meregang (grid `items-center`): tinggi panel mengikuti isinya,
    // bukan tinggi form. Form daftar (empat field) jauh lebih tinggi dari form
    // masuk; kalau panel ikut meregang, celah kosong muncul di antara teks dan peta.
    <aside className="sticky top-12 order-first flex flex-col rounded-panel bg-fc-bg-hero p-12 max-[900px]:hidden">
      <div>
        <p className="max-w-[420px] text-[28px] leading-[1.2] font-bold tracking-[-0.6px] text-fc-ink">
          {aside.heading}
        </p>
        <ul className="mt-6 flex flex-col gap-3">
          {aside.points.map((point) => (
            <li key={point} className="flex items-start gap-3 text-fc-body text-fc-ink-soft">
              <Check className="mt-1 size-4 shrink-0 text-fc-primary" aria-hidden="true" />
              {point}
            </li>
          ))}
        </ul>
      </div>

      <div className="relative mt-10">
        <Image
          src="/map-indonesia.svg"
          alt=""
          width={1600}
          height={613}
          unoptimized
          className="block w-full"
        />
        <svg
          viewBox="0 0 1600 613"
          className="absolute inset-0 h-full w-full"
          aria-hidden="true"
        >
          {[
            [250, 190],
            [760, 250],
            [1150, 330],
          ].map(([cx, cy]) => (
            <g key={`${cx}-${cy}`}>
              <circle cx={cx} cy={cy} r={46} fill="#F0A500" fillOpacity={0.25} />
              <circle cx={cx} cy={cy} r={18} fill="#F0A500" stroke="#fff" strokeWidth={7} />
            </g>
          ))}
        </svg>

      </div>

      {/* Pola alamat profil, bukan entitas karangan: yang ditunjukkan adalah
          bentuk URL yang akan dimiliki entitas pengguna. Di bawah peta, bukan
          di atasnya — menumpang di peta, kartu ini selalu menutupi pulau. */}
      <div className="mt-4 w-fit rounded-float bg-fc-surface px-4 py-3 shadow-fc-float">
        <span className="block text-fc-body-sm text-fc-muted">Alamat profil Anda</span>
        <span className="block text-fc-body font-semibold text-fc-ink">
          flocity.id/<span className="text-fc-primary">kategori/nama-entitas</span>
        </span>
      </div>
    </aside>
  );
}
