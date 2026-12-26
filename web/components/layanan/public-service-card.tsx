import Link from "next/link";
import { Globe, Phone } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { resolveIcon } from "@/lib/icons";
import { formatVerifiedDate, regionLabel } from "@/lib/layanan-format";
import { linkHref } from "@/lib/entity-links";
import type { PublicService } from "@/lib/api/types";

/**
 * Kartu layanan publik: server component murni. Nomor telepon adalah
 * elemen terbesar, karena itu yang dicari warga di halaman ini. Tidak ada
 * pita thumbnail seperti `EntityCard`: layanan tidak punya foto, dan pita
 * berisi ikon hanya mengulang kategorinya.
 *
 * Sumber + tanggal verifikasi dicetak di kartu juga, bukan hanya di
 * detail — acceptance criteria "tiap layanan mencantumkan sumber data
 * dan tanggal verifikasi terakhir" tidak membatasi ke satu halaman, dan
 * warga sering memutuskan dari daftar tanpa membuka detail.
 *
 * Kartunya BUKAN satu `<Link>` (tautan di dalam tautan tidak sah). Judul
 * yang menautkan ke detail, areanya direntangkan ke seluruh kartu lewat
 * `after:inset-0`; tautan kontak duduk di atasnya dengan `z-10`.
 *
 * `emergency` untuk `/layanan/darurat`: susunan sama, tetapi nomornya
 * lebih besar dan "Telepon" merah serta lebih lebar dari "Situs web",
 * karena halaman itu dibuka orang yang sedang panik. Wilayah WAJIB
 * tampil: "Ambulans" ada di banyak kabupaten, dan nomor yang benar hanya
 * bisa dipilih kalau wilayahnya terlihat.
 */
export function PublicServiceCard({
  service,
  emergency = false,
}: {
  service: PublicService;
  emergency?: boolean;
}) {
  const Icon = resolveIcon(service.category?.icon);
  const region = regionLabel(service.region);
  const altPhones = service.alt_phones ?? [];
  const websiteHref = service.website_url ? linkHref("website", service.website_url) : null;

  return (
    <div className="relative flex flex-col rounded-card bg-fc-surface p-5 shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-within:-translate-y-1">
      <div className="flex items-center gap-3">
        <div
          aria-hidden="true"
          className={`flex size-12 shrink-0 items-center justify-center rounded-icon ${
            emergency ? "bg-fc-danger-bg text-fc-danger" : "bg-fc-tint-default text-fc-primary"
          }`}
        >
          {/* eslint-disable-next-line react-hooks/static-components -- registry ikon dari data (lib/icons.ts), bukan komponen baru per render */}
          <Icon className="size-6" />
        </div>
        <div className="min-w-0">
          <h3 className="text-fc-h3-card leading-snug font-semibold text-fc-ink [overflow-wrap:anywhere]">
            <Link href={`/layanan/${service.slug}`} className="after:absolute after:inset-0">
              {service.name}
            </Link>
          </h3>
          {service.category && (
            <p className="text-fc-body-sm text-fc-muted">{service.category.name}</p>
          )}
        </div>
      </div>

      {region && <p className="mt-4 text-fc-body-sm text-fc-ink-soft">{region}</p>}
      {service.operating_hours?.always_open && (
        <Badge variant="ok" className="mt-2.5">Buka 24 jam</Badge>
      )}

      <div className="mt-auto pt-5">
        <p
          className={`leading-tight text-fc-ink tabular-nums [overflow-wrap:anywhere] ${
            emergency
              ? "text-[28px] font-extrabold tracking-[-0.5px]"
              : "text-[22px] font-bold tracking-[-0.3px]"
          }`}
        >
          {service.phone}
        </p>
        {altPhones.length > 0 && (
          <div className="flex flex-wrap items-center gap-x-2.5 text-fc-body-sm text-fc-muted">
            <span>Nomor lain:</span>
            {altPhones.map((phone) => (
              <a
                key={phone}
                href={`tel:${phone}`}
                className="relative z-10 inline-flex min-h-11 items-center font-medium text-fc-primary tabular-nums hover:underline"
              >
                {phone}
              </a>
            ))}
          </div>
        )}

        <div className={`flex flex-wrap gap-2 ${altPhones.length > 0 ? "mt-1" : "mt-4"}`}>
          <Button
            variant={emergency ? "danger" : "default"}
            className={`relative z-10 px-3 ${emergency ? "flex-2" : "flex-1"}`}
            render={<a href={`tel:${service.phone}`} aria-label={`Telepon ${service.name}`} />}
          >
            <Phone aria-hidden="true" />
            Telepon
          </Button>
          {websiteHref && (
            <Button
              variant="outline"
              className="relative z-10 flex-1 px-3"
              render={
                <a
                  href={websiteHref}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label={`Situs web ${service.name}`}
                />
              }
            >
              <Globe aria-hidden="true" />
              Situs web
            </Button>
          )}
        </div>

        <div className="mt-5 border-t border-fc-line pt-3.5 text-fc-body-sm text-fc-muted">
          <p>Diverifikasi {formatVerifiedDate(service.last_verified_at)}</p>
          <p className="[overflow-wrap:anywhere]">Sumber: {service.source}</p>
        </div>
      </div>
    </div>
  );
}
