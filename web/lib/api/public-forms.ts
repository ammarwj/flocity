import { apiGet } from "@/lib/api/client";
import { forwardedForHeader } from "@/lib/client-ip";
import type { ApiResource, PublicForm } from "@/lib/api/types";

/**
 * GET /api/entities/{slug}/forms/{formSlug} — PUBLIK, anonim. Susunan
 * field saja; nol data kiriman, nol hitungan. 404 untuk formulir yang
 * tidak ada, tidak aktif, di luar batas paket, atau entitas belum
 * terbit — pemanggil memanggil `notFound()` tanpa membedakannya
 * (tidak membocorkan ada/tidaknya entitas).
 */
export async function getPublicForm(
  entitySlug: string,
  formSlug: string,
  clientIp?: string | null
): Promise<PublicForm> {
  const res = await apiGet<ApiResource<PublicForm>>(
    `/api/entities/${entitySlug}/forms/${formSlug}`,
    { headers: forwardedForHeader(clientIp ?? null) }
  );
  return res.data;
}
