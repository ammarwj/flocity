"use server";

import { revalidatePath } from "next/cache";
import {
  createAdminDiscountCode,
  updateAdminDiscountCode,
  type AdminDiscountCodeInput,
} from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import { fromWibInput } from "@/lib/ads-format";
import type { DiscountCodeFormState } from "./form-state";

function optionalNumber(value: FormDataEntryValue | null): number | null {
  const text = String(value ?? "").trim();
  return text === "" ? null : Number(text);
}

function optionalWib(value: FormDataEntryValue | null): string | null {
  const text = String(value ?? "").trim();
  return text === "" ? null : fromWibInput(text);
}

/**
 * Semua aturan (persen <= 100, kuota, rentang tanggal, kode unik) diputuskan
 * API; form ini hanya mengubah isian jadi bentuk request. Nilai kosong
 * dikirim `null`, artinya "tanpa batas" / "kapan saja".
 */
function readInput(formData: FormData): Omit<AdminDiscountCodeInput, "code"> {
  const period = String(formData.get("billing_period") ?? "all");
  const description = String(formData.get("description") ?? "").trim();

  return {
    description: description === "" ? null : description,
    type: formData.get("type") === "amount" ? "amount" : "percent",
    value: Number(String(formData.get("value") ?? "").trim() || 0),
    billing_period: period === "monthly" || period === "yearly" ? period : null,
    max_redemptions: optionalNumber(formData.get("max_redemptions")),
    starts_at: optionalWib(formData.get("starts_at")),
    ends_at: optionalWib(formData.get("ends_at")),
    is_active: formData.get("is_active") === "on",
    plans: formData.getAll("plans").map(String),
  };
}

function toState(error: unknown): DiscountCodeFormState {
  if (error instanceof ApiError) {
    return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

export async function createDiscountCodeAction(
  _prev: DiscountCodeFormState,
  formData: FormData
): Promise<DiscountCodeFormState> {
  try {
    await createAdminDiscountCode({ code: String(formData.get("code") ?? "").trim(), ...readInput(formData) });
  } catch (error) {
    return toState(error);
  }
  revalidatePath("/admin/diskon");
  return { errors: {}, message: null, success: true };
}

export async function updateDiscountCodeAction(
  ulid: string,
  _prev: DiscountCodeFormState,
  formData: FormData
): Promise<DiscountCodeFormState> {
  try {
    await updateAdminDiscountCode(ulid, readInput(formData));
  } catch (error) {
    return toState(error);
  }
  revalidatePath("/admin/diskon");
  revalidatePath(`/admin/diskon/${ulid}`);
  return { errors: {}, message: null, success: true };
}
