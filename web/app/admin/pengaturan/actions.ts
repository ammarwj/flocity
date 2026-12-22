"use server";

import { revalidatePath } from "next/cache";
import { updateAdminPaymentSettings } from "@/lib/api/admin";
import { ApiError } from "@/lib/api/client";
import type { PaymentSettingsFormState } from "./form-state";

function toState(error: unknown): PaymentSettingsFormState {
  if (error instanceof ApiError) {
    return { errors: error.errors ?? {}, message: error.errors ? null : error.message, success: false };
  }
  throw error;
}

/**
 * `reset` mengirim null: kembali ke default kode. Server juga membaca
 * string kosong sebagai null, jadi field yang dikosongkan lalu disimpan
 * berakhir di tempat yang sama.
 */
export async function savePaymentSettingsAction(
  _prevState: PaymentSettingsFormState,
  formData: FormData
): Promise<PaymentSettingsFormState> {
  const reset = formData.get("intent") === "reset";
  const value = String(formData.get("finish_url") ?? "").trim();

  try {
    await updateAdminPaymentSettings(reset || value === "" ? null : value);
  } catch (error) {
    return toState(error);
  }

  revalidatePath("/admin/pengaturan");
  return { errors: {}, message: null, success: true };
}
