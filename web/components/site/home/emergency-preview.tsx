import Link from "next/link";
import { Button } from "@/components/ui/button";
import { resolveIcon } from "@/lib/icons";
import { formatVerifiedDate } from "@/lib/layanan-format";
import { getHomeEmergencyServices } from "@/lib/api/public-services";
import type { PublicService } from "@/lib/api/types";

/**
 * Panel layanan darurat beranda: judul di kiri, daftar nomor di kanan
 * dalam satu lembar putih. Berbentuk BARIS, bukan kartu
 * `EmergencyServiceCard` dari `/layanan/darurat`: grid kartu membuat satu
 * layanan melebar selebar panel dan separuhnya kosong, sedangkan baris
 * terlihat wajar untuk satu sampai empat layanan.
 *
 * Yang TIDAK boleh hilang dari baris ini: nomor telepon besar, tombol
 * "Telepon", wilayah (layanan bernama sama ada di banyak kabupaten),
 * sumber data, dan tanggal verifikasi terakhir (syarat Phase 3, berlaku
 * di setiap tempat nomor darurat tampil). Nomor lain dan situs web cukup
 * di halaman detail, dibuka lewat nama layanan.
 *
 * Nomor TIDAK hardcode (CLAUDE.md "nomor layanan darurat tidak
 * hardcode") — dibaca dari `/api/public-services?emergency=1`, yang
 * hanya mengembalikan layanan terbit dan terverifikasi.
 *
 * Kosong → panel tetap tampil tanpa daftar, dengan tombol ke halaman
 * darurat. Beda dengan "Baru di Flocity" yang hilang saat kosong:
 * jalan menuju nomor darurat tidak boleh lenyap dari beranda hanya
 * karena cache sedang kosong.
 */
export async function EmergencyPreview() {
  const services = await getHomeEmergencyServices(4);

  return (
    <section
      aria-labelledby="darurat-heading"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <div className="grid items-center gap-x-10 gap-y-7 rounded-panel bg-fc-danger-bg p-10 max-[900px]:p-6 xl:grid-cols-[280px_minmax(0,1fr)]">
        <div>
          <p className="text-fc-eyebrow font-bold tracking-[1.4px] text-fc-danger uppercase">
            Layanan publik
          </p>
          <h2
            id="darurat-heading"
            className="mt-1 text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
          >
            Butuh bantuan darurat?
          </h2>
          <p className="mt-3 text-fc-body text-fc-ink-soft">
            Gratis, tanpa login, dan setiap nomor mencantumkan sumbernya.
          </p>
          <Button
            variant="outline"
            className="mt-6"
            render={<Link href="/layanan/darurat" />}
          >
            Semua nomor darurat
          </Button>
        </div>

        {services.length > 0 && (
          <ul className="divide-y divide-fc-line rounded-card bg-fc-surface px-7 shadow-fc-card max-[900px]:px-5">
            {services.map((service) => (
              <EmergencyRow key={service.ulid} service={service} />
            ))}
          </ul>
        )}
      </div>
    </section>
  );
}

function EmergencyRow({ service }: { service: PublicService }) {
  const Icon = resolveIcon(service.category?.icon);
  // Cukup kabupaten/kota: rantai lengkap desa sampai provinsi membuat tiap
  // baris empat sampai lima baris teks. Alamat utuhnya di halaman detail.
  const region = service.region.regency?.name ?? service.region.province?.name;
  const place = [service.category?.name, region].filter(Boolean).join(", ");

  return (
    <li className="flex items-center gap-x-6 gap-y-4 py-6 max-md:flex-col max-md:items-stretch">
      <div className="flex min-w-0 flex-1 items-start gap-4">
        <span className="flex size-12 shrink-0 items-center justify-center rounded-icon bg-fc-danger-bg text-fc-danger">
          {/* eslint-disable-next-line react-hooks/static-components -- registry ikon dari data (lib/icons.ts), bukan komponen baru per render */}
          <Icon aria-hidden="true" className="size-6" />
        </span>
        <div className="min-w-0">
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">
            {/* Padding + margin negatif: target sentuh 44px tanpa merenggangkan baris. */}
            <Link
              href={`/layanan/${service.slug}`}
              className="-my-2.5 inline-block py-2.5 wrap-anywhere hover:text-fc-primary"
            >
              {service.name}
            </Link>
          </h3>
          {place && <p className="mt-1 text-fc-body-sm text-fc-ink-soft">{place}</p>}
          <p className="mt-1 text-fc-body-sm wrap-anywhere text-fc-muted">
            Sumber: {service.source}, diverifikasi{" "}
            <span className="whitespace-nowrap">
              {formatVerifiedDate(service.last_verified_at)}
            </span>
          </p>
        </div>
      </div>

      <div className="flex shrink-0 flex-wrap items-center justify-between gap-x-5 gap-y-3">
        <p className="text-[24px] leading-tight font-extrabold tracking-[-0.5px] text-fc-ink tabular-nums">
          {service.phone}
        </p>
        <Button
          variant="danger"
          className="max-md:grow"
          render={<a href={`tel:${service.phone}`} aria-label={`Telepon ${service.name}`} />}
        >
          Telepon
        </Button>
      </div>
    </li>
  );
}

export function EmergencyPreviewFallback() {
  return (
    <div
      aria-hidden="true"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <div className="h-[320px] rounded-panel bg-fc-danger-bg max-xl:h-[400px] max-md:h-[580px]" />
    </div>
  );
}
