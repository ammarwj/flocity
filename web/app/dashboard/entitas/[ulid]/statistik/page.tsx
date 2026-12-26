import type { Metadata } from "next";
import { FilterSegments } from "@/components/shell/filter-bar";
import { PageHeader } from "@/components/shell/page-header";
import { Suspense } from "react";
import { PlanLimitNote } from "@/components/dashboard/plan-limit-note";
import { VisitsChart } from "@/components/dashboard/visits-chart";
import { getEntity } from "@/lib/api/entities";
import { getEntityAnalytics } from "@/lib/api/analytics";
import { ApiError } from "@/lib/api/client";
import { getPlanOffer } from "@/lib/api/plan-offer";
import type { EntityAnalytics } from "@/lib/api/types";
import { AnalyticsSkeleton } from "@/components/dashboard/page-skeletons";

export const metadata: Metadata = { title: "Statistik Entitas" };

/** Pilihan panjang periode; yang melebihi `analytics_history_days` tidak ditawarkan. */
const PERIOD_OPTIONS = [7, 30, 90, 180, 365];

/** Suspense boundary — lihat docblock di profil/page.tsx untuk alasannya. */
export default function EntityAnalyticsPage(
  props: PageProps<"/dashboard/entitas/[ulid]/statistik">
) {
  return (
    <div className="fc-page">
      <PageHeader
        title="Statistik"
        description="Kunjungan dan klik di profil publik."
      />
      <Suspense fallback={<AnalyticsSkeleton />}>
        <EntityAnalyticsContent params={props.params} searchParams={props.searchParams} />
      </Suspense>
    </div>
  );
}

/** Tanggal YYYY-MM-DD digeser N hari — aritmetika kalender murni, tanpa zona waktu. */
function shiftDate(date: string, days: number): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

function formatDate(date: string, short = false): string {
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: short ? "short" : "long",
    ...(short ? {} : { year: "numeric" }),
    timeZone: "UTC",
  }).format(new Date(`${date}T00:00:00Z`));
}

async function EntityAnalyticsContent({
  params,
  searchParams,
}: Pick<PageProps<"/dashboard/entitas/[ulid]/statistik">, "params" | "searchParams">) {
  const { ulid } = await params;
  const { days: daysParam } = await searchParams;
  const entity = await getEntity(ulid);

  let data: EntityAnalytics | null = null;
  let denial: { kind: "plan" | "permission"; message: string | null } | null = null;

  const historyDays = entity.analytics_history_days;
  const options = PERIOD_OPTIONS.filter((d) => d <= historyDays);
  if (options.length === 0 && historyDays > 0) options.push(historyDays);
  const requested = Number(Array.isArray(daysParam) ? daysParam[0] : daysParam);
  const days = options.includes(requested) ? requested : null;

  try {
    // Panggilan pertama tanpa rentang: server memilih jendela bawaan dan
    // mengembalikan `period.to` — jangkar untuk preset, sehingga web tidak
    // menebak "hari ini" menurut zona waktu analitik.
    data = await getEntityAnalytics(ulid);
    if (days !== null && days !== data.period.days) {
      data = await getEntityAnalytics(ulid, {
        from: shiftDate(data.period.to, -(days - 1)),
        to: data.period.to,
      });
    }
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) {
      denial = error.feature
        ? // Judul bawaan sudah menjelaskan paket tanpa statistik; sisanya pakai pesan server.
          { kind: "plan", message: error.feature === "basic_analytics" ? null : error.message }
        : {
            kind: "permission",
            message:
              "Anda tidak berhak melihat statistik entitas ini. Minta pemilik entitas memberi izin membuka statistik.",
          };
    } else {
      throw error;
    }
  }

  if (!data) {
    return (
      <>
        <div className="mt-7 rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
          {denial?.kind === "plan" ? (
            <PlanLimitNote
              entityId={entity.id}
              moduleName="Statistik"
              unit="statistik"
              planName={entity.plan?.name}
              limit={0}
              used={0}
              offer={await getPlanOffer(ulid, { featureKey: "basic_analytics", limit: null, visible: true })}
              message={denial.message}
            />
          ) : (
            <p className="max-w-[640px] text-fc-body text-fc-ink-soft">{denial?.message}</p>
          )}
        </div>
      </>
    );
  }

  const today = new Intl.DateTimeFormat("en-CA", { timeZone: data.period.timezone }).format(
    new Date()
  );
  const points = data.series.map((p) => ({
    dateLabel: formatDate(p.date),
    shortLabel: formatDate(p.date, true),
    views: p.views,
    incomplete: p.date === today,
  }));

  const breakdown = data.breakdown?.items;
  const nf = new Intl.NumberFormat("id-ID");

  return (
    <>
      <div className="mt-7 flex flex-col gap-5">
        <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-fc-body text-fc-ink-soft">
              <span className="font-medium text-fc-ink">{formatDate(data.period.from)}</span>
              {" sampai "}
              <span className="font-medium text-fc-ink">{formatDate(data.period.to)}</span>
            </p>
            {options.length > 1 && (
              <FilterSegments
                label="Panjang periode"
                value={String(data.period.days)}
                options={options.map((option) => ({
                  value: String(option),
                  label: `${option} hari`,
                  href: `/dashboard/entitas/${entity.id}/statistik?days=${option}`,
                }))}
              />
            )}
          </div>
          <p className="mt-3 max-w-[640px] text-fc-body-sm text-fc-muted">
            Angka diperbarui sekali sehari, dini hari, jadi tertinggal sampai sehari: kunjungan hari
            ini baru terhitung besok. Hari dihitung menurut zona waktu {data.period.timezone}.
          </p>
        </div>

        <div className="grid gap-5 md:grid-cols-[1.4fr_1fr]">
          <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <p className="text-fc-body font-medium text-fc-ink-soft">Kunjungan profil</p>
            <p className="mt-1 text-fc-stat font-extrabold tabular-nums text-fc-ink">
              {nf.format(data.summary.views)}
            </p>
            <p className="mt-2 max-w-[48ch] text-fc-body-sm text-fc-muted">
              {data.definitions.views}
            </p>
          </div>
          <div className="rounded-float bg-fc-bg-hero p-6">
            <p className="text-fc-body font-medium text-fc-ink-soft">Pengunjung unik per hari</p>
            <p className="mt-1 text-fc-stat font-extrabold tabular-nums text-fc-ink">
              {nf.format(data.summary.unique_visitors_daily_total)}
            </p>
            <p className="mt-2 max-w-[48ch] text-fc-body-sm text-fc-ink-soft">
              {data.definitions.unique_visitors}
            </p>
          </div>
        </div>

        <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Kunjungan per hari</h2>
          <div className="mt-5">
            <VisitsChart
              points={points}
              summary={`Grafik batang kunjungan per hari, ${formatDate(data.period.from)} sampai ${formatDate(data.period.to)}, total ${data.summary.views} kunjungan.`}
            />
          </div>

          <details className="mt-6">
            <summary className="flex min-h-11 cursor-pointer items-center text-fc-body font-medium text-fc-primary">
              Lihat sebagai tabel
            </summary>
            <div className="mt-3 overflow-x-auto">
              <table className="w-full min-w-[320px] text-left text-fc-body-sm">
                <thead>
                  <tr className="border-b border-fc-line text-fc-muted">
                    <th scope="col" className="py-2 pr-4 font-medium">Tanggal</th>
                    <th scope="col" className="py-2 pr-4 text-right font-medium">Kunjungan</th>
                    <th scope="col" className="py-2 text-right font-medium">Pengunjung unik</th>
                    {breakdown?.map((item) => (
                      <th key={item.key} scope="col" className="py-2 pl-4 text-right font-medium">
                        {item.label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {[...data.series].reverse().map((p) => (
                    <tr key={p.date} className="border-b border-fc-line last:border-b-0">
                      <th scope="row" className="py-2 pr-4 font-normal text-fc-ink-soft">
                        {formatDate(p.date)}
                      </th>
                      <td className="py-2 pr-4 text-right tabular-nums text-fc-ink">{p.views}</td>
                      <td className="py-2 text-right tabular-nums text-fc-ink">
                        {p.unique_visitors}
                      </td>
                      {breakdown?.map((item) => (
                        <td key={item.key} className="py-2 pl-4 text-right tabular-nums text-fc-ink">
                          {p[item.key] ?? 0}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </details>
        </div>

        {breakdown ? (
          <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">Aksi pengunjung</h2>
            <dl className="mt-4 grid gap-x-12 md:grid-cols-2">
              {breakdown.map((item) => (
                <div
                  key={item.key}
                  className="flex items-baseline justify-between gap-4 border-b border-fc-line py-3 md:[&:nth-last-child(-n+2)]:border-b-0 max-md:last:border-b-0"
                >
                  <dt className="text-fc-body text-fc-ink-soft">{item.label}</dt>
                  <dd className="text-fc-lead font-semibold tabular-nums text-fc-ink">
                    {nf.format(item.total)}
                  </dd>
                </div>
              ))}
            </dl>
          </div>
        ) : (
          <div className="rounded-card bg-fc-surface p-7 shadow-fc-card max-[900px]:p-5">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">Aksi pengunjung</h2>
            <p className="mt-1 mb-5 max-w-[70ch] text-fc-body-sm text-fc-muted">
              Klik per jenis (WhatsApp, telepon, katalog, artikel), kiriman formulir, dan unduhan QR.
            </p>
            <PlanLimitNote
              entityId={entity.id}
              moduleName="Rincian aksi pengunjung"
              unit="rincian"
              planName={entity.plan?.name}
              limit={0}
              used={0}
              offer={await getPlanOffer(ulid, { featureKey: "advanced_analytics", limit: null, visible: true })}
            />
          </div>
        )}
      </div>
    </>
  );
}
