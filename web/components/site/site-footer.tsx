import { Suspense } from "react";
import Link from "next/link";
import { cacheLife } from "next/cache";
import { MailIcon, MapPinIcon, PhoneIcon } from "lucide-react";
import { BrandIcon } from "@/components/site/brand-icon";
import { SiteLogo, SiteWordmark } from "@/components/site/site-logo";
import { getFooterLinks } from "@/lib/api/footer-links";
import {
  FOOTER_LINK_TYPE_LABELS,
  footerLinkText,
  groupFooterLinks,
  isExternalFooterLink,
  type GroupedFooterLinks,
} from "@/lib/footer-links";
import type { FooterLink } from "@/lib/api/types";
import { DISPLAY_TIME_ZONE } from "@/lib/utils";

/**
 * Footer halaman publik. Server component murni.
 *
 * Dipasang di tiap halaman yang memakai `SiteNav`, BUKAN di root layout:
 * root layout juga membungkus dashboard dan admin yang punya bingkainya
 * sendiri.
 *
 * Isi tetap (kolom navigasi) ditulis di sini karena menunjuk halaman yang
 * benar-benar ada. Isi milik Flocity sebagai lembaga (media sosial,
 * WhatsApp, email, alamat, tautan lain) datang dari `GET /api/footer-links`
 * dan dikelola admin di `/admin/tautan-footer`, jadi mengganti nomor
 * layanan tidak butuh deploy. Bagian itu dibungkus `<Suspense>`: API yang
 * lambat atau mati tidak boleh menahan atau merusak footer di setiap
 * halaman, dan kolom yang kosong tidak menyisakan judulnya sendirian.
 *
 * Satu elemen berani: peta kepulauan dari hero, diulang sebagai titik-titik
 * pucat di dasar footer. Halaman dibuka dan ditutup oleh benda yang sama,
 * cakupan seluruh Indonesia. Warnanya `bg-hero` rata (bukan gradient peta)
 * lewat `mask-image`, dari `public/map-indonesia-dots.svg` yang diturunkan
 * dari `map-indonesia.svg` tanpa lapisan bayangannya.
 *
 * Latar putih penuh lebar, isi dibatasi 1280px (skill design-system §4).
 */
const columns = [
  {
    title: "Jelajahi",
    links: [
      { href: "/direktori", label: "Direktori" },
      { href: "/layanan", label: "Layanan publik" },
      { href: "/layanan/darurat", label: "Layanan darurat" },
    ],
  },
  {
    title: "Untuk pemilik entitas",
    links: [
      { href: "/paket", label: "Paket berlangganan" },
      { href: "/daftar", label: "Buat profil gratis" },
      { href: "/masuk", label: "Masuk ke dashboard" },
      { href: "/#faq", label: "Pertanyaan umum" },
    ],
  },
] as const;

const linkClass =
  "inline-flex min-h-11 items-center text-fc-footer leading-snug text-fc-ink-soft transition-colors hover:text-fc-primary";

export function SiteFooter() {
  return (
    <footer className="relative mt-auto overflow-hidden border-t border-fc-line bg-fc-surface">
      <div className="relative mx-auto max-w-[1280px] px-16 pt-16 pb-14 max-[900px]:px-6 max-[900px]:pt-12 max-[900px]:pb-10">
        {/* Peta mengisi blok ini di belakang kolom, BUKAN memesan ruang
            sendiri: tinggi footer ditentukan isinya, peta yang menyesuaikan
            (`contain`, menempel di dasar). Ruang kosong khusus peta di bawah
            kolom sudah dicoba dan membuat footer terlalu tinggi.
            `relative` pada grid di bawahnya membuat teks dicat di atas peta. */}
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-x-16 top-6 bottom-0 bg-fc-bg-hero [mask-image:url(/map-indonesia-dots.svg)] [mask-position:right_bottom] [mask-repeat:no-repeat] [mask-size:contain] max-[900px]:inset-x-6"
        />

        <div className="relative flex flex-wrap gap-x-16 gap-y-10 max-[900px]:gap-x-8">
          <div className="flex-[1_1_300px]">
            <Link href="/" className="inline-flex min-h-11 items-center">
              <Suspense fallback={<SiteWordmark placement="footer" />}>
                <SiteLogo placement="footer" />
              </Suspense>
            </Link>
            <p className="mt-2 max-w-[34ch] text-fc-body text-fc-muted">
              Direktori digital dan pusat informasi untuk seluruh Indonesia.
            </p>
            <Suspense fallback={null}>
              <SocialRow />
            </Suspense>
          </div>

          {columns.map((column) => (
            <nav
              key={column.title}
              aria-label={column.title}
              className="min-w-[160px] max-[900px]:min-w-0 max-[900px]:flex-[1_1_130px]"
            >
              <h2 className="text-fc-footer font-semibold text-fc-ink">{column.title}</h2>
              <ul className="mt-2">
                {column.links.map((link) => (
                  <li key={link.href}>
                    <Link href={link.href} className={linkClass}>
                      {link.label}
                    </Link>
                  </li>
                ))}
              </ul>
            </nav>
          ))}

          <Suspense fallback={null}>
            <ContactColumn />
          </Suspense>
        </div>
      </div>

      <div className="relative border-t border-fc-line bg-fc-surface">
        <div className="mx-auto flex max-w-[1280px] flex-wrap items-center justify-between gap-x-6 gap-y-1 px-16 py-2 text-fc-body-sm text-fc-muted max-[900px]:px-6">
          <span className="py-3">
            © <CopyrightYear /> Flocity oleh Flobamora Technology
          </span>
          <ul className="flex flex-wrap items-center gap-x-6">
            <Suspense fallback={null}>
              <OtherLinks />
            </Suspense>
            <li>
              <a href="/sitemap.xml" className="inline-flex min-h-11 items-center hover:text-fc-primary">
                Peta situs
              </a>
            </li>
          </ul>
        </div>
      </div>
    </footer>
  );
}

/**
 * Satu pembacaan untuk tiga bagian: `getFooterLinks()` dicache dengan tag
 * `footer-links`, jadi tiga pemanggil berbagi satu hasil. Gagal baca
 * dijawab daftar kosong DI LUAR cache, supaya kegagalan sesaat tidak
 * tersimpan berjam-jam sebagai "Flocity tidak punya kontak".
 */
async function loadGroups(): Promise<GroupedFooterLinks> {
  const links = await getFooterLinks().catch((): FooterLink[] => []);
  return groupFooterLinks(links);
}

async function SocialRow() {
  const { social } = await loadGroups();
  if (social.length === 0) return null;

  return (
    <ul className="mt-6 flex flex-wrap gap-2" aria-label="Flocity di media sosial">
      {social.map((link) => {
        const name = FOOTER_LINK_TYPE_LABELS[link.type];
        return (
          <li key={link.ulid}>
            <a
              href={link.href}
              target="_blank"
              rel="noopener noreferrer"
              aria-label={link.label ? `${name}: ${link.label}` : `Flocity di ${name}`}
              className="grid size-11 place-items-center rounded-pill bg-fc-bg-hero text-fc-ink-soft transition-[color,transform] duration-200 hover:-translate-y-0.5 hover:text-fc-primary"
            >
              <BrandIcon type={link.type} className="size-[18px]" />
            </a>
          </li>
        );
      })}
    </ul>
  );
}

function ContactIcon({ type }: { type: FooterLink["type"] }) {
  const className = "mt-[3px] size-4 shrink-0 text-fc-muted";
  if (type === "whatsapp") return <BrandIcon type="whatsapp" className={className} />;
  const Icon = type === "email" ? MailIcon : type === "address" ? MapPinIcon : PhoneIcon;
  return <Icon className={className} aria-hidden />;
}

async function ContactColumn() {
  const { contact } = await loadGroups();
  if (contact.length === 0) return null;

  return (
    <section aria-labelledby="footer-contact" className="min-w-[200px] flex-[0_1_260px]">
      <h2 id="footer-contact" className="text-fc-footer font-semibold text-fc-ink">
        Hubungi kami
      </h2>
      <ul className="mt-2">
        {contact.map((link) => {
          const text = footerLinkText(link);
          const icon = <ContactIcon type={link.type} />;

          if (!link.href) {
            return (
              <li key={link.ulid} className="flex gap-3 py-3 text-fc-footer leading-snug text-fc-ink-soft">
                {icon}
                <span className="max-w-[30ch] whitespace-pre-line">{text}</span>
              </li>
            );
          }

          const external = isExternalFooterLink(link.type);
          return (
            <li key={link.ulid}>
              <a
                href={link.href}
                target={external ? "_blank" : undefined}
                rel={external ? "noopener noreferrer" : undefined}
                aria-label={`${FOOTER_LINK_TYPE_LABELS[link.type]}: ${text}`}
                className={`${linkClass} items-start gap-3 py-3 [overflow-wrap:anywhere]`}
              >
                {icon}
                <span>{text}</span>
              </a>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

async function OtherLinks() {
  const { other } = await loadGroups();

  return other.map((link) => (
    <li key={link.ulid}>
      <a
        href={link.href}
        target="_blank"
        rel="noopener noreferrer"
        className="inline-flex min-h-11 items-center hover:text-fc-primary"
      >
        {footerLinkText(link)}
      </a>
    </li>
  ));
}

/**
 * Tahun berjalan, dicache. `cacheComponents` Next.js 16 menolak
 * `new Date()` di luar cache saat prerender (nilainya akan membeku di
 * waktu build tanpa ada yang tahu), jadi tahun dihitung di dalam
 * `"use cache"` dengan umur harian: berganti sendiri saat tahun baru.
 */
async function CopyrightYear() {
  "use cache";
  cacheLife("days");
  return <>{new Intl.DateTimeFormat("id-ID", { year: "numeric", timeZone: DISPLAY_TIME_ZONE }).format(new Date())}</>;
}
