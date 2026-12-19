import Link from "next/link";
import { Button } from "@/components/ui/button";
import { EmergencyServiceCard } from "@/components/layanan/emergency-service-card";
import { getHomeEmergencyServices } from "@/lib/api/public-services";

/**
 * Panel layanan darurat beranda. Kartunya SAMA dengan `/layanan/darurat`
 * (`EmergencyServiceCard`), bukan versi ringkas: syarat Phase 3 "tiap
 * layanan mencantumkan sumber data dan tanggal verifikasi terakhir"
 * berlaku di setiap tempat nomor darurat tampil, dan nomor telepon yang
 * besar + tombol "Telepon" adalah hal yang dicari orang panik — memotong
 * keduanya demi rapi berarti beranda jadi tempat yang lebih buruk untuk
 * menelepon ambulans daripada halaman darurat.
 *
 * Nomor TIDAK hardcode (CLAUDE.md "nomor layanan darurat tidak
 * hardcode") — dibaca dari `/api/public-services?emergency=1`, yang
 * hanya mengembalikan layanan terbit dan terverifikasi.
 *
 * Kosong → panel tetap tampil tanpa kartu, dengan tombol ke halaman
 * darurat. Beda dengan "Baru di Flo City" yang hilang saat kosong:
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
      <div className="rounded-panel bg-fc-danger-bg p-10 max-[900px]:p-6">
        <div className="mb-7 flex flex-wrap items-center justify-between gap-5">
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
            <p className="mt-2 text-fc-body text-fc-ink-soft">
              Gratis, tanpa login, dan setiap nomor mencantumkan sumbernya.
            </p>
          </div>
          <Button variant="danger" render={<Link href="/layanan/darurat" />}>
            Semua nomor darurat
          </Button>
        </div>

        {services.length > 0 && (
          <div
            className="grid gap-[18px]"
            style={{ gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))" }}
          >
            {services.map((service) => (
              <EmergencyServiceCard key={service.ulid} service={service} />
            ))}
          </div>
        )}
      </div>
    </section>
  );
}

export function EmergencyPreviewFallback() {
  return (
    <div
      aria-hidden="true"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <div className="h-[420px] rounded-panel bg-fc-danger-bg" />
    </div>
  );
}
