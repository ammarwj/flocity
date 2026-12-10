import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { AccessDenied } from "@/components/admin/access-denied";
import { PublicServiceForm } from "@/components/admin/public-service-form";
import { PublicServicePublishActions } from "@/components/admin/public-service-publish-actions";
import { DeletePublicServiceButton } from "@/components/admin/delete-public-service-button";
import { getAdminPublicService, listAdminPublicServiceCategories } from "@/lib/api/admin";
import { getProvinces } from "@/lib/api/regions";
import { ApiError } from "@/lib/api/client";
import type { AdminPublicService } from "@/lib/api/admin-types";
import type { PublicServiceCategory, Province } from "@/lib/api/types";

export const instant = false;

export const metadata: Metadata = { title: "Ubah Layanan Publik" };

type LoadResult =
  | { kind: "ok"; service: AdminPublicService; categories: PublicServiceCategory[]; provinces: Province[] }
  | { kind: "forbidden" }
  | { kind: "not_found" };

/**
 * `service` dimuat TERPISAH dari `categories` — audit `qa` 2026-12-10
 * menemukan `Promise.all` lama menjadikan 403 di SALAH SATU dari
 * ketiganya (termasuk `categories`, yang gerbangnya tetap
 * `public_services.manage`-saja walau `view()` layanan sendiri sudah
 * longgar untuk `publish`) membuat SELURUH halaman membalas
 * "tidak berhak" — admin `publish`-only yang justru fitur ini ditujukan
 * untuknya ikut ditolak, walau `GET` layanannya sendiri 200. Kategori
 * cuma dipakai cabang form yang BOLEH ditulis (`can_manage`), jadi 403
 * di sana ditoleransi jadi daftar kosong, bukan dianggap "seluruh
 * halaman terlarang".
 */
async function loadService(ulid: string): Promise<LoadResult> {
  let service: AdminPublicService;
  try {
    service = await getAdminPublicService(ulid);
  } catch (error) {
    if (error instanceof ApiError && error.status === 403) return { kind: "forbidden" };
    if (error instanceof ApiError && error.status === 404) return { kind: "not_found" };
    throw error;
  }

  const [categories, provinces] = await Promise.all([
    listAdminPublicServiceCategories().catch((error) => {
      if (error instanceof ApiError && error.status === 403) return [];
      throw error;
    }),
    getProvinces(),
  ]);

  return { kind: "ok", service, categories, provinces };
}

/**
 * Ubah layanan + verifikasi + terbitkan/batalkan terbit
 * (docs/phase3-progress.md Tahap 5). `PublicServiceForm` menulis data
 * (nama, kategori, kontak, wilayah, jam, sumber); `PublicServicePublishActions`
 * menulis status terbit + tanggal verifikasi — dua penulis terpisah,
 * sama seperti di API (§0.1).
 */
export default async function EditPublicServicePage(
  props: PageProps<"/admin/layanan/[ulid]">
) {
  const { ulid } = await props.params;
  const result = await loadService(ulid);

  if (result.kind === "not_found") notFound();

  if (result.kind === "forbidden") {
    return (
      <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
        <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
          Ubah Layanan Publik
        </h1>
        <div className="mt-8">
          <AccessDenied message="Anda tidak berhak mengubah layanan publik." />
        </div>
      </div>
    );
  }

  const { service, categories, provinces } = result;

  return (
    <div className="mx-auto max-w-[900px] px-16 py-10 max-[900px]:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-fc-h2 font-bold tracking-[-0.8px] text-fc-ink max-[900px]:text-[28px]">
            {service.name}
          </h1>
          <p className="mt-2 text-fc-body text-fc-muted">/{service.slug}</p>
        </div>
        {/*
          `can_manage === false`: tombol Hapus DISEMBUNYIKAN, bukan
          nonaktif — admin `publish`-only (lihat `PublicServiceForm`
          `ReadOnlyPublicService`) tidak punya jalur yang berhasil di
          sini, policy `destroy()` tetap `manage`-saja.
        */}
        {service.can_manage && <DeletePublicServiceButton ulid={service.ulid} name={service.name} />}
      </div>

      <div className="mt-8">
        <PublicServicePublishActions
          ulid={service.ulid}
          isPublished={service.is_published}
          source={service.source}
          lastVerifiedAt={service.last_verified_at}
          canPublish={service.can_publish}
          isEligibleForPublishing={service.is_eligible_for_publishing}
        />
      </div>

      <div className="mt-8">
        <PublicServiceForm
          mode="edit"
          service={service}
          categories={categories}
          provinces={provinces}
          canManage={service.can_manage}
        />
      </div>
    </div>
  );
}
