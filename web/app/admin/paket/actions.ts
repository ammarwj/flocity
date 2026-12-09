"use server";

import { revalidatePath, updateTag } from "next/cache";
import {
  createAdminPlan,
  updateAdminPlan,
  syncAdminPlanFeatures,
  createAdminFeature,
  updateAdminFeature,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { FeatureType } from "@/lib/api/admin-types";
import type { FeatureFormState, PlanFeaturesFormState, PlanFormState } from "./form-state";

function readOptionalString(formData: FormData, key: string): string | null | undefined {
  if (!formData.has(key)) return undefined;
  const value = String(formData.get(key) ?? "").trim();
  return value === "" ? null : value;
}

function readOptionalInt(formData: FormData, key: string): number | null | undefined {
  if (!formData.has(key)) return undefined;
  const raw = String(formData.get(key) ?? "").trim();
  return raw === "" ? null : Number(raw);
}

export async function createPlanAction(
  _prevState: PlanFormState,
  formData: FormData
): Promise<PlanFormState> {
  try {
    await createAdminPlan({
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      description: readOptionalString(formData, "description") ?? null,
      price_monthly: Number(formData.get("price_monthly") ?? 0),
      price_yearly: readOptionalInt(formData, "price_yearly") ?? null,
      is_active: formData.get("is_active") === "on",
      is_default: formData.get("is_default") === "on",
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
    });
    revalidatePath("/admin/paket");
    updateTag("plans"); // /paket publik membaca tag ini (lib/api/plans.ts) — harus ikut berubah TANPA rebuild, read-your-own-writes (Next.js 16 updateTag).
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function updatePlanAction(
  ulid: string,
  _prevState: PlanFormState,
  formData: FormData
): Promise<PlanFormState> {
  try {
    await updateAdminPlan(ulid, {
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      description: readOptionalString(formData, "description") ?? null,
      price_monthly: Number(formData.get("price_monthly") ?? 0),
      price_yearly: readOptionalInt(formData, "price_yearly") ?? null,
      is_active: formData.get("is_active") === "on",
      is_default: formData.get("is_default") === "on",
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
    });
    revalidatePath("/admin/paket");
    updateTag("plans");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

/**
 * Sync SELURUH batas fitur satu paket — `rows` wajib keadaan LENGKAP
 * (lihat docblock `syncAdminPlanFeatures`), bukan hanya yang diubah di
 * dialog. `PlanFeaturesEditor` merakit array penuh dari seluruh baris
 * yang ia render sebelum memanggil action ini.
 *
 * Dipanggil langsung sebagai fungsi async dari client component (pola
 * yang sama dengan `setUserPermissionAction` di `admin/pengguna/actions.ts`),
 * BUKAN lewat `useActionState` + `<form>` — editor ini punya baris
 * dinamis per fitur (toggle ATAU input angka tergantung `type`), bukan
 * satu payload `FormData` yang rapi.
 */
export async function syncPlanFeaturesAction(
  ulid: string,
  rows: { key: string; value: number | null; enabled: boolean }[]
): Promise<PlanFeaturesFormState> {
  try {
    await syncAdminPlanFeatures(ulid, rows);
    revalidatePath("/admin/paket");
    updateTag("plans");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

// --- Katalog feature key ----------------------------------------------
//
// `key` hanya dikirim saat BUAT — `UpdateFeatureRequest` di API tidak
// menerima field itu sama sekali (mengganti key memutus `plan_features`
// yang sudah ada), jadi `updateFeatureAction` tidak membacanya dari form.

export async function createFeatureAction(
  _prevState: FeatureFormState,
  formData: FormData
): Promise<FeatureFormState> {
  try {
    await createAdminFeature({
      key: String(formData.get("key") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      type: String(formData.get("type") ?? "limit") as FeatureType,
      unit: readOptionalString(formData, "unit") ?? null,
    });
    revalidatePath("/admin/paket");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function updateFeatureAction(
  ulid: string,
  _prevState: FeatureFormState,
  formData: FormData
): Promise<FeatureFormState> {
  try {
    await updateAdminFeature(ulid, {
      name: String(formData.get("name") ?? "").trim(),
      type: String(formData.get("type") ?? "limit") as FeatureType,
      unit: readOptionalString(formData, "unit") ?? null,
    });
    revalidatePath("/admin/paket");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
