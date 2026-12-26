import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { CancelDowngradeButton } from "@/components/dashboard/cancel-downgrade-button";
import { formatRupiah, formatTanggal } from "@/lib/utils";
import type { CheckoutQuote, EntitySubscription } from "@/lib/api/types";

/**
 * Tiga keadaan langganan, tiga tampilan berbeda (keputusan user
 * 2026-12-09, docs/phase2-progress.md Tahap 8 — "grace yang terlihat
 * identik dengan aktif berarti tidak ada yang memperpanjang sebelum
 * terlambat"):
 *
 *   - **Belum pernah berlangganan** (`started_at === null`): paket
 *     default.
 *   - **Aktif**: tanggal habis.
 *   - **Grace** (`status === "grace"`): peringatan jelas + tombol
 *     "Perpanjang sekarang" (ke checkout paket yang sama).
 *   - **Downgrade terjadwal** (`scheduled_plan` terisi): "paket Anda
 *     turun ke X pada tanggal Y" + tombol batalkan.
 *
 * Tidak ada tombol "Lihat paket"/"Ganti paket" di dua keadaan pertama
 * (keluhan user 2026-12-26): pilihan naik dan turun ada tepat di bawah
 * kartu ini, dan tombol ke `/paket` membawa pengguna keluar dashboard untuk
 * melihat daftar yang sama lagi.
 *
 * Status dibaca SELURUHNYA dari `EntitySubscription` (`FeatureResolver`
 * di server) — tidak dihitung ulang dari tanggal di sini (CLAUDE.md
 * "klien tidak menyusun ulang aturan server").
 */
export function SubscriptionStatusCard({
  entityUlid,
  subscription,
  renewalQuotes,
}: {
  entityUlid: string;
  subscription: EntitySubscription;
  /** Pilihan bayar untuk paket yang SAMA; dipakai saat masa tenggang. */
  renewalQuotes: CheckoutQuote[];
}) {
  const neverSubscribed = subscription.started_at === null;

  if (neverSubscribed) {
    return (
      <div className="flex flex-col gap-4 rounded-panel bg-fc-surface p-7 shadow-fc-card">
        <div>
          <div className="flex items-center gap-2">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">{subscription.plan.name}</h2>
            <Badge variant="outline">Gratis</Badge>
          </div>
          <p className="mt-1.5 text-fc-body text-fc-muted">
            Entitas ini belum pernah berlangganan paket berbayar.
          </p>
        </div>
      </div>
    );
  }

  if (subscription.status === "grace") {
    return (
      <div className="flex flex-col gap-4 rounded-panel border-2 border-fc-danger-cta bg-fc-danger-bg p-7">
        <div>
          <div className="flex items-center gap-2">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">{subscription.plan.name}</h2>
            <Badge variant="outline">Masa tenggang</Badge>
          </div>
          <p className="mt-1.5 text-fc-body text-fc-danger-cta">
            Masa aktif berakhir {formatTanggal(subscription.ends_at)}. Fitur paket Anda masih
            berjalan sampai masa tenggang selesai. Perpanjang sekarang supaya tidak terputus.
          </p>
        </div>
        <div className="flex flex-wrap gap-3">
          {renewalQuotes.map((quote, index) => (
            <Button
              key={quote.billing_period}
              variant={index === 0 ? "accent" : "outline"}
              render={
                <Link
                  href={`/dashboard/entitas/${entityUlid}/langganan/checkout?plan=${quote.plan.slug}&period=${quote.billing_period}`}
                />
              }
            >
              Perpanjang {quote.billing_period === "yearly" ? "tahunan" : "bulanan"} {formatRupiah(quote.amount_due)}
            </Button>
          ))}
          {/* Paketnya sudah tidak dijual: pilih yang lain. */}
          {renewalQuotes.length === 0 && (
            <Button variant="accent" render={<Link href="/paket" />}>
              Lihat paket
            </Button>
          )}
        </div>
      </div>
    );
  }

  if (subscription.scheduled_plan) {
    return (
      <div className="flex flex-col gap-4 rounded-panel bg-fc-surface p-7 shadow-fc-card">
        <div>
          <div className="flex items-center gap-2">
            <h2 className="text-fc-h3-card font-semibold text-fc-ink">{subscription.plan.name}</h2>
            <Badge variant="ok">Aktif</Badge>
          </div>
          <p className="mt-1.5 text-fc-body text-fc-muted">
            Paket Anda turun ke <span className="font-medium text-fc-ink">{subscription.scheduled_plan.name}</span>{" "}
            pada {formatTanggal(subscription.ends_at)}.
          </p>
        </div>
        <CancelDowngradeButton entityUlid={entityUlid} />
      </div>
    );
  }

  // Aktif, tidak ada downgrade terjadwal.
  return (
    <div className="flex flex-col gap-4 rounded-panel bg-fc-surface p-7 shadow-fc-card">
      <div>
        <div className="flex items-center gap-2">
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">{subscription.plan.name}</h2>
          <Badge variant="ok">Aktif</Badge>
        </div>
        <p className="mt-1.5 text-fc-body text-fc-muted">
          Berlaku sampai {formatTanggal(subscription.ends_at)}.
        </p>
      </div>
    </div>
  );
}
