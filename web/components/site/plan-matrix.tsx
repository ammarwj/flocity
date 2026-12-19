import { CheckIcon, MinusIcon } from "lucide-react";
import { formatRupiah } from "@/lib/utils";
import type { PublicPlan } from "@/lib/api/types";

/**
 * Tabel perbandingan lengkap di `/paket` — tempat SEMUA fitur tiap paket
 * dicantumkan, supaya kartu `PlanLadder` di atasnya boleh menampilkan
 * selisihnya saja tanpa ada informasi yang hilang.
 *
 * Baris disusun dari gabungan fitur seluruh paket, urutan kemunculan
 * pertama (paket murah dulu), dipisah dua kelompok: batas angka lalu
 * fitur ya/tidak. Semua isi dari `GET /api/plans` — nol hardcode.
 *
 * Sel kosong ditulis "Tidak termasuk" untuk pembaca layar, bukan sel
 * kosong: "belum diisi" ≠ "tidak tersedia di paket ini" (CLAUDE.md).
 */
export function PlanMatrix({ plans }: { plans: PublicPlan[] }) {
  if (plans.length === 0) return null;

  const ordered = [...plans].sort((a, b) => a.sort_order - b.sort_order);

  const rows = new Map<string, { name: string; type: "limit" | "boolean" }>();
  for (const plan of ordered) {
    for (const feature of plan.features) {
      if (!rows.has(feature.key)) {
        rows.set(feature.key, { name: feature.name, type: feature.type as "limit" | "boolean" });
      }
    }
  }
  const limitRows = [...rows].filter(([, row]) => row.type === "limit");
  const booleanRows = [...rows].filter(([, row]) => row.type === "boolean");

  const cell = (plan: PublicPlan, key: string) => {
    const feature = plan.features.find((item) => item.key === key);
    if (feature?.type === "limit" && feature.enabled) {
      return (
        <span className="font-semibold text-fc-ink">
          {feature.value ?? 0} {feature.unit ?? ""}
        </span>
      );
    }
    if (feature?.type === "boolean" && feature.enabled) {
      return (
        <>
          <CheckIcon className="mx-auto size-5 text-fc-primary" aria-hidden="true" />
          <span className="sr-only">Termasuk</span>
        </>
      );
    }
    return (
      <>
        <MinusIcon className="mx-auto size-4 text-fc-muted" aria-hidden="true" />
        <span className="sr-only">Tidak termasuk</span>
      </>
    );
  };

  const group = (label: string, list: typeof limitRows) =>
    list.length === 0 ? null : (
      <tbody>
        <tr>
          <th
            scope="colgroup"
            colSpan={ordered.length + 1}
            className="bg-fc-bg px-5 pb-3 pt-7 text-left text-fc-body-sm font-semibold text-fc-ink"
          >
            {label}
          </th>
        </tr>
        {list.map(([key, row]) => (
          <tr key={key} className="border-b border-fc-line last:border-b-0">
            <th
              scope="row"
              className="bg-fc-surface px-5 py-3.5 text-left font-normal text-fc-ink-soft"
            >
              {row.name}
            </th>
            {ordered.map((plan) => (
              <td key={plan.id} className="bg-fc-surface px-4 py-3.5 text-center">
                {cell(plan, key)}
              </td>
            ))}
          </tr>
        ))}
      </tbody>
    );

  return (
    <section id="perbandingan" aria-labelledby="perbandingan-judul" className="scroll-mt-8">
      <h2
        id="perbandingan-judul"
        className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]"
      >
        Perbandingan lengkap
      </h2>
      <p className="mt-3 max-w-[540px] text-fc-body text-fc-muted">
        Semua fitur dan batas setiap paket dalam satu tabel.
      </p>

      {/* Tabel melebar di ponsel: gulir di dalam wadahnya sendiri, bukan
          mendorong halaman melebihi lebar layar. `relative` wajib: label
          `sr-only` di sel berposisi absolut, dan tanpa containing block di
          sini ia dihitung terhadap halaman — terukur `scrollWidth` 598 di
          viewport 390. */}
      <div className="relative mt-8 overflow-x-auto rounded-card bg-fc-surface shadow-fc-card">
        <table className="w-full min-w-[640px] border-collapse text-fc-body-sm">
          <thead>
            <tr className="border-b border-fc-line">
              <th scope="col" className="px-5 py-5 text-left align-bottom">
                <span className="sr-only">Fitur</span>
              </th>
              {ordered.map((plan) => (
                <th key={plan.id} scope="col" className="px-4 py-5 text-center align-bottom">
                  <span className="block text-fc-h3-card font-semibold text-fc-ink">
                    {plan.name}
                  </span>
                  <span className="mt-1 block font-normal text-fc-muted">
                    {plan.price_monthly === 0
                      ? "Gratis"
                      : `${formatRupiah(plan.price_monthly)} per bulan`}
                  </span>
                </th>
              ))}
            </tr>
          </thead>
          {group("Batas", limitRows)}
          {group("Fitur", booleanRows)}
        </table>
      </div>
    </section>
  );
}
