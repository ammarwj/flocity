"use server";

import { revalidatePath, updateTag } from "next/cache";
import {
  createAdminPublicServiceCategory,
  deleteAdminPublicServiceCategory,
  updateAdminPublicServiceCategory,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { PublicServiceCategoryFormState } from "./form-state";

export async function createPublicServiceCategoryAction(
  _prevState: PublicServiceCategoryFormState,
  formData: FormData
): Promise<PublicServiceCategoryFormState> {
  try {
    await createAdminPublicServiceCategory({
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      icon: String(formData.get("icon") ?? "").trim() || null,
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
      is_emergency: formData.get("is_emergency") === "on",
    });
    revalidatePath("/admin/layanan/kategori");
    revalidatePath("/admin/layanan");
    // `getPublicServiceCategories()` (publik, `lib/api/public-services.ts`)
    // di-cache `cacheTag("public-service-categories")` — tanpa ini,
    // halaman darurat/`/layanan` baru melihat kategori baru sesudah TTL
    // habis, bukan segera (pola sama dengan `createCategoryAction`,
    // `app/admin/kategori/actions.ts`). `updateTag`, BUKAN
    // `revalidateTag` — admin yang baru menyimpan wajib melihat
    // perubahannya sendiri seketika, bukan versi lama dulu.
    updateTag("public-service-categories");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function updatePublicServiceCategoryAction(
  currentSlug: string,
  _prevState: PublicServiceCategoryFormState,
  formData: FormData
): Promise<PublicServiceCategoryFormState> {
  try {
    await updateAdminPublicServiceCategory(currentSlug, {
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      icon: String(formData.get("icon") ?? "").trim() || null,
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
      is_emergency: formData.get("is_emergency") === "on",
    });
    revalidatePath("/admin/layanan/kategori");
    revalidatePath("/admin/layanan");
    updateTag("public-service-categories");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

/**
 * 422 ber-field `category` kalau kategori masih dipakai layanan publik
 * (`restrictOnDelete`, `Admin\PublicServiceCategoryController::destroy()`)
 * — ditangkap dan dibalas sebagai pesan biasa, bukan dilempar.
 */
export async function deletePublicServiceCategoryAction(
  slug: string
): Promise<{ message: string | null }> {
  try {
    await deleteAdminPublicServiceCategory(slug);
  } catch (error) {
    if (error instanceof ApiError) {
      const fieldMessage = error.errors?.category?.[0];
      return { message: fieldMessage ?? error.message };
    }
    throw error;
  }

  revalidatePath("/admin/layanan/kategori");
  revalidatePath("/admin/layanan");
  updateTag("public-service-categories");
  return { message: null };
}
