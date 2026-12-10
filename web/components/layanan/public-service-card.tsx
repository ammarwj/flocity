import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { resolveIcon } from "@/lib/icons";
import { formatVerifiedDate, regionLabel } from "@/lib/layanan-format";
import type { PublicService } from "@/lib/api/types";

/**
 * Kartu layanan publik — server component murni, tanpa interaksi.
 * Berbeda dari `EntityCard`: `PublicServiceCategoryResource` tidak
 * membawa `tint` (hanya `icon`), jadi thumbnail di sini memakai ikon di
 * atas tint netral, bukan plate warna kategori.
 *
 * Sumber + tanggal verifikasi dicetak di kartu juga, bukan hanya di
 * detail — acceptance criteria "tiap layanan mencantumkan sumber data
 * dan tanggal verifikasi terakhir" tidak membatasi ke satu halaman, dan
 * warga sering memutuskan dari daftar tanpa membuka detail.
 */
export function PublicServiceCard({ service }: { service: PublicService }) {
  const Icon = resolveIcon(service.category?.icon);
  const region = regionLabel(service.region);

  return (
    <Link
      href={`/layanan/${service.slug}`}
      className="group flex flex-col overflow-hidden rounded-card bg-fc-surface shadow-fc-card transition-transform duration-200 hover:-translate-y-1 focus-visible:-translate-y-1"
    >
      <div aria-hidden="true" className="flex h-[130px] items-center justify-center bg-fc-tint-default">
        {/* eslint-disable-next-line react-hooks/static-components -- registry ikon dari data (lib/icons.ts), bukan komponen baru per render */}
        <Icon className="size-10 text-fc-primary" />
      </div>
      <div className="flex flex-1 flex-col gap-3 p-5">
        <div>
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">{service.name}</h3>
          <p className="mt-2 text-fc-body-sm text-fc-muted">
            {service.phone}
            {region ? ` · ${region}` : ""}
          </p>
        </div>
        <div className="mt-auto flex flex-wrap items-center gap-1.5">
          {service.category && <Badge>{service.category.name}</Badge>}
        </div>
        <p className="text-fc-body-sm text-fc-muted">
          Sumber: {service.source} · Diverifikasi {formatVerifiedDate(service.last_verified_at)}
        </p>
      </div>
    </Link>
  );
}
