import type { Metadata } from "next";
import Link from "next/link";
import { AccessDenied } from "@/components/admin/access-denied";
import { PublicServiceForm } from "@/components/admin/public-service-form";
import { listAdminPublicServiceCategories } from "@/lib/api/admin";
import { getProvinces } from "@/lib/api/regions";
import { ApiError } from "@/lib/api/client";
import type { PublicServiceCategory } from "@/lib/api/types";

export const instant = false;

export const metadata: Metadata = { title: "Tambah Layanan Publik" };

async function loadCategories(): Promise<PublicServiceCategory[] | "forbidden"> {
  try {
    return await listAdminPublicServiceCategories();
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return "forbidden";
    throw error;
  }
}

/**
 * Form BUAT layanan baru — selalu mendarat sebagai DRAFT
 * (`is_published` tidak dikenal `StoreRequest`, §0.1). Admin
 * melanjutkan ke "Verifikasi" lalu "Terbitkan" dari halaman ubah
 * sesudah tersimpan (`PublicServiceForm` me-redirect ke sana).
 */
export default async function NewPublicServicePage() {
  const [categories, provinces] = await Promise.all([loadCategories(), getProvinces()]);

  if (categories === "forbidden") {
    return (
      <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Tambah Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak menambah layanan publik." />
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
      <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
        Tambah Layanan Publik
      </h1>
      <p className="mt-2 text-fc-body text-fc-muted">
        Tersimpan sebagai draft. Verifikasi dan terbitkan dari halaman ubah sesudah disimpan.
      </p>

      {categories.length === 0 ? (
        <div className="mt-8 rounded-card border border-dashed border-fc-line bg-fc-surface p-10 text-center">
          <p className="text-fc-body text-fc-muted">
            Belum ada kategori layanan publik.{" "}
            <Link href="/admin/layanan/kategori" className="text-fc-primary underline">
              Tambah kategori
            </Link>{" "}
            dulu sebelum membuat layanan.
          </p>
        </div>
      ) : (
        <div className="mt-8">
          <PublicServiceForm mode="create" categories={categories} provinces={provinces} />
        </div>
      )}
    </div>
  );
}
