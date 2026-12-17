import type { Metadata } from "next";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { AccessDenied } from "@/components/admin/access-denied";
import { AdvertisementForm } from "@/components/admin/advertisement-form";
import { listAdvertisers } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import type { AdminAdvertiser } from "@/lib/api/admin-types";

export const instant = false;

export const metadata: Metadata = { title: "Tambah Iklan" };

async function loadAdvertisers(): Promise<AdminAdvertiser[] | "forbidden"> {
  try {
    // Hanya pengiklan aktif yang masuk pilihan; satu halaman (20) cukup
    // untuk operasi manual, dan pengiklan lain tetap bisa dicari lewat
    // halaman Pengiklan.
    const result = await listAdvertisers();
    return result.data.filter((item) => item.is_active);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

export default async function NewAdvertisementPage() {
  const advertisers = await loadAdvertisers();

  return (
    <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">Tambah Iklan</h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Iklan baru berstatus draft. Unggah banner di halaman berikutnya, lalu tayangkan.
      </p>

      <div className="mt-8">
        {advertisers === "forbidden" ? (
          <AccessDenied message="Anda tidak berhak menambah iklan." />
        ) : advertisers.length === 0 ? (
          <div className="rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
            <p className="text-fc-body text-fc-muted">
              Belum ada pengiklan aktif. Tambah pengiklan lebih dulu.
            </p>
            <Button className="mt-4" render={<Link href="/admin/iklan/pengiklan" />}>
              Buka Pengiklan
            </Button>
          </div>
        ) : (
          <AdvertisementForm mode="create" advertisers={advertisers} />
        )}
      </div>
    </div>
  );
}
