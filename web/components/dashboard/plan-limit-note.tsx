import Link from "next/link";
import { Button } from "@/components/ui/button";
import { PlanPickerDialog } from "@/components/dashboard/plan-picker-dialog";
import { formatRupiah } from "@/lib/utils";
import type { PlanOffer } from "@/lib/plan-upgrade";

/**
 * Info batas paket yang tampil SEBELUM pengelola mengisi formulir, sebagai
 * pengganti tombol tambah. `limit` 0 = paket tidak mencakup modulnya,
 * kalimat yang berbeda dari "sudah penuh".
 */
export function PlanLimitNote({
  entityId,
  moduleName,
  unit,
  planName,
  limit,
  used,
  offer,
  message,
  note,
  variant,
}: {
  entityId: string;
  /** Awal kalimat, mis. "Katalog". */
  moduleName: string;
  /** Satuan, mis. "item katalog". */
  unit: string;
  planName?: string | null;
  limit: number;
  used: number;
  offer: PlanOffer;
  /** Pengganti judul, mis. penolakan server sesudah halaman dibuka. */
  message?: string | null;
  /** Pengganti kalimat tentang isi yang sudah tersimpan saat `limit` 0. */
  note?: string;
  /** `outline` kalau halaman masih punya tombol utama lain. */
  variant?: "default" | "outline";
}) {
  const title =
    message ??
    (limit === 0
      ? `${moduleName} tidak termasuk ${planName ? `paket ${planName}` : "paket ini"}`
      : `Jatah ${limit} ${unit} di paket ini sudah terpakai`);

  const storedNote =
    note ??
    `${used} ${unit} Anda tetap tersimpan, tetapi tidak tampil di profil publik sampai paket ditingkatkan.`;

  // Yang bisa dipilih di modal: paket yang membuka modul ini DAN ditawarkan server.
  const choices = offer.plans.filter((plan) =>
    offer.quotes.some((quote) => quote.is_upgrade && quote.plan.slug === plan.slug)
  );

  return (
    // Diukur dari wadahnya, bukan layar: dipakai juga di kolom samping yang sempit.
    <div className="@container rounded-float bg-fc-bg-hero px-5 py-4">
      <div className="flex flex-col gap-4 @xl:flex-row @xl:items-center @xl:justify-between">
        <div className="max-w-[70ch] text-fc-body-sm text-fc-ink-soft">
          <p className="text-fc-body font-semibold text-fc-ink">{title}</p>
          {offer.plans.length > 0 ? (
            <>
              <p className="mt-0.5">{limit === 0 ? "Tersedia di paket:" : "Jatah lebih besar ada di paket:"}</p>
              <ul className="mt-1 list-disc pl-5">
                {offer.plans.map((plan) => (
                  <li key={plan.slug}>
                    <span className="font-semibold text-fc-ink">{plan.name}</span>
                    {plan.limit !== null && `, sampai ${plan.limit} ${unit}`}, {formatRupiah(plan.priceMonthly)} per bulan
                  </li>
                ))}
              </ul>
            </>
          ) : (
            <p className="mt-0.5">
              {limit > 0 ? `Hapus satu ${unit} untuk menambah yang baru.` : "Lihat pilihan paket di halaman Langganan."}
            </p>
          )}
          {limit === 0 && used > 0 && (
            <p className="mt-2">{storedNote}</p>
          )}
          {offer.access === "forbidden" && (
            <p className="mt-2">Minta pemilik entitas untuk meningkatkan paketnya.</p>
          )}
        </div>
        {choices.length > 0 ? (
          <PlanPickerDialog
            entityId={entityId}
            title={
              limit === 0
                ? `Pilih paket untuk membuka ${moduleName.toLowerCase()}`
                : `Pilih paket dengan jatah ${unit} lebih besar`
            }
            excludedReason={
              limit === 0 ? `tidak memuat ${moduleName.toLowerCase()}` : "jatahnya tidak lebih besar"
            }
            unit={unit}
            variant={variant}
            plans={choices}
            quotes={offer.quotes}
          />
        ) : (
          offer.access !== "forbidden" &&
          (offer.plans.length > 0 || limit === 0) && (
            <Button
              variant="outline"
              className="self-start @xl:shrink-0 @xl:self-auto"
              render={<Link href={`/dashboard/entitas/${entityId}/langganan`} />}
            >
              Lihat paket
            </Button>
          )
        )}
      </div>
    </div>
  );
}
