"use server";

import { updateRegionName } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { RegionLevel } from "@/lib/api/admin-types";

import type { RegionFormState } from "./form-state";

/**
 * Tidak ada GET-by-code di API admin (`AdminRegionController` hanya
 * punya `updateName` — tidak ada index/show, lihat `api/routes/api.php`
 * dan controller). Form di sini hanya bisa menulis nama untuk code yang
 * sudah diketahui operator, tidak mencari wilayah dari daftar — dicatat
 * sebagai gap di laporan tugas.
 */
export async function updateRegionNameAction(
  _prevState: RegionFormState,
  formData: FormData
): Promise<RegionFormState> {
  const level = String(formData.get("level") ?? "") as RegionLevel;
  const code = String(formData.get("code") ?? "").trim();
  const name = String(formData.get("name") ?? "").trim();

  if (!code) {
    return { errors: { code: ["Kode wilayah wajib diisi."] }, message: null, result: null };
  }
  if (!name) {
    return { errors: { name: ["Nama wilayah wajib diisi."] }, message: null, result: null };
  }

  try {
    const res = await updateRegionName(level, code, name);
    return { errors: {}, message: null, result: res.data };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, result: null };
    }
    throw error;
  }
}
