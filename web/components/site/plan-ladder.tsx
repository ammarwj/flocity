import Link from "next/link";
import { CheckIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import { yearlySavingText } from "@/lib/plan-pricing";
import type { PublicPlan, PublicPlanFeature } from "@/lib/api/types";

/**
 * Ringkasan paket untuk beranda — tangga, bukan tabel.
 *
 * `PlanComparison` (dipakai `/paket`) mencantumkan SEMUA fitur tiap paket,
 * jadi daftar tumbuh 1 → 7 → 17 → 21 baris dan kartu Premium tiga kali
 * lebih tinggi dari kartu Free. Di beranda yang perlu terbaca adalah
 * "apa yang bertambah kalau naik satu anak tangga", jadi tiap kartu hanya
 * menampilkan selisihnya terhadap paket sebelumnya, dibatasi
 * `VISIBLE_ITEMS`, dan sisanya diarahkan ke `/paket`.
 *
 * Selisih ini murni penyajian — ia membandingkan dua daftar yang sudah
 * diterbitkan API, tidak menghitung ulang batas atau hak akses.
 *
 * Keseimbangan visual datang dari `grid-rows-subgrid`: keempat kartu
 * berbagi empat baris (kepala, harga, daftar, tombol), jadi harga dan
 * tombol sejajar di semua kartu walau deskripsi atau daftarnya berbeda
 * panjang.
 */
const VISIBLE_ITEMS = 4;

const moreLinkClass =
  "mt-3 inline-flex min-h-11 items-center font-semibold text-fc-primary underline-offset-4 hover:underline";

export function PlanLadder({
  plans,
  moreHref = "/paket#perbandingan",
}: {
  plans: PublicPlan[];
  /** Tujuan tautan "N fitur lainnya" — di `/paket` cukup `#perbandingan`. */
  moreHref?: string;
}) {
  if (plans.length === 0) {
    return (
      <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
        <p className="text-fc-body text-fc-muted">
          Belum ada paket yang bisa ditampilkan. Coba beberapa saat lagi.
        </p>
      </div>
    );
  }

  const ordered = [...plans].sort((a, b) => a.sort_order - b.sort_order);
  const paidPlans = ordered.filter((plan) => !plan.is_default && plan.price_monthly > 0);
  const featuredSlug =
    paidPlans.length > 0
      ? paidPlans.reduce((a, b) => (b.price_monthly > a.price_monthly ? b : a)).slug
      : null;

  return (
    <ol
      className="grid gap-x-[18px] gap-y-6"
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(230px, 1fr))" }}
    >
      {ordered.map((plan, index) => (
        <PlanStep
          key={plan.id}
          plan={plan}
          previous={index > 0 ? ordered[index - 1] : null}
          featured={plan.slug === featuredSlug}
          moreHref={moreHref}
        />
      ))}
    </ol>
  );
}

type LadderItem = { key: string; label: string; value: string | null };

/** Fitur yang baru menyala atau batas yang naik dibanding paket sebelumnya.
 * Fitur boolean didahulukan: itu kemampuan baru, sedangkan batas yang naik
 * adalah "lebih banyak dari yang sudah ada". */
function additions(plan: PublicPlan, previous: PublicPlan | null): LadderItem[] {
  const before = new Map<string, PublicPlanFeature>(
    (previous?.features ?? []).map((feature) => [feature.key, feature]),
  );

  const booleans: LadderItem[] = [];
  const limits: LadderItem[] = [];

  for (const feature of plan.features) {
    const prior = before.get(feature.key);
    if (feature.type === "boolean") {
      if (feature.enabled && !prior?.enabled) {
        booleans.push({ key: feature.key, label: feature.name, value: null });
      }
      continue;
    }
    const value = feature.value ?? 0;
    const priorValue = prior?.type === "limit" ? (prior.value ?? 0) : null;
    if (priorValue === null || value > priorValue) {
      limits.push({
        key: feature.key,
        label: feature.name,
        value: `${value} ${feature.unit ?? ""}`.trim(),
      });
    }
  }

  return [...booleans, ...limits];
}

function PlanStep({
  plan,
  previous,
  featured,
  moreHref,
}: {
  plan: PublicPlan;
  previous: PublicPlan | null;
  featured: boolean;
  moreHref: string;
}) {
  const items = additions(plan, previous);
  const shown = items.slice(0, VISIBLE_ITEMS);
  const hidden = items.length - shown.length;

  return (
    <li
      className={
        "row-span-4 grid grid-rows-subgrid gap-5 rounded-card bg-fc-surface p-7 " +
        (featured
          ? "border-2 border-fc-primary shadow-fc-featured"
          : "border-2 border-transparent shadow-fc-card")
      }
    >
      <div>
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">{plan.name}</h3>
          {featured && <Badge variant="sponsor">Paling populer</Badge>}
          {plan.is_default && <Badge variant="outline">Gratis selamanya</Badge>}
        </div>
        {plan.description && (
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">{plan.description}</p>
        )}
      </div>

      <div className="border-b border-fc-line pb-5">
        <p className="text-fc-stat font-extrabold leading-none text-fc-ink">
          {plan.price_monthly === 0 ? "Gratis" : formatRupiah(plan.price_monthly)}
        </p>
        <p className="mt-2 text-fc-body-sm text-fc-muted">
          {plan.price_monthly === 0 ? "Tanpa batas waktu" : "per bulan"}
        </p>
        {plan.price_monthly > 0 && plan.price_yearly !== null && (
          <p className="mt-1 text-fc-body-sm text-fc-muted">
            atau {formatRupiah(plan.price_yearly)} per tahun
            {yearlySavingText(plan.price_monthly, plan.price_yearly) && (
              <>
                {/* Baris sendiri supaya nominal hemat tidak terpotong di
                    tengah; koma tetap dibacakan pembaca layar. */}
                <span className="sr-only">, </span>
                <span className="block font-medium text-fc-ok-ink">
                  {yearlySavingText(plan.price_monthly, plan.price_yearly)}
                </span>
              </>
            )}
          </p>
        )}
      </div>

      <div className="text-fc-body-sm">
        {previous && (
          <p className="mb-3 font-semibold text-fc-ink">
            Semua di {previous.name}, ditambah:
          </p>
        )}
        {shown.length > 0 ? (
          <ul className="flex flex-col gap-2.5 text-fc-ink-soft">
            {shown.map((item) => (
              <li key={item.key} className="flex items-start gap-2">
                <CheckIcon className="mt-0.5 size-4 shrink-0 text-fc-primary" aria-hidden="true" />
                <span>
                  {item.label}
                  {item.value && (
                    <span className="font-semibold text-fc-ink">: {item.value}</span>
                  )}
                </span>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-fc-muted">Belum ada fitur tercantum untuk paket ini.</p>
        )}
        {hidden > 0 &&
          // Hash di halaman yang sama memakai `<a>` biasa, bukan `<Link>`:
          // router Next.js menganggap klik ke hash yang SAMA dengan URL
          // sekarang (`/paket#perbandingan` → `#perbandingan`) bukan
          // navigasi dan tidak menggulir apa pun. Browser selalu menggulir.
          (moreHref.startsWith("#") ? (
            <a href={moreHref} className={moreLinkClass}>
              {hidden} fitur lainnya
            </a>
          ) : (
            <Link href={moreHref} className={moreLinkClass}>
              {hidden} fitur lainnya
            </Link>
          ))}
      </div>

      <Button
        variant={plan.is_default ? "outline" : "default"}
        size="lg"
        className="self-end"
        render={<Link href="/daftar" />}
      >
        {plan.is_default ? "Buat profil gratis" : `Pilih ${plan.name}`}
      </Button>
    </li>
  );
}
