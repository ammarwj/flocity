import type { Metadata } from "next";
import { Badge } from "@/components/ui/badge";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { AccessDenied } from "@/components/admin/access-denied";
import { PlanFormDialog } from "@/components/admin/plan-form-dialog";
import { PlanFeaturesEditor } from "@/components/admin/plan-features-editor";
import { FeatureFormDialog } from "@/components/admin/feature-form-dialog";
import { listAdminPlans, listAdminFeatures } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import { formatRupiah } from "@/lib/utils";
import type { AdminFeature, AdminPlan } from "@/lib/api/admin-types";

/**
 * `instant = false`: halaman ini membaca data per-permintaan di balik
 * login (cookie sesi → `Authorization: Bearer`), jadi tidak ada yang bisa
 * di-prerender saat build. Next.js 16 `cacheComponents` menuntut akses
 * dinamis dibungkus `<Suspense>` ATAU route-nya dinyatakan blocking —
 * untuk dashboard admin yang kedua yang benar: shell kosong yang
 * di-prerender tidak berguna bagi halaman yang seluruh isinya tergantung
 * siapa yang login dan izin apa yang ia punya.
 *
 * Bedanya dengan halaman publik: di sana shell PPR memang berharga
 * (SEO + muat cepat bagi anonim), jadi `app/direktori` memakai
 * `<Suspense>`, bukan ini.
 */
export const instant = false;

export const metadata: Metadata = { title: "Paket" };

type LoadResult =
  | { status: "ok"; plans: AdminPlan[]; features: AdminFeature[] }
  | { status: "forbidden" };

/**
 * Dua panggilan terpisah (`plans.view` dan sesungguhnya endpoint yang
 * sama, tapi tetap dua request karena dua resource berbeda) — kalau
 * salah satu 403 duluan, yang lain tidak perlu ditunggu, jadi dijalankan
 * bersamaan.
 */
async function loadData(): Promise<LoadResult> {
  try {
    const [plansRes, featuresRes] = await Promise.all([
      listAdminPlans(),
      listAdminFeatures(),
    ]);
    return { status: "ok", plans: plansRes.data, features: featuresRes.data };
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return { status: "forbidden" };
    throw error;
  }
}

/**
 * CRUD paket + katalog fitur + batas fitur per paket (Phase 2 Tahap 3).
 * Tiga hal berbeda, tiga kontrol berbeda:
 *   - `PlanFormDialog` — kolom `plans` (nama, harga, aktif, default).
 *   - `FeatureFormDialog` — katalog `features` (key, jenis, satuan).
 *   - `PlanFeaturesEditor` — `plan_features` per paket (sync, bukan merge).
 *
 * Harga, nama paket, nama fitur, dan batas SELURUHNYA dari API — nol
 * hardcode (CLAUDE.md "tidak ada nama paket di dalam kode", PRD §2.2
 * aturan 4). Satu aksen kuning (`variant="accent"`) dipakai HANYA untuk
 * "Tambah Paket" — aksi paling berdampak di halaman ini (paket baru
 * langsung bisa dipilih pelanggan); tombol lain (Tambah Fitur, Ubah,
 * Fitur, Simpan di dalam dialog) memakai `outline`/`default`.
 */
export default async function AdminPlansPage() {
  const result = await loadData();

  if (result.status === "forbidden") {
    return (
      <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Paket
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengelola paket." />
        </div>
      </div>
    );
  }

  const { plans, features } = result;
  const defaultPlan = plans.find((plan) => plan.is_default);

  return (
    <div className="mx-auto max-w-[1280px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            Paket
          </h1>
          <p className="mt-2 max-w-[540px] text-fc-body text-fc-muted">
            Harga, batas, dan status paket berlaku langsung bagi pelanggan — tanpa
            rilis ulang web atau API.
          </p>
        </div>
        <PlanFormDialog mode="create" />
      </div>

      {plans.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Belum ada paket. Tambah paket pertama.</p>
        </div>
      ) : (
        <Table className="mt-8">
          <TableHeader>
            <TableRow>
              <TableHead>Paket</TableHead>
              <TableHead>Harga / bulan</TableHead>
              <TableHead>Harga / tahun</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {plans.map((plan) => (
              <TableRow key={plan.id}>
                <TableCell>
                  <div className="flex items-center gap-2">
                    <p className="font-medium text-fc-ink">{plan.name}</p>
                    {plan.is_default && <Badge variant="default">Default</Badge>}
                  </div>
                  <p className="text-fc-body-sm text-fc-muted">{plan.slug}</p>
                </TableCell>
                <TableCell className="tabular-nums text-fc-body-sm text-fc-ink">
                  {plan.price_monthly === 0 ? "Gratis" : formatRupiah(plan.price_monthly)}
                </TableCell>
                <TableCell className="tabular-nums text-fc-body-sm text-fc-ink">
                  {plan.price_yearly === null
                    ? "—"
                    : plan.price_yearly === 0
                      ? "Gratis"
                      : formatRupiah(plan.price_yearly)}
                </TableCell>
                <TableCell>
                  <Badge variant={plan.is_active ? "ok" : "outline"}>
                    {plan.is_active ? "Aktif" : "Nonaktif"}
                  </Badge>
                </TableCell>
                <TableCell className="text-right">
                  <div className="flex justify-end gap-2">
                    <PlanFeaturesEditor plan={plan} allFeatures={features} />
                    <PlanFormDialog mode="edit" plan={plan} />
                  </div>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}

      {plans.some((plan) => !plan.is_active) && (
        <p className="mt-4 text-fc-body-sm text-fc-muted">
          Paket nonaktif tidak tampil di daftar paket publik, tetapi pelanggan yang
          sedang berlangganan paket tersebut tetap mendapat fiturnya sampai masa
          langganannya berakhir.
        </p>
      )}

      {!defaultPlan && (
        <p className="mt-4 text-fc-body-sm text-fc-danger-cta">
          Belum ada paket default. Entitas tanpa langganan aktif tidak akan mendapat
          fitur apa pun sampai satu paket ditandai default.
        </p>
      )}

      <div className="mt-12 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 className="text-fc-h3-card font-semibold text-fc-ink">Katalog fitur</h2>
          <p className="mt-1 max-w-[540px] text-fc-body-sm text-fc-muted">
            Kunci fitur yang bisa dipasang ke paket mana pun lewat tombol Fitur di tabel
            di atas. Menambah fitur di sini tidak langsung mengaktifkannya pada paket
            manapun.
          </p>
        </div>
        <FeatureFormDialog mode="create" />
      </div>

      {features.length === 0 ? (
        <div className="mt-6 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">Belum ada fitur. Tambah fitur pertama.</p>
        </div>
      ) : (
        <Table className="mt-6">
          <TableHeader>
            <TableRow>
              <TableHead>Nama</TableHead>
              <TableHead>Jenis</TableHead>
              <TableHead>Satuan</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {features.map((feature) => (
              <TableRow key={feature.id}>
                <TableCell>
                  <p className="font-medium text-fc-ink">{feature.name}</p>
                  <p className="text-fc-body-sm text-fc-muted">{feature.key}</p>
                </TableCell>
                <TableCell className="text-fc-body-sm text-fc-muted">
                  {feature.type === "limit" ? "Batas angka" : "Aktif / nonaktif"}
                </TableCell>
                <TableCell className="text-fc-body-sm text-fc-muted">
                  {feature.unit ?? "—"}
                </TableCell>
                <TableCell className="text-right">
                  <FeatureFormDialog mode="edit" feature={feature} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </div>
  );
}
