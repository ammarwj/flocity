import Link from "next/link";
import { CheckIcon } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import type { PublicPlan } from "@/lib/api/types";

/**
 * Tabel perbandingan paket — dipakai di `/paket` (publik) dan bisa dipakai
 * lagi di checkout kalau perlu. Server component murni: tidak ada state,
 * tidak ada `"use client"` — satu-satunya interaksi di alur checkout
 * adalah tombol Snap (`snap-checkout-button.tsx`), bukan ini.
 *
 * Harga, nama, dan fitur SELURUHNYA dari `plans` (prop) — nol hardcode
 * (CLAUDE.md "daftar paket, harga ... tidak hardcode").
 *
 * Satu aksen kuning per halaman (skill design-system §1): hanya paket
 * `is_default = false` dengan harga PALING TINGGI dari yang aktif
 * ditandai `variant="accent"` sebagai "paling populer" — bukan setiap
 * paket berbayar, supaya tidak ada empat tombol kuning berbaris.
 *
 * Radius berbeda menandai hierarki: kartu biasa (`rounded-card`, 22px)
 * untuk paket lain, kartu unggulan memakai `border-2 border-fc-primary`
 * + bayangan `featured` (skill §3 "kartu paket terpilih ditandai border
 * 2px + featured + tag Paling populer, SATU-SATUNYA kartu border tebal").
 */
export function PlanComparison({ plans }: { plans: PublicPlan[] }) {
  if (plans.length === 0) {
    return (
      <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
        <p className="text-fc-body text-fc-muted">
          Belum ada paket yang bisa ditampilkan. Coba beberapa saat lagi.
        </p>
      </div>
    );
  }

  const paidPlans = plans.filter((plan) => !plan.is_default && plan.price_monthly > 0);
  const featuredSlug =
    paidPlans.length > 0
      ? paidPlans.reduce((a, b) => (b.price_monthly > a.price_monthly ? b : a)).slug
      : null;

  return (
    <div
      // `items-start`: kartu setinggi ISINYA, bukan setinggi kartu
      // terpanjang. Tanpa ini grid meregangkan keempatnya menyamai
      // Premium (17 fitur), dan kartu Free yang hanya punya satu fitur
      // menyisakan ~600px kosong di bawah daftarnya — pita kosong yang
      // terukur di screenshot 1280px. Efek sampingnya disengaja: tinggi
      // yang berbeda membuat keempat kartu berhenti terbaca seragam,
      // temuan `unslop` yang CLAUDE.md sebut sudah pernah terjadi.
      className="grid items-start gap-5"
      style={{ gridTemplateColumns: "repeat(auto-fit, minmax(230px, 1fr))" }}
    >
      {plans.map((plan) => (
        <PlanCard key={plan.id} plan={plan} featured={plan.slug === featuredSlug} />
      ))}
    </div>
  );
}

function PlanCard({ plan, featured }: { plan: PublicPlan; featured: boolean }) {
  const limitFeatures = plan.features.filter((feature) => feature.type === "limit");
  const booleanFeatures = plan.features.filter((feature) => feature.type === "boolean" && feature.enabled);

  return (
    <div
      className={
        featured
          ? "flex flex-col gap-5 rounded-card border-2 border-fc-primary bg-fc-surface p-7 shadow-fc-featured"
          : "flex flex-col gap-5 rounded-card bg-fc-surface p-7 shadow-fc-card"
      }
    >
      <div>
        <div className="flex items-center gap-2">
          <h3 className="text-fc-h3-card font-semibold text-fc-ink">{plan.name}</h3>
          {featured && <Badge variant="sponsor">Paling populer</Badge>}
          {plan.is_default && <Badge variant="outline">Gratis selamanya</Badge>}
        </div>
        {plan.description && (
          <p className="mt-1.5 text-fc-body-sm text-fc-muted">{plan.description}</p>
        )}
      </div>

      <div>
        <p className="text-fc-stat font-extrabold text-fc-ink">
          {plan.price_monthly === 0 ? "Gratis" : formatRupiah(plan.price_monthly)}
        </p>
        {plan.price_monthly > 0 && (
          <p className="text-fc-body-sm text-fc-muted">
            per bulan
            {plan.price_yearly !== null && (
              <> &middot; {formatRupiah(plan.price_yearly)}/tahun</>
            )}
          </p>
        )}
      </div>

      <ul className="flex flex-1 flex-col gap-2.5 text-fc-body-sm text-fc-ink-soft">
        {limitFeatures.map((feature) => (
          <li key={feature.key} className="flex items-start gap-2">
            <CheckIcon className="mt-0.5 size-4 shrink-0 text-fc-primary" aria-hidden="true" />
            <span>
              {feature.value ?? 0} {feature.unit ?? feature.name}
            </span>
          </li>
        ))}
        {booleanFeatures.map((feature) => (
          <li key={feature.key} className="flex items-start gap-2">
            <CheckIcon className="mt-0.5 size-4 shrink-0 text-fc-primary" aria-hidden="true" />
            <span>{feature.name}</span>
          </li>
        ))}
        {limitFeatures.length === 0 && booleanFeatures.length === 0 && (
          <li className="text-fc-muted">Belum ada fitur tercantum untuk paket ini.</li>
        )}
      </ul>

      {/*
        Paket unggulan TIDAK memakai `accent`. Aksen kuning halaman ini
        sudah dipakai "Daftar Gratis" di `SiteNav`, yang muncul di SETIAP
        halaman publik — memberi kartu Premium tombol kuning kedua
        melanggar "satu aksen kuning per halaman" (CLAUDE.md), dan dua
        tombol `#F0A500` berarti tidak ada yang penting. Terukur: `/` dan
        `/paket` sempat membalas dua tombol kuning sekaligus, sedangkan
        `/direktori` satu.

        Hierarki kartu unggulan tetap terbaca tanpa kuning — ia satu-
        satunya yang punya `border-2 border-fc-primary`, bayangan
        `featured`, dan badge "Paling populer" (skill design-system §3).
      */}
      <Button
        variant={plan.is_default ? "outline" : "default"}
        size="lg"
        render={<Link href="/daftar" />}
      >
        {plan.is_default ? "Buat profil gratis" : `Pilih ${plan.name}`}
      </Button>
    </div>
  );
}
