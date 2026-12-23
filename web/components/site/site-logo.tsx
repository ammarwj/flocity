import Image from "next/image";
import { getSiteBranding } from "@/lib/api/site-branding";

/**
 * Tinggi tampil logo per tempat. Wordmark teks yang digantikannya 24px
 * (nav) dan 28px (footer); logo gambar sedikit lebih tinggi karena
 * gambar logo hampir selalu punya ruang kosong di tepinya. Lebar
 * dibatasi supaya logo yang sangat melebar tidak mendorong tombol nav
 * ke baris baru di ponsel.
 */
const SIZES = {
  nav: { height: 36, maxWidth: 180, text: "text-[24px] tracking-[-0.5px]" },
  footer: { height: 40, maxWidth: 220, text: "text-[28px] tracking-[-0.8px]" },
} as const;

type Placement = keyof typeof SIZES;

/**
 * Wordmark teks bawaan. Dipakai saat super admin belum mengunggah logo,
 * saat API tidak bisa dihubungi, dan sebagai fallback `<Suspense>`.
 */
export function SiteWordmark({ placement }: { placement: Placement }) {
  return <span className={`font-extrabold text-fc-primary ${SIZES[placement].text}`}>Flocity</span>;
}

/**
 * Logo situs dari `/admin/pengaturan`, atau wordmark teks kalau belum
 * ada. Server component: logo ikut di HTML hasil server, tidak berkedip
 * dari teks ke gambar sesudah hidrasi.
 *
 * Nama "Flocity" tetap ada sebagai `alt`, jadi tautan beranda di sekitar
 * komponen ini tidak kehilangan nama aksesibelnya.
 */
export async function SiteLogo({ placement }: { placement: Placement }) {
  const { logo } = await getSiteBranding();

  if (!logo) return <SiteWordmark placement={placement} />;

  const size = SIZES[placement];
  const width = Math.min(Math.round((logo.width / logo.height) * size.height), size.maxWidth);

  return (
    <Image
      src={logo.url}
      alt="Flocity"
      width={width}
      height={size.height}
      // Nav ada di atas lipatan di setiap halaman; footer tidak.
      loading={placement === "nav" ? "eager" : "lazy"}
      // Logo yang lebih lebar dari batas tetap utuh di dalam kotaknya.
      className="object-contain"
    />
  );
}
