"use client";

import { useState } from "react";
import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { cn } from "@/lib/cn";
import { yearlySaving, yearlySavingText } from "@/lib/plan-pricing";
import { formatRupiah } from "@/lib/utils";
import type { PlanUpgrade } from "@/lib/plan-upgrade";
import type { BillingPeriod, CheckoutQuote } from "@/lib/api/types";

const PERIODS: { value: BillingPeriod; label: string; unit: string }[] = [
  { value: "monthly", label: "Bulanan", unit: "bulan" },
  { value: "yearly", label: "Tahunan", unit: "tahun" },
];

/**
 * Pilih paket tanpa meninggalkan halaman, lalu langsung ke checkout. Hanya
 * paket yang membuka modul ini yang bisa dipilih; sisanya disebut namanya.
 * Harga dan ketersediaan dari `checkout-quotes`, tidak dihitung di sini.
 */
export function PlanPickerDialog({
  entityId,
  title,
  excludedReason,
  unit,
  variant,
  plans,
  quotes,
}: {
  entityId: string;
  title: string;
  /** Lanjutan "Paket X ...", mis. "tidak memuat katalog". */
  excludedReason: string;
  unit: string;
  variant?: "default" | "outline";
  plans: PlanUpgrade[];
  quotes: CheckoutQuote[];
}) {
  const [slug, setSlug] = useState(plans[0].slug);
  const [period, setPeriod] = useState<BillingPeriod>("monthly");

  const quoteFor = (planSlug: string, billing: BillingPeriod) =>
    quotes.find((quote) => quote.plan.slug === planSlug && quote.billing_period === billing);

  const selected = plans.find((plan) => plan.slug === slug) ?? plans[0];
  const quote = quoteFor(selected.slug, period);
  // Dari dua harga paket yang sedang dipilih, jadi klaimnya ikut harga admin.
  const yearly = quoteFor(selected.slug, "yearly");
  const saving = yearly?.available ? yearlySaving(selected.priceMonthly, yearly.list_price) : null;
  const savingBadge =
    saving && (saving.freeMonths ? `Gratis ${saving.freeMonths} bulan` : `Hemat ${formatRupiah(saving.amount)}`);
  const periods = PERIODS.filter(({ value }) => plans.some((plan) => quoteFor(plan.slug, value)));
  const unitName = PERIODS.find(({ value }) => value === period)!.unit;
  const excluded = [
    ...new Set(
      quotes
        .filter((q) => q.is_upgrade && !plans.some((plan) => plan.slug === q.plan.slug))
        .map((q) => q.plan.name)
    ),
  ];

  return (
    <Dialog>
      <DialogTrigger render={<Button variant={variant} className="self-start @xl:shrink-0 @xl:self-auto" />}>
        Pilih paket
      </DialogTrigger>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[560px]">
        <DialogHeader className="px-7 pt-7 pr-14 pb-5 max-[900px]:px-5 max-[900px]:pt-5 max-[900px]:pr-14">
          <DialogTitle className="leading-snug">{title}</DialogTitle>
          <DialogDescription>
            {excluded.length > 0
              ? `Hanya paket di bawah ini yang bisa. Paket ${joinNames(excluded)} ${excludedReason}.`
              : "Semua paket di bawah ini bisa."}
          </DialogDescription>
        </DialogHeader>

        <div className="relative flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-7 pt-1 pb-6 max-[900px]:px-5">
          {periods.length > 1 && (
            <fieldset>
              <legend className="sr-only">Periode pembayaran</legend>
              <div className="grid grid-cols-2 gap-1 rounded-full border border-fc-line p-1">
                {periods.map(({ value, label }) => (
                  <label
                    key={value}
                    className={cn(
                      "relative flex min-h-11 cursor-pointer flex-wrap items-center justify-center gap-x-2 gap-y-0.5 rounded-full px-2 py-1.5 text-sm font-semibold transition-colors",
                      "has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-3 has-[:focus-visible]:outline-fc-primary",
                      period === value ? "bg-fc-bg-hero text-fc-primary" : "text-fc-ink-soft"
                    )}
                  >
                    <input
                      type="radio"
                      name="plan-period"
                      value={value}
                      checked={period === value}
                      onChange={() => setPeriod(value)}
                      className="sr-only"
                    />
                    {label}
                    {value === "yearly" && savingBadge && (
                      <Badge variant="ok" className="whitespace-nowrap">
                        {savingBadge}
                      </Badge>
                    )}
                  </label>
                ))}
              </div>
            </fieldset>
          )}

          <fieldset>
            <legend className="sr-only">Paket</legend>
            <div className="flex flex-col gap-3">
              {plans.map((plan) => {
                const option = quoteFor(plan.slug, period);
                const checked = plan.slug === selected.slug;
                const savingText =
                  period === "yearly" && option ? yearlySavingText(plan.priceMonthly, option.list_price) : null;
                return (
                  <label
                    key={plan.slug}
                    className={cn(
                      "relative flex cursor-pointer items-start gap-3 rounded-float border p-4 transition-colors",
                      "has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-3 has-[:focus-visible]:outline-fc-primary",
                      checked ? "border-fc-primary bg-fc-tint-default" : "border-fc-line hover:border-fc-step"
                    )}
                  >
                    <input
                      type="radio"
                      name="plan-choice"
                      value={plan.slug}
                      checked={checked}
                      onChange={() => setSlug(plan.slug)}
                      className="mt-1 size-4 shrink-0 accent-fc-primary outline-none"
                    />
                    <span className="flex min-w-0 flex-1 flex-wrap items-start justify-between gap-x-4 gap-y-1">
                      <span className="min-w-0 flex-1 basis-48">
                        <span className="block text-fc-body font-semibold text-fc-ink">{plan.name}</span>
                        {plan.limit !== null && (
                          <span className="block text-fc-body-sm font-medium text-fc-ink-soft">
                            Sampai {plan.limit} {unit}
                          </span>
                        )}
                        {plan.description && (
                          <span className="mt-1 block text-fc-body-sm text-fc-ink-soft">{plan.description}</span>
                        )}
                      </span>
                      {option && (
                        <span className="text-fc-body-sm text-fc-ink-soft">
                          <span className="block whitespace-nowrap">
                            <span className="text-fc-body font-semibold tabular-nums text-fc-ink">
                              {formatRupiah(option.list_price)}
                            </span>{" "}
                            / {unitName}
                          </span>
                          {savingText && <span className="block font-medium text-fc-ok-ink">{savingText}</span>}
                        </span>
                      )}
                    </span>
                  </label>
                );
              })}
            </div>
          </fieldset>

          {quote?.available && quote.credit_amount > 0 && (
            <p className="text-fc-body-sm text-fc-ink-soft">
              Sisa nilai paket Anda sekarang, {formatRupiah(quote.credit_amount)}, dipotong dari harga. Yang
              dibayar {formatRupiah(quote.amount_due)}.
            </p>
          )}
          {!quote?.available && (
            <p role="status" className="text-fc-body-sm text-fc-ink-soft">
              {quote
                ? "Sisa nilai paket Anda masih lebih besar dari harga ini, jadi pilihan ini belum bisa dibayar. Pilih periode atau paket lain."
                : "Paket ini tidak tersedia untuk periode tersebut. Pilih periode lain."}
            </p>
          )}

          {/* Tab baru: membandingkan tidak boleh membuang pengguna dari sini. */}
          <a
            href="/paket#perbandingan"
            target="_blank"
            rel="noopener"
            className="inline-flex min-h-11 items-center self-start text-fc-body-sm font-medium text-fc-primary hover:underline"
          >
            Bandingkan semua fitur paket
          </a>
        </div>

        <DialogFooter className="mx-0 mb-0 px-7 py-4 max-[900px]:px-5">
          {quote?.available ? (
            <Button
              render={
                <Link
                  href={`/dashboard/entitas/${entityId}/langganan/checkout?plan=${encodeURIComponent(selected.slug)}&period=${period}`}
                />
              }
            >
              Lanjut dengan {selected.name}
            </Button>
          ) : (
            <Button disabled>Lanjut dengan {selected.name}</Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function joinNames(names: string[]): string {
  return new Intl.ListFormat("id-ID", { type: "conjunction" }).format(names);
}
