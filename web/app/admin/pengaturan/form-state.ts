/**
 * State form setelan pembayaran. Sengaja tidak di `actions.ts`: berkas
 * `"use server"` hanya boleh mengekspor fungsi async (lihat
 * `app/admin/kategori/form-state.ts`).
 */
export type PaymentSettingsFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialPaymentSettingsFormState: PaymentSettingsFormState = {
  errors: {},
  message: null,
  success: false,
};
