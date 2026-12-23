"use server";

import { revalidatePath, updateTag } from "next/cache";
import { updateRegionName } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { RegionLevel } from "@/lib/api/admin-types";

import type { RegionFormState } from "./form-state";

/**
 * Ubah nama satu wilayah. `level` dan `code` di-bind dari baris daftar
 * (`RegionRenameDialog`), bukan diketik operator.
 *
 * `updateTag("regions")`: daftar di halaman ini dan pemilih wilayah publik
 * sama-sama membaca `lib/api/regions.ts` (`cacheLife("days")`,
 * `cacheTag("regions")`). Tanpa invalidasi, nama baru baru terlihat
 * sesudah cache kedaluwarsa, dan admin mengira simpanannya tidak masuk.
 * `updateTag`, bukan `revalidateTag`: read-your-own-writes, alasan yang
 * sama dengan `app/admin/kategori/actions.ts`.
 */
export async function updateRegionNameAction(
  level: RegionLevel,
  code: string,
  _prevState: RegionFormState,
  formData: FormData
): Promise<RegionFormState> {
  const name = String(formData.get("name") ?? "").trim();

  if (!name) {
    return { errors: { name: ["Nama wilayah wajib diisi."] }, message: null, success: false };
  }

  try {
    await updateRegionName(level, code, name);
    updateTag("regions");
    revalidatePath("/admin/wilayah");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
