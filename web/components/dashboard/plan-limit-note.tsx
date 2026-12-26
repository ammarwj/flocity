import Link from "next/link";
import { Button } from "@/components/ui/button";
import { formatRupiah } from "@/lib/utils";
import type { PlanUpgrade } from "@/lib/plan-upgrade";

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
  upgrade,
  message,
}: {
  entityId: string;
  /** Awal kalimat, mis. "Katalog". */
  moduleName: string;
  /** Satuan, mis. "item katalog". */
  unit: string;
  planName?: string | null;
  limit: number;
  used: number;
  upgrade: PlanUpgrade | null;
  /** Penolakan dari server, kalau batasnya berubah sesudah halaman dibuka. */
  message?: string | null;
}) {
  const title =
    message ??
    (limit === 0
      ? `${moduleName} tidak termasuk ${planName ? `paket ${planName}` : "paket ini"}`
      : `Jatah ${limit} ${unit} di paket ini sudah terpakai`);

  return (
    <div className="flex flex-col gap-3 rounded-float bg-fc-bg-hero px-5 py-4 md:flex-row md:items-center md:justify-between">
      <div className="max-w-[70ch]">
        <p className="text-fc-body font-semibold text-fc-ink">{title}</p>
        <p className="mt-0.5 text-fc-body-sm text-fc-ink-soft">
          {upgrade
            ? `Paket ${upgrade.name} memuat sampai ${upgrade.limit} ${unit}, ${formatRupiah(upgrade.priceMonthly)} per bulan.`
            : limit > 0
              ? `Hapus satu ${unit} untuk menambah yang baru.`
              : "Lihat pilihan paket untuk mengaktifkannya."}
          {limit === 0 &&
            used > 0 &&
            ` ${used} ${unit} Anda tetap tersimpan, tetapi tidak tampil di profil publik sampai paket ditingkatkan.`}
        </p>
      </div>
      {(upgrade || limit === 0) && (
        <Button
          variant="outline"
          className="self-start md:shrink-0 md:self-auto"
          render={<Link href={`/dashboard/entitas/${entityId}/langganan`} />}
        >
          Tingkatkan paket
        </Button>
      )}
    </div>
  );
}
