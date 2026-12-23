import { cacheLife, cacheTag } from "next/cache";
import { apiGet } from "@/lib/api/client";
import type { ApiResource, SiteBranding } from "@/lib/api/types";

export const SITE_BRANDING_TAG = "site-branding";

const DEFAULT_BRANDING: SiteBranding = { logo: null, favicon: null };

/**
 * GET /api/site-branding: logo & favicon situs, diganti super admin di
 * `/admin/pengaturan`. Route Handler unggah/hapus di sana memanggil
 * `revalidateTag(SITE_BRANDING_TAG, { expire: 0 })`, jadi logo baru
 * tampil di kunjungan berikutnya tanpa menunggu TTL.
 */
async function fetchSiteBranding(): Promise<SiteBranding> {
  "use cache";
  cacheLife("hours");
  cacheTag(SITE_BRANDING_TAG);

  const res = await apiGet<ApiResource<SiteBranding>>("/api/site-branding");
  return res.data;
}

/**
 * Dipanggil di root layout (favicon) dan di nav/footer (logo), artinya di
 * SETIAP halaman. API yang lambat atau mati tidak boleh menggagalkan
 * halaman mana pun hanya karena logonya: jatuh ke bawaan kode, yang juga
 * tampilan sebelum ada yang mengunggah apa pun.
 */
export async function getSiteBranding(): Promise<SiteBranding> {
  try {
    return await fetchSiteBranding();
  } catch {
    return DEFAULT_BRANDING;
  }
}
