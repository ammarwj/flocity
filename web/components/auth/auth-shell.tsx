import type { ReactNode } from "react";
import Link from "next/link";

/**
 * Bingkai server-rendered untuk halaman auth (masuk/daftar/lupa sandi).
 * Satu panel putih mengambang di atas `bg-hero`, konsisten dengan pola
 * "latar penuh lebar, konten dibatasi" (skill design-system §4) — di sini
 * kontennya sempit (480px) karena formnya pendek, bukan 1280px seperti
 * direktori.
 */
export function AuthShell({
  title,
  description,
  footer,
  children,
}: {
  title: string;
  description: string;
  footer?: ReactNode;
  children: ReactNode;
}) {
  return (
    <div
      className="flex flex-1 items-center justify-center px-6 py-16 max-[900px]:px-6"
      style={{
        background: "linear-gradient(180deg, #E9F1FB 0%, #E9F1FB 72%, #F4F8FC 100%)",
      }}
    >
      <div className="w-full max-w-[440px] rounded-card bg-fc-surface p-9 shadow-fc-card max-[900px]:p-6">
        <Link
          href="/"
          className="inline-flex min-h-11 items-center text-[22px] font-extrabold tracking-[-0.5px] text-fc-primary"
        >
          Flo City
        </Link>
        <h1 className="mt-5 text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[26px]">
          {title}
        </h1>
        <p className="mt-2 text-fc-body text-fc-muted">{description}</p>

        <div className="mt-7">{children}</div>

        {footer && <div className="mt-6 text-fc-body-sm text-fc-muted">{footer}</div>}
      </div>
    </div>
  );
}
