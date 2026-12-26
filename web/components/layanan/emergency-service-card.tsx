import Link from "next/link";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { resolveIcon } from "@/lib/icons";
import { formatVerifiedDate, regionLabel } from "@/lib/layanan-format";
import { linkDisplay, linkHref } from "@/lib/entity-links";
import type { PublicService } from "@/lib/api/types";

/**
 * Kartu halaman darurat — berbeda dari `PublicServiceCard`: nomor
 * telepon adalah elemen terbesar di kartu dan tombol "Telepon" (`tel:`)
 * adalah aksi utama yang langsung terlihat tanpa scroll atau membuka
 * detail dulu (brief Tahap 4 — dibuka orang panik, sering di ponsel,
 * sering sinyal buruk). Nomor telepon dicetak dengan `tabular-nums`
 * supaya angkanya tidak bergeser dan mudah dibaca tanpa zoom.
 *
 * Wilayah WAJIB tampil (bukan hiasan): banyak layanan darurat bernama
 * sama ("Ambulans") di kabupaten berbeda, dan nomor yang benar hanya
 * bisa dipilih warga kalau wilayahnya terlihat.
 */
export function EmergencyServiceCard({ service }: { service: PublicService }) {
  const Icon = resolveIcon(service.category?.icon);
  const region = regionLabel(service.region);
  const websiteHref = service.website_url ? linkHref("website", service.website_url) : null;

  return (
    <div className="flex flex-col gap-4 rounded-card bg-fc-surface p-6 shadow-fc-card">
      <div className="flex items-start justify-between gap-3">
        <div>
          <div className="flex items-center gap-2">
            {/* eslint-disable-next-line react-hooks/static-components -- registry ikon dari data (lib/icons.ts), bukan komponen baru per render */}
            <Icon aria-hidden="true" className="size-5 text-fc-danger" />
            {service.category && <Badge>{service.category.name}</Badge>}
          </div>
          <h3 className="mt-2 text-fc-h3-card font-semibold text-fc-ink">{service.name}</h3>
          {region && <p className="mt-1 text-fc-body-sm text-fc-muted">{region}</p>}
        </div>
      </div>

      <p className="text-[28px] font-extrabold tracking-[-0.5px] text-fc-ink tabular-nums">
        {service.phone}
      </p>

      <div className="flex flex-wrap items-center gap-2.5">
        <Button variant="danger" size="lg" render={<a href={`tel:${service.phone}`} />}>
          Telepon
        </Button>
        <Link
          href={`/layanan/${service.slug}`}
          className="inline-flex min-h-11 items-center text-fc-btn font-semibold text-fc-primary hover:underline"
        >
          Lihat detail
        </Link>
      </div>

      {service.alt_phones && service.alt_phones.length > 0 && (
        <div className="flex flex-wrap items-center gap-x-1 gap-y-1 text-fc-body-sm text-fc-muted">
          <span>Nomor lain:</span>
          {service.alt_phones.map((altPhone) => (
            // `inline-flex min-h-11` — CLAUDE.md "target sentuh ≥44px". Tinggi
            // alami teks ini 16px; ditimpa tanpa mengubah tipografinya.
            <a
              key={altPhone}
              href={`tel:${altPhone}`}
              className="inline-flex min-h-11 items-center font-medium text-fc-ink-soft hover:text-fc-primary"
            >
              {altPhone}
            </a>
          ))}
        </div>
      )}

      {websiteHref && (
        <div className="flex items-center gap-x-1 text-fc-body-sm text-fc-muted">
          <span className="shrink-0">Situs web:</span>
          <a
            href={websiteHref}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex min-h-11 min-w-0 items-center font-medium text-fc-ink-soft hover:text-fc-primary"
          >
            <span className="truncate">
              {linkDisplay({ type: "website", value: websiteHref, label: null })}
            </span>
          </a>
        </div>
      )}

      <p className="text-fc-body-sm text-fc-muted">
        Sumber: {service.source} · Diverifikasi {formatVerifiedDate(service.last_verified_at)}
      </p>
    </div>
  );
}
