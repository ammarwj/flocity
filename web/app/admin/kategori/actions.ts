"use server";

import { revalidatePath, updateTag } from "next/cache";
import { createAdminCategory, updateAdminCategory } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { CategoryFormState } from "./form-state";

function readOptionalString(formData: FormData, key: string): string | null | undefined {
  if (!formData.has(key)) return undefined;
  const value = String(formData.get(key) ?? "").trim();
  return value === "" ? null : value;
}

export async function createCategoryAction(
  _prevState: CategoryFormState,
  formData: FormData
): Promise<CategoryFormState> {
  try {
    await createAdminCategory({
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      parent: readOptionalString(formData, "parent") ?? null,
      tint: readOptionalString(formData, "tint") ?? null,
      icon: readOptionalString(formData, "icon") ?? null,
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
      is_active: formData.get("is_active") === "on",
    });
    revalidatePath("/admin/kategori");
    // Kategori juga dicache publik (`getCategories`, `cacheTag("categories")`)
    // — tanpa invalidasi ini, direktori & filter publik baru melihat
    // kategori baru sesudah TTL "hours" habis, bukan segera.
    //
    // `updateTag`, BUKAN `revalidateTag`. Di Next.js 16 `revalidateTag`
    // wajib punya argumen kedua (profil cacheLife) dan bersifat
    // stale-while-revalidate: admin yang baru menyimpan kategori akan
    // melihat daftar lamanya dulu, lalu bingung apakah simpanannya masuk.
    // `updateTag` adalah jalur "read-your-own-writes" dan hanya boleh
    // dipanggil dari Server Action — di sini memang itu.
    updateTag("categories");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}

export async function updateCategoryAction(
  currentSlug: string,
  _prevState: CategoryFormState,
  formData: FormData
): Promise<CategoryFormState> {
  try {
    await updateAdminCategory(currentSlug, {
      slug: String(formData.get("slug") ?? "").trim(),
      name: String(formData.get("name") ?? "").trim(),
      parent: readOptionalString(formData, "parent") ?? null,
      tint: readOptionalString(formData, "tint") ?? null,
      icon: readOptionalString(formData, "icon") ?? null,
      sort_order: formData.get("sort_order") ? Number(formData.get("sort_order")) : 0,
      is_active: formData.get("is_active") === "on",
    });
    revalidatePath("/admin/kategori");
    updateTag("categories");
    return { errors: {}, message: null, success: true };
  } catch (error) {
    if (error instanceof ApiError) {
      return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
    }
    throw error;
  }
}
