import Link from "next/link";
import { Button } from "@/components/ui/button";
import { EntityCard } from "@/components/directory/entity-card";
import { getLatestEntities } from "@/lib/api/directory";

/**
 * "Baru di Flo City" — empat entitas yang terakhir dipublikasikan.
 *
 * Di mockup section ini bernama "Entitas pilihan", tetapi API belum punya
 * konsep kurasi: tidak ada admin yang memilih, tidak ada kolom unggulan.
 * Menyebut daftar terbaru sebagai "pilihan" adalah klaim editorial yang
 * tidak pernah dibuat siapa pun — dan pemilik entitas yang tidak muncul
 * akan bertanya siapa yang memilih. Judulnya mengikuti isinya.
 *
 * Kartu iklan TIDAK disisipkan di sini walau mockup menaruh label
 * "Sponsor" di salah satu kartu: keputusan user 2026-12-17, iklan hidup
 * di slot terpisah (`SponsoredSlot`), daftar entitas tetap murni.
 *
 * Kosong → section tidak dirender sama sekali. Judul tanpa kartu di
 * bawahnya adalah "panel kosong yang menyisakan label sendirian".
 */
export async function LatestEntities() {
  const entities = await getLatestEntities(4);
  if (entities.length === 0) return null;

  return (
    <section
      aria-labelledby="baru-heading"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <div className="mb-7 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2
            id="baru-heading"
            className="text-fc-h2 font-bold text-fc-ink max-[900px]:text-[28px]"
          >
            Baru di Flo City
          </h2>
          <p className="mt-3 text-fc-body text-fc-muted">
            Profil yang paling akhir dipublikasikan pemiliknya.
          </p>
        </div>
        {/* Bentuk yang sama dengan "Lihat semua paket": dua tautan "lihat
            semua" di kepala section tidak boleh punya dua rupa. */}
        <Button variant="outline" render={<Link href="/direktori" />}>
          Buka direktori
        </Button>
      </div>

      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
      >
        {entities.map((entity) => (
          <EntityCard key={entity.id} entity={entity} />
        ))}
      </div>
    </section>
  );
}

export function LatestEntitiesFallback() {
  return (
    <div
      aria-hidden="true"
      className="mx-auto max-w-[1280px] px-16 pb-18 max-[900px]:px-6 max-[900px]:pb-12"
    >
      <div className="mb-7 h-[88px]" />
      <div
        className="grid gap-[18px]"
        style={{ gridTemplateColumns: "repeat(auto-fit, minmax(250px, 1fr))" }}
      >
        {[0, 1, 2, 3].map((item) => (
          <div key={item} className="h-[250px] rounded-card bg-fc-bg-hero" />
        ))}
      </div>
    </div>
  );
}
