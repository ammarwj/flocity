import Link from "next/link";
import { Button } from "@/components/ui/button";

/**
 * Panel CTA penutup beranda — satu dari tiga tempat teks dipusatkan
 * (skill design-system §4: hero, kepala section paket, panel CTA akhir).
 *
 * Tombolnya `default` (biru), BUKAN `accent` kuning seperti di mockup:
 * "Daftar Gratis" di `SiteNav` sudah memegang satu-satunya aksen kuning
 * halaman ini. Dua tombol kuning berarti tidak ada yang penting.
 *
 * Latar `bg-hero` + radius `panel-lg` + bayangan `panel` — tiga token yang
 * memang disediakan untuk panel CTA besar. Mockup memakai `#DCE9FA` yang
 * tidak punya token; `bg-hero` adalah biru terdekat yang sudah ada.
 */
export function FinalCta() {
  return (
    <section className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12">
      <div className="rounded-panel-lg bg-fc-bg-hero px-8 py-16 text-center shadow-fc-panel max-[900px]:px-6 max-[900px]:py-12">
        <h2 className="text-fc-h2-lg font-bold text-fc-ink max-[900px]:text-[28px]">
          Siap tampil di Flo City?
        </h2>
        <p className="mx-auto mt-3 max-w-[540px] text-fc-lead text-fc-ink-soft">
          Gratis, tanpa kartu kredit, dan selesai dalam beberapa menit.
        </p>
        <Button size="lg" className="mt-7" render={<Link href="/daftar" />}>
          Buat profil gratis
        </Button>
      </div>
    </section>
  );
}
