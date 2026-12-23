import { siFacebook, siInstagram, siThreads, siTiktok, siWhatsapp, siX, siYoutube } from "simple-icons";
import type { SocialType } from "@/lib/footer-links";

/**
 * Logo merek media sosial dari `simple-icons` (CC0). lucide-react 1.x
 * sudah tidak membawa ikon merek, jadi ini satu-satunya sumbernya; jangan
 * menggambar ulang path-nya sendiri.
 *
 * Satu warna (`currentColor`), bukan warna merek: deretan lima logo
 * berwarna-warni akan jadi bagian paling ramai di footer yang tugasnya
 * menutup halaman dengan tenang.
 */
const PATHS: Record<SocialType | "whatsapp", string> = {
  instagram: siInstagram.path,
  facebook: siFacebook.path,
  tiktok: siTiktok.path,
  youtube: siYoutube.path,
  x: siX.path,
  threads: siThreads.path,
  whatsapp: siWhatsapp.path,
};

export function BrandIcon({ type, className }: { type: SocialType | "whatsapp"; className?: string }) {
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false" className={className}>
      <path d={PATHS[type]} />
    </svg>
  );
}
