"use server";

import { revalidatePath } from "next/cache";
import { createAdvertiser, deleteAdvertiser, updateAdvertiser } from "@/lib/api/admin-ads";
import { ApiError } from "@/lib/api/client";
import type { AdminAdvertiserInput } from "@/lib/api/admin-types";
import type { AdvertiserFormState } from "./form-state";

function optional(formData: FormData, key: string): string | null {
  const value = String(formData.get(key) ?? "").trim();
  return value === "" ? null : value;
}

function buildInput(formData: FormData): AdminAdvertiserInput {
  const contact = {
    name: optional(formData, "contact_name"),
    phone: optional(formData, "contact_phone"),
    email: optional(formData, "contact_email"),
    notes: optional(formData, "contact_notes"),
  };

  return {
    name: String(formData.get("name") ?? "").trim(),
    contact: Object.values(contact).some((value) => value !== null) ? contact : null,
    is_active: formData.get("is_active") === "on",
  };
}

function fail(error: unknown): AdvertiserFormState {
  if (error instanceof ApiError) {
    // Kunci `contact.email` dari Laravel diratakan jadi `contact_email` supaya
    // cocok dengan `name` input-nya.
    const errors: Record<string, string[]> = {};
    for (const [key, messages] of Object.entries(error.errors ?? {})) {
      errors[key.replace(".", "_")] = messages;
    }
    return { errors, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

export async function createAdvertiserAction(
  _prev: AdvertiserFormState,
  formData: FormData
): Promise<AdvertiserFormState> {
  try {
    await createAdvertiser(buildInput(formData));
  } catch (error) {
    return fail(error);
  }
  revalidatePath("/admin/iklan/pengiklan");
  return { errors: {}, message: null, success: true };
}

export async function updateAdvertiserAction(
  ulid: string,
  _prev: AdvertiserFormState,
  formData: FormData
): Promise<AdvertiserFormState> {
  try {
    await updateAdvertiser(ulid, buildInput(formData));
  } catch (error) {
    return fail(error);
  }
  revalidatePath("/admin/iklan/pengiklan");
  return { errors: {}, message: null, success: true };
}

/** 422 "Pengiklan ini punya iklan. Nonaktifkan saja" dikembalikan sebagai pesan, bukan dilempar. */
export async function deleteAdvertiserAction(ulid: string): Promise<{ message: string | null }> {
  try {
    await deleteAdvertiser(ulid);
  } catch (error) {
    if (error instanceof ApiError) return { message: error.errors?.advertiser?.[0] ?? error.message };
    throw error;
  }
  revalidatePath("/admin/iklan/pengiklan");
  return { message: null };
}
