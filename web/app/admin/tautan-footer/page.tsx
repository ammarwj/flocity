import type { Metadata } from "next";
import { Link2Icon, MailIcon, MapPinIcon, PhoneIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { PageHeader } from "@/components/shell/page-header";
import { AccessDenied } from "@/components/admin/access-denied";
import { BrandIcon } from "@/components/site/brand-icon";
import { FooterLinkFormDialog } from "@/components/admin/footer-link-form-dialog";
import { DeleteFooterLinkButton } from "@/components/admin/delete-footer-link-button";
import { listAdminFooterLinks } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import { FOOTER_LINK_TYPE_LABELS, footerLinkHref, footerLinkText, isSocialType } from "@/lib/footer-links";
import type { AdminFooterLink } from "@/lib/api/admin-types";
import type { FooterLinkType } from "@/lib/api/types";

/** Di balik login: tidak ada yang bisa di-prerender (lihat `app/admin/kategori/page.tsx`). */
export const instant = false;

export const metadata: Metadata = { title: "Tautan footer" };

async function loadLinks(): Promise<AdminFooterLink[] | "forbidden"> {
  try {
    return await listAdminFooterLinks();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Tiga kelompok, sama persis dengan tiga tempat di footer, supaya admin
 * tahu di mana tautan yang ia tambahkan akan muncul. Urutan di dalam tiap
 * kelompok dari server (`sort_order`, lalu umur baris).
 */
const SECTIONS: { title: string; where: string; match: (type: FooterLinkType) => boolean }[] = [
  {
    title: "Media sosial",
    where: "Ikon di bawah nama Flocity.",
    match: (type) => isSocialType(type),
  },
  {
    title: "Hubungi kami",
    where: "Kolom paling kanan: WhatsApp, telepon, email, dan alamat.",
    match: (type) => type === "whatsapp" || type === "phone" || type === "email" || type === "address",
  },
  {
    title: "Tautan lain",
    where: "Baris paling bawah, di samping Peta situs.",
    match: (type) => type === "link",
  },
];

function TypeIcon({ type }: { type: FooterLinkType }) {
  const className = "size-[18px]";
  if (isSocialType(type) || type === "whatsapp") return <BrandIcon type={type} className={className} />;
  const Icon = type === "phone" ? PhoneIcon : type === "email" ? MailIcon : type === "address" ? MapPinIcon : Link2Icon;
  return <Icon className={className} aria-hidden />;
}

/**
 * Kelola media sosial, kontak, dan tautan lain di footer situs. Gate
 * `footer_links.manage` diputuskan API; 403 jadi `AccessDenied` dengan NOL
 * data. Izin itu sengaja tidak di lantai role `admin`, jadi pesannya
 * menyebut siapa yang bisa memberikannya.
 */
export default async function AdminFooterLinksPage() {
  const result = await loadLinks();

  if (result === "forbidden") {
    return (
      <div className="fc-page">
        <PageHeader title="Tautan footer" />
        <div className="mt-8">
          <AccessDenied message="Anda belum diberi izin mengelola tautan footer. Minta super admin memberikan izin “Mengelola media sosial, kontak, dan tautan di footer situs” ke akun Anda." />
        </div>
      </div>
    );
  }

  const shown = result.filter((link) => link.is_published).length;

  return (
    <div className="fc-page">
      <PageHeader
        title="Tautan footer"
        description={`Media sosial, kontak, dan tautan lain di bagian bawah setiap halaman publik. ${shown} dari ${result.length} sedang tampil.`}
        actions={<FooterLinkFormDialog mode="create" />}
      />

      <div className="mt-8 grid gap-6 xl:grid-cols-3">
        {SECTIONS.map((section) => {
          const rows = result.filter((link) => section.match(link.type));
          return (
            <section
              key={section.title}
              aria-labelledby={`sec-${section.title}`}
              className="flex flex-col rounded-card bg-fc-surface shadow-fc-card"
            >
              <header className="border-b border-fc-line px-6 pt-5 pb-4">
                <h2 id={`sec-${section.title}`} className="text-fc-h3-card font-semibold text-fc-ink">
                  {section.title}
                </h2>
                <p className="mt-0.5 text-fc-body-sm text-fc-muted">{section.where}</p>
              </header>

              {rows.length === 0 ? (
                <p className="px-6 py-8 text-fc-body text-fc-muted">
                  Belum ada. Selama kosong, bagian ini tidak tampil di footer.
                </p>
              ) : (
                <ul>
                  {rows.map((link) => {
                    const href = footerLinkHref(link);
                    const name = FOOTER_LINK_TYPE_LABELS[link.type];
                    return (
                      <li
                        key={link.ulid}
                        className="flex items-start gap-3 border-b border-fc-line px-6 py-4 last:border-b-0"
                      >
                        <span className="mt-0.5 grid size-9 shrink-0 place-items-center rounded-dot bg-fc-bg-hero text-fc-ink-soft">
                          <TypeIcon type={link.type} />
                        </span>
                        <div className="min-w-0 flex-1">
                          <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span className="text-fc-body font-semibold text-fc-ink">
                              {link.type === "link" ? footerLinkText(link) : name}
                            </span>
                            {!link.is_published && <Badge variant="outline">Disembunyikan</Badge>}
                          </div>
                          <p className="mt-0.5 text-fc-body-sm [overflow-wrap:anywhere] whitespace-pre-line text-fc-muted">
                            {link.type !== "link" && link.label ? `${link.label}: ` : ""}
                            {href && link.type !== "phone" && link.type !== "email" ? (
                              <a
                                href={href}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="hover:text-fc-primary hover:underline"
                              >
                                {link.value}
                              </a>
                            ) : (
                              link.value
                            )}
                          </p>
                          <p className="mt-0.5 text-fc-body-sm text-fc-muted tabular-nums">
                            Urutan {link.sort_order}
                          </p>
                        </div>
                        <div className="flex shrink-0 gap-2">
                          <FooterLinkFormDialog mode="edit" link={link} />
                          <DeleteFooterLinkButton
                            ulid={link.ulid}
                            name={link.type === "link" ? footerLinkText(link) : `${name} ${link.value}`}
                          />
                        </div>
                      </li>
                    );
                  })}
                </ul>
              )}
            </section>
          );
        })}
      </div>
    </div>
  );
}
