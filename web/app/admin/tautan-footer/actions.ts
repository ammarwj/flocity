"use server";

import { revalidatePath, updateTag } from "next/cache";
import {
  createAdminFooterLink,
  deleteAdminFooterLink,
  updateAdminFooterLink,
  type AdminFooterLinkInput,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { FooterLinkType } from "@/lib/api/types";
import type { FooterLinkFormState } from "./form-state";

function readInput(formData: FormData): AdminFooterLinkInput {
  const sortOrder = String(formData.get("sort_order") ?? "").trim();
  const label = String(formData.get("label") ?? "").trim();
  return {
    // Nilai di luar daftar ditolak `StoreFooterLinkRequest`, bukan di sini.
    type: String(formData.get("type") ?? "") as FooterLinkType,
    value: String(formData.get("value") ?? "").trim(),
    label: label === "" ? null : label,
    sort_order: sortOrder === "" ? 0 : Number(sortOrder),
    is_published: formData.get("is_published") === "on",
  };
}

/**
 * Footer membaca tautan lewat `getFooterLinks()` yang dicache dengan tag
 * `footer-links`. `updateTag`, bukan `revalidateTag`: admin yang baru
 * mengganti nomor WhatsApp harus melihat nomor baru di request berikutnya
 * (alasan lengkap di `app/admin/kategori/actions.ts`).
 */
function invalidate() {
  revalidatePath("/admin/tautan-footer");
  updateTag("footer-links");
}

function toState(error: unknown): FooterLinkFormState {
  if (error instanceof ApiError) {
    return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

export async function createFooterLinkAction(
  _prevState: FooterLinkFormState,
  formData: FormData
): Promise<FooterLinkFormState> {
  try {
    await createAdminFooterLink(readInput(formData));
  } catch (error) {
    return toState(error);
  }
  invalidate();
  return { errors: {}, message: null, success: true };
}

export async function updateFooterLinkAction(
  ulid: string,
  _prevState: FooterLinkFormState,
  formData: FormData
): Promise<FooterLinkFormState> {
  try {
    await updateAdminFooterLink(ulid, readInput(formData));
  } catch (error) {
    return toState(error);
  }
  invalidate();
  return { errors: {}, message: null, success: true };
}

export async function deleteFooterLinkAction(ulid: string): Promise<{ message: string | null }> {
  try {
    await deleteAdminFooterLink(ulid);
  } catch (error) {
    if (error instanceof ApiError) return { message: error.message };
    throw error;
  }
  invalidate();
  return { message: null };
}
