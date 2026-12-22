/**
 * State form kode diskon. Terpisah dari `actions.ts`: berkas `"use server"`
 * hanya boleh mengekspor fungsi async (lihat `app/admin/kategori/form-state.ts`).
 */
export type DiscountCodeFormState = {
  errors: Record<string, string[]>;
  message: string | null;
  success: boolean;
};

export const initialDiscountCodeFormState: DiscountCodeFormState = {
  errors: {},
  message: null,
  success: false,
};
