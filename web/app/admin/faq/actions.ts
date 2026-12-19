"use server";

import { revalidatePath, updateTag } from "next/cache";
import { createAdminFaq, deleteAdminFaq, updateAdminFaq, type AdminFaqInput } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { FaqFormState } from "./form-state";

function readInput(formData: FormData): AdminFaqInput {
  const sortOrder = String(formData.get("sort_order") ?? "").trim();
  return {
    question: String(formData.get("question") ?? "").trim(),
    answer: String(formData.get("answer") ?? "").trim(),
    sort_order: sortOrder === "" ? 0 : Number(sortOrder),
    is_published: formData.get("is_published") === "on",
  };
}

/**
 * Setiap tulis memanggil `updateTag("faqs")` — beranda membaca FAQ lewat
 * `getFaqs()` yang dicache dengan tag itu. `updateTag`, bukan
 * `revalidateTag`: admin yang baru menyimpan jawaban harus melihat
 * jawabannya di beranda pada request berikutnya, bukan versi lama dulu
 * (alasan lengkap di `app/admin/kategori/actions.ts`).
 */
function invalidate() {
  revalidatePath("/admin/faq");
  updateTag("faqs");
}

function toState(error: unknown): FaqFormState {
  if (error instanceof ApiError) {
    return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

export async function createFaqAction(_prevState: FaqFormState, formData: FormData): Promise<FaqFormState> {
  try {
    await createAdminFaq(readInput(formData));
  } catch (error) {
    return toState(error);
  }
  invalidate();
  return { errors: {}, message: null, success: true };
}

export async function updateFaqAction(
  ulid: string,
  _prevState: FaqFormState,
  formData: FormData
): Promise<FaqFormState> {
  try {
    await updateAdminFaq(ulid, readInput(formData));
  } catch (error) {
    return toState(error);
  }
  invalidate();
  return { errors: {}, message: null, success: true };
}

export async function deleteFaqAction(ulid: string): Promise<{ message: string | null }> {
  try {
    await deleteAdminFaq(ulid);
  } catch (error) {
    if (error instanceof ApiError) return { message: error.message };
    throw error;
  }
  invalidate();
  return { message: null };
}
